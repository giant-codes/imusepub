<?php

namespace App\Http\Controllers;

use App\Services\AdminAudit;
use App\Services\MailDelivery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminAuthController extends Controller
{
    public function loginForm()
    {
        return Auth::guard('admin')->check() ? redirect(app_url('admin')) : view('admin.auth.login');
    }

    public function login(Request $request, AdminAudit $audit)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'max:72'], 'remember' => ['nullable', 'boolean']]);
        if (! Auth::guard('admin')->attempt(['email' => Str::lower($data['email']), 'password' => $data['password'], 'active' => 1], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'Administrator email or password is incorrect.']);
        }
        $request->session()->regenerate();
        $admin = Auth::guard('admin')->user();
        $admin->forceFill(['last_login_at' => now()])->save();
        $audit->record((int) $admin->id, 'admin.login', 'admin', $admin->id);

        return redirect(app_url('admin'));
    }

    public function logout(Request $request, AdminAudit $audit)
    {
        $admin = Auth::guard('admin')->user();
        if ($admin) {
            $audit->record((int) $admin->id, 'admin.logout', 'admin', $admin->id);
        }
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect(app_url('admin/login'));
    }

    public function passwordForm()
    {
        return view('admin.auth.password');
    }

    public function passwordUpdate(Request $request, AdminAudit $audit)
    {
        $data = $request->validate(['current_password' => ['required', 'string'], 'password' => ['required', 'string', 'min:10', 'max:72', 'confirmed']]);
        $admin = Auth::guard('admin')->user();
        if (! Hash::check($data['current_password'], $admin->password)) {
            throw ValidationException::withMessages(['current_password' => 'Current password is incorrect.']);
        }
        $admin->forceFill(['password' => Hash::make($data['password']), 'password_change_required' => false, 'remember_token' => Str::random(60)])->save();
        $request->session()->regenerate();
        $audit->record((int) $admin->id, 'admin.password_changed', 'admin', $admin->id);

        return redirect(app_url('admin'))->with('status', 'Administrator password updated.');
    }

    public function forgotForm()
    {
        return view('admin.auth.forgot');
    }

    public function forgot(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $email = Str::lower($data['email']);
        $admin = DB::table('admin_accounts')->where('email', $email)->where('active', 1)->first();
        if ($admin) {
            $token = bin2hex(random_bytes(32));
            DB::table('admin_password_resets')->updateOrInsert(['email' => $email], ['token' => hash('sha256', $token), 'expires_at' => now()->addHour(), 'created_at' => now()]);
            $url = app_url('admin/reset?token='.$token);
            app(MailDelivery::class)->send($email, 'admin_password_reset', 'Dark Quora administrator password reset', "Someone asked to reset the Dark Quora administrator password for this address. The link below is single-use and expires in one hour.\n\nIf it was not you, nothing has changed.", 'admin-password-reset:'.hash('sha256', $token), 'Reset administrator password', $url);
        }

        return back()->with('status', 'If the administrator address exists, a reset link has been sent.');
    }

    public function resetForm(Request $request)
    {
        $token = (string) $request->query('token', '');
        $valid = preg_match('/^[a-f0-9]{64}$/iD', $token) && DB::table('admin_password_resets')->where('token', hash('sha256', $token))->where('expires_at', '>', now())->exists();

        return view('admin.auth.reset', compact('token', 'valid'));
    }

    public function reset(Request $request, AdminAudit $audit)
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64'], 'password' => ['required', 'string', 'min:10', 'max:72', 'confirmed']]);
        $email = DB::transaction(function () use ($data) {
            $reset = DB::table('admin_password_resets')->where('token', hash('sha256', $data['token']))->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! $reset) {
                return null;
            }
            DB::table('admin_accounts')->where('email', $reset->email)->update(['password' => Hash::make($data['password']), 'password_change_required' => 0, 'remember_token' => Str::random(60), 'updated_at' => now()]);
            DB::table('admin_password_resets')->where('email', $reset->email)->delete();

            return $reset->email;
        });
        if (! $email) {
            throw ValidationException::withMessages(['token' => 'This reset link is invalid or expired.']);
        }
        $admin = DB::table('admin_accounts')->where('email', $email)->first();
        $audit->record((int) $admin->id, 'admin.password_reset', 'admin', $admin->id);

        return redirect(app_url('admin/login'))->with('status', 'Administrator password reset. Please sign in.');
    }
}
