<?php

namespace Tests\Feature;

use App\Services\Realism\ProfilePresenter;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A real uploaded avatar/bio must always win; realism overrides only fill the gap.
 */
final class ProfilePresenterTest extends TestCase
{
    private function author(?string $profileImage, ?string $bio, ?string $avatarRef, ?string $bioOverride): int
    {
        $n = random_int(1000, 9999);
        $uid = (int) DB::table('users')->insertGetId([
            'username' => 'presenter'.$n, 'email' => 'presenter'.$n.'@example.test',
            'password' => bcrypt('x'), 'email_verified_at' => now()->subDays(200),
            'created_at' => now()->subDays(200), 'profile_image' => $profileImage,
        ]);
        DB::table('realism_authors')->insert([
            'user_id' => $uid, 'avatar_ref' => $avatarRef, 'bio_override' => $bioOverride, 'tier' => 'core',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $uid;
    }

    public function test_real_upload_wins_and_avatar_ref_only_fills_the_gap(): void
    {
        $presenter = app(ProfilePresenter::class);

        $withUpload = $this->author('assets/avatars/real.svg', 'A real bio', 'assets/avatars/generated.svg', 'Generated bio');
        $this->assertSame('assets/avatars/real.svg', $presenter->avatar('assets/avatars/real.svg', $withUpload, 'x'));
        $this->assertSame('A real bio', $presenter->bio('A real bio', $withUpload));

        $withoutUpload = $this->author(null, null, 'assets/avatars/generated.svg', 'Generated bio');
        $this->assertSame('assets/avatars/generated.svg', $presenter->avatar(null, $withoutUpload, 'x'));
        $this->assertSame('Generated bio', $presenter->bio(null, $withoutUpload));
    }

    public function test_a_later_real_upload_overrides_the_stored_avatar_ref(): void
    {
        $presenter = app(ProfilePresenter::class);
        $uid = $this->author('assets/avatars/generated.svg', null, 'assets/avatars/generated.svg', null);
        $this->assertSame('assets/avatars/generated.svg', $presenter->avatar('assets/avatars/generated.svg', $uid, 'x'));

        // Simulate a later real upload without touching users through the presenter.
        $uploaded = app(ProfilePresenter::class)->avatar('assets/avatars/new-upload.svg', $uid, 'x');
        $this->assertSame('assets/avatars/new-upload.svg', $uploaded);
    }
}
