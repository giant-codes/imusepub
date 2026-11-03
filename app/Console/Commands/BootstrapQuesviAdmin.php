<?php

namespace App\Console\Commands;

use App\Models\AdminAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use function Laravel\Prompts\password;

class BootstrapQuesviAdmin extends Command
{
    protected $signature = 'quesvi:admin-bootstrap {email=kikomekohuzairu@gmail.com}';
    protected $description = 'Create the first Quesvi super administrator using a hidden one-time password prompt.';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid administrator email.');

            return self::FAILURE;
        }
        if (AdminAccount::where('email', $email)->exists()) {
            $this->error('An admin account already exists for this email. No account was changed.');

            return self::FAILURE;
        }
        if (AdminAccount::exists()) {
            $this->error('An admin account already exists. Use the admin management screen instead of bootstrapping another account.');

            return self::FAILURE;
        }

        $secret = (string) password('Initial administrator password (input is hidden)');
        if (mb_strlen($secret) < 8 || mb_strlen($secret) > 72) {
            $this->error('Password must be between 8 and 72 characters.');

            return self::FAILURE;
        }
        $confirm = (string) password('Confirm initial administrator password');
        if (! hash_equals($secret, $confirm)) {
            $this->error('Passwords did not match. No account was created.');

            return self::FAILURE;
        }

        AdminAccount::create([
            'email' => $email,
            'password' => Hash::make($secret),
            'role' => 'super_admin',
            'active' => true,
            'password_change_required' => true,
        ]);

        $this->info('Super Admin created. Sign in and change the initial password. The password was not displayed or written to source files.');

        return self::SUCCESS;
    }
}
