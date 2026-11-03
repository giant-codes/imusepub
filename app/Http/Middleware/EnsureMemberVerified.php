<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EnsureMemberVerified
{
    public function handle(Request $request, Closure $next)
    {
        $state = DB::table('user_profile_details')->where('user_id', $request->user()->id)->value('account_status');
        if (in_array($state, ['suspended', 'banned'], true)) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect(app_url('login'))->withErrors(['email' => 'This account is currently unavailable. Contact Dark Quora support.']);
        }
        $telegramAuthenticated = DB::table('social_accounts')
            ->where('user_id', $request->user()->id)
            ->where('provider', 'telegram')
            ->exists();
        if (!$request->user()?->email_verified_at && !$telegramAuthenticated) {
            return app_json_request($request)
                ? response()->json(['error' => 'Please verify your email address before continuing.', 'login_url' => url('/resend-verification')], 401)
                : redirect(app_url('resend-verification'));
        }
        return $next($request);
    }
}
