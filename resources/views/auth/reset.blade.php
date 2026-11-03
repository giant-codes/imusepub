@extends('layouts.auth')
@section('title', 'Reset Password')
@section('content')
<section class="auth-panel"><h1>Reset your password</h1>
@if($valid)<form class="auth-form" method="post" action="{{ app_url('reset') }}">@csrf<input type="hidden" name="token" value="{{ $token }}"><label for="reset-password">New password</label><input id="reset-password" name="password" type="password" autocomplete="new-password" minlength="8" required><label for="reset-confirm">Confirm password</label><input id="reset-confirm" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required><button class="auth-btn" type="submit">Update Password</button></form>
@else<p class="auth-subtitle">This link is missing or has expired.</p><a class="auth-btn" href="{{ app_url('forgot') }}">Request a New Link</a>@endif
</section>
@endsection
