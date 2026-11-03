<?php

namespace Tests\Feature;

use App\Services\MailDelivery;
use App\Support\CountryCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Mockery\MockInterface;
use Tests\TestCase;

class SignupCountrySelectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The legacy migrations require MySQL, so the suite runs against a dedicated migrated
        // test schema. These signup checks never write to the installed website.
        $this->assertContains(DB::connection()->getDriverName(), ['mysql', 'sqlite']);
        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        Http::preventStrayRequests();
        $this->mock(MailDelivery::class, function (MockInterface $mock) {
            $mock->shouldReceive('send')->andReturn(true);
        });
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username', 50)->unique();
            $table->string('email', 100)->unique();
            $table->string('password');
            $table->string('profile_image')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('user_profile_details', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('country_code', 2);
            $table->string('account_status');
            $table->boolean('country_locked')->default(false);
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('email_verifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('token', 64);
            $table->timestamp('expires_at');
            $table->timestamp('created_at')->nullable();
        });
        }
    }

    private function registration(string $country = 'UG'): array
    {
        return [
            'username' => 'Country Fixture',
            'email' => 'country-fixture@example.invalid',
            'country_code' => $country,
            'password' => 'Synthetic@12345',
            'password_confirmation' => 'Synthetic@12345',
        ];
    }

    public function test_signup_keeps_the_complete_country_catalog_and_local_flags(): void
    {
        $response = $this->get('/signup')->assertOk()
            ->assertSee('name="country_code"', false)
            ->assertSee('data-country-select', false)
            ->assertSee('Search country...')
            ->assertSee('name="_token"', false);
        $this->assertSame(count(CountryCatalog::all()), substr_count($response->getContent(), 'data-flag='));
        foreach (CountryCatalog::all() as $code => $name) {
            $response->assertSee('value="'.$code.'"', false);
            $this->assertFileExists(public_path('assets/img/country-flags/'.strtolower($code).'.svg'));
        }
    }

    public function test_registration_stores_the_iso_code_and_preserves_verification_and_password_hashing(): void
    {
        $this->post('/signup', $this->registration())->assertSessionHasNoErrors()->assertRedirect('http://localhost/login');
        $user = DB::table('users')->where('email', 'country-fixture@example.invalid')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('Synthetic@12345', $user->password));
        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseHas('user_profile_details', ['user_id' => $user->id, 'country_code' => 'UG', 'account_status' => 'active']);
        $this->assertDatabaseHas('email_verifications', ['user_id' => $user->id]);
    }

    public function test_country_is_retained_after_another_field_fails_validation(): void
    {
        $data = $this->registration('ZA');
        $data['email'] = 'invalid-address';
        $this->from('/signup')->post('/signup', $data)->assertRedirect('/signup')
            ->assertSessionHasErrors('email')->assertSessionHasInput('country_code', 'ZA');
        $html = $this->get('/signup')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option\b[^>]*value="ZA"[^>]*\bselected\b/', $html);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_or_unsupported_countries_are_rejected_server_side(): void
    {
        foreach (['', 'ZZ', 'UGA'] as $country) {
            $this->from('/signup')->post('/signup', $this->registration($country))
                ->assertRedirect('/signup')->assertSessionHasErrors('country_code');
        }
        $this->get('/signup')->assertOk()->assertSee('id="signup-country-error"', false);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_profile_details', 0);
    }
}
