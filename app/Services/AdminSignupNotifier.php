<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminSignupNotifier
{
    public function notifyVerifiedSignup(User $user): int
    {
        if (! $user->email_verified_at || ! in_array($user->signup_source, ['password', 'google', 'github'], true)) {
            return 0;
        }

        $admins = DB::table('admin_accounts')
            ->where('active', true)
            ->whereNotNull('email')
            ->pluck('email');
        $notified = 0;

        foreach ($admins as $adminEmail) {
            $adminEmail = trim((string) $adminEmail);
            if ($adminEmail === '') {
                continue;
            }

            $source = ucfirst((string) $user->signup_source);
            $verifiedAt = $user->email_verified_at->format('Y-m-d H:i:s T');
            $body = "A new user signed up on Dark Quora and verified their email.\n\n"
                .'Username: '.$user->username."\n"
                .'Email: '.$user->email."\n"
                .'Signup method: '.$source."\n"
                .'Verified at: '.$verifiedAt;

            $notified += (int) app(MailDelivery::class)->send(
                $adminEmail,
                'admin_new_user',
                'New verified user signed up on Dark Quora',
                $body,
                'admin-new-user-verified:user:'.$user->id.':admin:'.hash('sha256', mb_strtolower($adminEmail)),
            );
        }

        return $notified;
    }
}
