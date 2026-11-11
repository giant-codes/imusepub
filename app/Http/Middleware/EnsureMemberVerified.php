<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EnsureMemberVerified
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user->signup_source === 'imported') {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return app_json_request($request)
                ? response()->json(['error' => 'Imported archive profiles cannot use member sign-in.'], 403)
                : redirect(app_url('login'))->withErrors(['email' => 'Imported archive profiles cannot sign in. Create your own account with an email address you control.']);
        }

        $state = DB::table('user_profile_details')->where('user_id', $user->id)->value('account_status');
        if (in_array($state, ['suspended', 'banned'], true)) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect(app_url('login'))->withErrors(['email' => 'This account is currently unavailable. Contact Dark Quora support.']);
        }
        $telegramAuthenticated = DB::table('social_accounts')
            ->where('user_id', $user->id)
            ->where('provider', 'telegram')
            ->exists();
        if (!$user->email_verified_at && !$telegramAuthenticated) {
            if ($request->routeIs('dashboard') && $request->isMethod('GET')) {
                return $next($request);
            }

            return app_json_request($request)
                ? response()->json(['error' => 'Please verify your email address before continuing.', 'login_url' => url('/resend-verification')], 401)
                : redirect(app_url('dashboard'))->with('verification_required', true);
        }
        return $next($request);
    }
}
