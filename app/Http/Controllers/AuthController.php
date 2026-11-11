<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\BcryptPasswordLength;
use App\Support\CountryCatalog;
use App\Services\MailDelivery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function loginForm()
    {
        return view('auth.login', ['seo' => ['robots' => 'noindex,follow']]);
    }

    public function signupForm()
    {
        return view('auth.signup', ['countries' => CountryCatalog::all(), 'seo' => ['robots' => 'noindex,follow']]);
    }

    public function forgotForm()
    {
        return view('auth.forgot');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:100'], 'password' => ['required', 'string', new BcryptPasswordLength]]);
        $key = 'login:'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 8)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.']);
        }
        $field = filter_var($data['email'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        if (! Auth::attempt([$field => $data['email'], 'password' => $data['password']], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['email' => 'Invalid email or password.'])->onlyInput('email');
        }
        if ($request->user()->signup_source === 'imported') {
            Auth::logout();

            return back()->withErrors(['email' => 'Imported archive profiles cannot sign in. Create your own account with an email address you control.'])->onlyInput('email');
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $this->trackSession($request);
        $request->session()->forget('url.intended');

        $continue = $request->input('continue');
        if ($request->user()->email_verified_at && is_string($continue) && preg_match('#^(?:/messages/start\?user_id=\d+|/people/\d+)$#D', $continue)) {
            return redirect(app_url(ltrim($continue, '/')));
        }

        return redirect(app_url('dashboard'));
    }

    public function signup(Request $request)
    {
        $request->merge(['password_confirmation' => $request->input('password_confirmation', $request->input('confirm'))]);
        $data = $request->validate([
            'username' => ['required', 'string', 'min:2', 'max:50', 'regex:/^[\pL\pN_. -]+$/u', 'unique:users,username'],
            'email' => ['required', 'email', 'max:100', 'unique:users,email'],
            'country_code' => ['required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/', function ($attribute, $value, $fail) { if (! CountryCatalog::valid($value)) { $fail('Choose a valid country.'); } }],
            'password' => ['required', 'string', 'min:8', new BcryptPasswordLength, 'confirmed'],
        ]);
        $user = DB::transaction(function () use ($data) {
            $attributes = ['username' => $data['username'], 'email' => Str::lower($data['email']), 'password' => $data['password']];
            if (Schema::hasColumn('users', 'signup_source')) {
                $attributes['signup_source'] = 'password';
            }
            $user = User::create($attributes);
            DB::table('user_profile_details')->insert(['user_id' => $user->id, 'country_code' => Str::upper($data['country_code']), 'account_status' => 'active', 'country_locked' => false, 'updated_at' => now()]);

            return $user;
        });
        $delivered = $this->sendVerification($user);

        return redirect(app_url('login'))->with('status', $delivered ? 'Account created. Please log in and verify your email to continue.' : 'Account created. Sign in and use Resend Verification Email to retry delivery. Your account has been saved.');
    }

    public function verificationForm(Request $request)
    {
        if ($request->user()->email_verified_at) {
            return redirect(app_url('dashboard'));
        }

        return view('auth.verify-email');
    }

    public function resendVerification(Request $request)
    {
        if ($request->user()->email_verified_at) {
            return redirect(app_url('dashboard'));
        }
        $delivered = $this->sendVerification($request->user());

        return back()->with('status', $delivered ? 'A new verification email has been prepared.' : 'Your verification request was saved. Email delivery failed; use Resend Verification Email to try again.');
    }

    public function verify(Request $request)
    {
        $token = (string) $request->query('token', '');
        $record = DB::transaction(function () use ($token) {
            $record = $this->tokenRecord('email_verifications', $token, true);
            if (! $record) {
                return null;
            }
            $user = DB::table('users')->where('id', $record->user_id)->lockForUpdate()->first(['email_verified_at']);
            $record->newly_verified = $user && $user->email_verified_at === null;
            if ($record->newly_verified) {
                DB::table('users')->where('id', $record->user_id)->update(['email_verified_at' => now()]);
            }
            DB::table('email_verifications')->where('user_id', $record->user_id)->delete();

            return $record;
        });
        if (! $record) {
            return view('auth.verify-result', ['verified' => false]);
        }
        if ($record->newly_verified) {
            $user = User::find($record->user_id);
            if ($user) {
                app(\App\Services\AdminSignupNotifier::class)->notifyVerifiedSignup($user);
            }
        }
        $request->session()->forget('local_verification_url');

        return redirect(app_url($request->user()?->id === $record->user_id ? 'dashboard' : 'login'))->with('status', 'Email verified. Your account is ready.');
    }

    public function forgot(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:100']]);
        $user = User::where('email', $data['email'])->where('signup_source', '!=', 'imported')->first();
        if ($user) {
            $token = bin2hex(random_bytes(32));
            DB::transaction(function () use ($user, $token) {
                DB::table('password_resets')->where('user_id', $user->id)->delete();
                DB::table('password_resets')->insert(['user_id' => $user->id, 'token' => hash('sha256', $token), 'expires_at' => now()->addHour(), 'created_at' => now()]);
            });
            $link = $this->absoluteUrl('reset?token='.$token);
            app(MailDelivery::class)->send($user->email, 'password_reset', 'Reset your Dark Quora password', "Someone asked to reset the password on your Dark Quora account. The link below is single-use and expires in one hour.\n\nIf it was not you, nothing has changed.", 'password-reset:'.hash('sha256', $token), 'Choose a new password', $link);
        }

        return back()->withInput($request->only('email'))->with('status', 'If that email exists, a password reset link has been requested. If it does not arrive, retry this form later. Your password has not changed.');
    }

    public function resetForm(Request $request)
    {
        $token = (string) $request->query('token', '');

        return view('auth.reset', ['token' => $token, 'valid' => (bool) $this->tokenRecord('password_resets', $token)]);
    }

    public function reset(Request $request)
    {
        $request->merge(['password_confirmation' => $request->input('password_confirmation', $request->input('confirm'))]);
        $data = $request->validate(['token' => ['required', 'string', 'size:64'], 'password' => ['required', 'string', 'min:8', new BcryptPasswordLength, 'confirmed']]);
        $record = DB::transaction(function () use ($data) {
            $record = $this->tokenRecord('password_resets', $data['token'], true);
            if (! $record) {
                return null;
            }
            User::findOrFail($record->user_id)->forceFill(['password' => Hash::make($data['password']), 'remember_token' => null])->save();
            DB::table('password_resets')->where('user_id', $record->user_id)->delete();
            DB::table('user_sessions')->where('user_id', $record->user_id)->delete();

            return $record;
        });
        if (! $record) {
            return back()->withErrors(['token' => 'This reset link has expired. Request a new one.']);
        }
        if (Auth::id() === $record->user_id) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect(app_url('login'))->with('status', 'Password updated. Please sign in with your new password.');
    }

    public function logout(Request $request)
    {
        if ($request->user()) {
            DB::table('user_sessions')->where('user_id', $request->user()->id)->where('session_id', $request->session()->getId())->delete();
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect(app_url('login'));
    }

    private function trackSession(Request $request): void
    {
        DB::table('user_sessions')->insert([
            'user_id' => $request->user()->id, 'session_id' => $request->session()->getId(),
            'ip_address' => $request->ip(), 'user_agent' => Str::limit($request->userAgent() ?? '', 255, ''),
            'last_active' => now(), 'expires_at' => now()->addMinutes((int) config('session.lifetime')), 'created_at' => now(),
        ]);
    }

    public function sendVerification(User $user): bool
    {
        if ($user->signup_source === 'imported') {
            session()->flash('error', 'Imported archive profiles cannot receive account emails. Create an account with an email address you control.');

            return false;
        }
        if (! $user->email) {
            session()->flash('error', 'Add an email address in Settings before requesting email verification.');

            return false;
        }
        $token = bin2hex(random_bytes(32));
        DB::transaction(function () use ($user, $token) {
            DB::table('email_verifications')->where('user_id', $user->id)->delete();
            DB::table('email_verifications')->insert(['user_id' => $user->id, 'token' => hash('sha256', $token), 'expires_at' => now()->addHour(), 'created_at' => now()]);
        });
        $link = $this->absoluteUrl('verify?token='.$token);
        if (app()->isLocal() && config('mail.default') === 'log') {
            session(['local_verification_url' => $link, 'local_verification_user_id' => $user->id]);
        }
        $sent = app(MailDelivery::class)->send($user->email, 'verification', 'Verify your Dark Quora account', "Welcome to Dark Quora.\n\nConfirm this address to unlock asking, answering and confirming that something still works. The link below is single-use and expires in one hour.\n\nIf you did not create this account, ignore this email.", 'verification:'.hash('sha256', $token), 'Confirm my email', $link);
        if (! $sent) {
            session()->flash('error', 'Your verification request is saved, but email delivery failed. Sign in if needed and use Resend Verification Email to retry.');
        }

        return $sent;
    }

    private function tokenRecord(string $table, string $token, bool $lock = false): ?object
    {
        if (! preg_match('/^[a-f0-9]{64}$/iD', $token)) {
            return null;
        }
        $query = DB::table($table)->where('token', hash('sha256', $token))->where('expires_at', '>', now());

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function absoluteUrl(string $path): string
    {
        return app_url($path);
    }
}
