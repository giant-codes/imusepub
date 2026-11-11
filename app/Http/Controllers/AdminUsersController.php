<?php

namespace App\Http\Controllers;

use App\Services\AdminAudit;
use App\Support\CountryCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminUsersController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        $users = DB::table('users as u')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->select('u.id', 'u.username', 'u.email', 'u.profile_image', 'u.email_verified_at', 'u.signup_source', 'u.created_at', 'p.country_code', 'p.account_status')
            ->when(! empty($filters['q']), fn ($query) => $query->where(fn ($nested) => $nested->where('u.username', 'like', '%'.$filters['q'].'%')->orWhere('u.email', 'like', '%'.$filters['q'].'%')->orWhere('u.id', $filters['q'])))
            ->orderByDesc('u.id')->paginate(25)->withQueryString();

        return view('admin.users.index', compact('users', 'filters'));
    }

    public function show(int $user)
    {
        $user = DB::table('users as u')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')->select('u.id','u.username','u.email','u.profile_image','u.email_verified_at','u.signup_source','u.created_at','p.country_code', 'p.location', 'p.bio', 'p.account_status', 'p.country_locked', 'p.admin_note')->where('u.id', $user)->first();
        abort_unless($user, 404);
        $user->question_count = DB::table('questions')->where('user_id', $user->id)->count();
        $user->answer_count = DB::table('answers')->where('user_id', $user->id)->count();
        $user->reply_count = DB::table('answer_comments')->where('user_id', $user->id)->count();
        $user->follower_count = DB::table('user_followers')->where('user_id', $user->id)->count();
        $user->following_count = DB::table('user_followers')->where('follower_user_id', $user->id)->count();
        $user->last_active = DB::table('user_sessions')->where('user_id', $user->id)->max('last_active');
        $notes = DB::table('admin_audit_logs')->where('target_type', 'user')->where('target_id', (string) $user->id)->where('action', 'user.note')->orderByDesc('id')->limit(20)->get();

        $countries = CountryCatalog::all();

        return view('admin.users.show', compact('user', 'notes', 'countries'));
    }

    public function update(Request $request, int $user, AdminAudit $audit)
    {
        $target = DB::table('users')->where('id', $user)->first();
        abort_unless($target, 404);
        $data = $request->validate([
            'account_status' => ['required', 'in:active,suspended,banned,restricted'],
            'country_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/', function ($attribute, $value, $fail) { if ($value && ! CountryCatalog::valid($value)) { $fail('Choose a valid country.'); } }],
            'location' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:500'],
            'country_locked' => ['nullable', 'boolean'],
            'admin_note' => ['nullable', 'string', 'max:4000'],
        ]);
        $before = DB::table('user_profile_details')->where('user_id', $user)->first();
        DB::table('user_profile_details')->updateOrInsert(['user_id' => $user], [
            'country_code' => isset($data['country_code']) ? Str::upper($data['country_code']) : null,
            'location' => $data['location'] ?? null,
            'bio' => $data['bio'] ?? null,
            'account_status' => $data['account_status'],
            'country_locked' => $request->boolean('country_locked'),
            'admin_note' => $data['admin_note'] ?? null,
            'updated_at' => now(),
        ]);
        if (in_array($data['account_status'], ['suspended', 'banned'], true)) {
            DB::table('user_sessions')->where('user_id', $user)->delete();
            DB::table('users')->where('id', $user)->update(['remember_token' => Str::random(60)]);
        }
        $after = DB::table('user_profile_details')->where('user_id', $user)->first();
        $audit->record((int) Auth::guard('admin')->id(), 'user.profile_updated', 'user', $user, $before, $after, 'Administrator updated user profile or account status.');

        return redirect(app_url('admin/users/'.$user))->with('status', 'User profile and account state updated.');
    }

    public function note(Request $request, int $user, AdminAudit $audit)
    {
        abort_unless(DB::table('users')->where('id', $user)->exists(), 404);
        $data = $request->validate(['note' => ['required', 'string', 'min:2', 'max:4000']]);
        $audit->record((int) Auth::guard('admin')->id(), 'user.note', 'user', $user, null, ['note' => $data['note']]);

        return back()->with('status', 'Private administrator note saved.');
    }

    public function resetVerification(Request $request, int $user, AdminAudit $audit)
    {
        $target=DB::table('users')->where('id',$user)->first(['id','email_verified_at']); abort_unless($target,404);
        DB::table('users')->where('id',$user)->update(['email_verified_at'=>null]);
        DB::table('users')->where('id',$user)->update(['remember_token'=>Str::random(60)]);
        DB::table('user_sessions')->where('user_id',$user)->delete();
        $audit->record((int)Auth::guard('admin')->id(),'user.verification_reset','user',$user,['email_verified_at'=>$target->email_verified_at],['email_verified_at'=>null],'Administrator reset email verification.');
        return back()->with('status','Email verification was reset and member sessions revoked.');
    }

    public function resendVerification(Request $request, int $user, AdminAudit $audit)
    {
        $target=DB::table('users')->where('id',$user)->first(); abort_unless($target,404); abort_if($target->signup_source==='imported',422,'Imported profiles cannot receive account emails.'); abort_if($target->email_verified_at,422,'This email is already verified.');
        $sent=app(AuthController::class)->sendVerification(\App\Models\User::findOrFail($user));
        $audit->record((int)Auth::guard('admin')->id(),'user.verification_resent','user',$user,null,['delivery'=>$sent?'accepted':'failed']);
        return back()->with('status',$sent?'Verification email sent using the configured mail transport.':'Verification email could not be delivered; check the mail log.');
    }

    public function revokeSessions(Request $request, int $user, AdminAudit $audit)
    {
        abort_unless(DB::table('users')->where('id',$user)->exists(),404);
        $count=DB::table('user_sessions')->where('user_id',$user)->delete();
        DB::table('users')->where('id',$user)->update(['remember_token'=>Str::random(60)]);
        $audit->record((int)Auth::guard('admin')->id(),'user.sessions_revoked','user',$user,null,['revoked_count'=>$count],'Administrator revoked member sessions.');
        return back()->with('status',$count.' member sessions revoked.');
    }
}
