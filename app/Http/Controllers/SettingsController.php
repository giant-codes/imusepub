<?php

namespace App\Http\Controllers;

use App\Services\MediaService;
use App\Rules\BcryptPasswordLength;
use App\Support\CountryCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request)
    {
        return redirect(user_url($request->user()->username, (int) $request->user()->id));
    }

    public function profileData(Request $request): array
    {
        $profile = DB::table('user_profile_details')->where('user_id', $request->user()->id)->first();
        $emailPreferences = json_decode((string) DB::table('email_notification_preferences')->where('user_id', $request->user()->id)->value('preferences_json'), true) ?: [];

        return ['user' => $request->user(), 'profile' => $profile, 'countries' => CountryCatalog::all(), 'emailPreferences' => $emailPreferences];
    }

    public function emailPreferences(Request $request): RedirectResponse
    {
        $events = ['followed_question_answer', 'followed_question_like', 'followed_user_question', 'own_question_answer'];
        $data = $request->validate(array_fill_keys($events, ['nullable', 'boolean']));
        $preferences = [];
        foreach ($events as $event) $preferences[$event] = $request->boolean($event);
        DB::table('email_notification_preferences')->updateOrInsert(['user_id' => $request->user()->id], ['preferences_json' => json_encode($preferences, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        return back()->with('status', 'Email preferences updated.');
    }

    public function update(Request $request, MediaService $media): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
            'country_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/', function ($attribute, $value, $fail) { if ($value && ! CountryCatalog::valid($value)) { $fail('Choose a valid country.'); } }],
            'location' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:500'],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'current_password' => ['nullable', 'required_with:new_password', 'string'],
            'new_password' => ['nullable', 'string', 'min:8', new BcryptPasswordLength, 'same:confirm_password'],
            'confirm_password' => ['nullable', 'string'],
        ]);
        if (!empty($data['new_password']) && !Hash::check($data['current_password'] ?? '', $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is incorrect.']);
        }
        $profile = DB::table('user_profile_details')->where('user_id', $user->id)->first();
        $countryCode = $profile?->country_locked ? $profile->country_code : ($data['country_code'] ?? null);
        $avatar = null;
        $emailChanged = strcasecmp($data['email'], $user->email) !== 0;
        try {
            if ($request->hasFile('profile_image')) {
                $avatar = $media->storeAvatar($request->file('profile_image'), (int) $user->id);
            }
            DB::transaction(function () use ($user, $data, $avatar, $emailChanged, $request, $countryCode) {
                $updates = ['username' => $data['username'], 'email' => $data['email']];
                if ($emailChanged) { $updates['email_verified_at'] = null; }
                if ($avatar !== null) {
                    $updates['profile_image'] = $avatar;
                }
                if (!empty($data['new_password'])) {
                    $updates['password'] = Hash::make($data['new_password']);
                    $updates['remember_token'] = Str::random(60);
                    DB::table('user_sessions')->where('user_id', $user->id)->where('session_id', '!=', $request->session()->getId())->delete();
                }
                $user->forceFill($updates)->save();
                DB::table('user_profile_details')->updateOrInsert(['user_id' => $user->id], ['country_code' => !empty($countryCode) ? Str::upper($countryCode) : null, 'location' => $data['location'] ?? null, 'bio' => $data['bio'] ?? null, 'updated_at' => now()]);
            });
        } catch (\Throwable $error) {
            if ($avatar !== null) {
                $media->removeLocal($avatar);
            }
            throw $error;
        }
        if ($emailChanged) {
            app(AuthController::class)->sendVerification($user);
            return redirect(app_url('resend-verification'))->with('status', 'Settings updated. Please verify your new email address.');
        }
        return redirect(user_url($user->username, (int) $user->id))->with('status', 'Profile updated.');
    }
}
