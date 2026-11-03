@extends('layouts.auth')
@section('title', 'Create account')
@section('content')
<section class="auth-panel dq-auth-card dq-signup-card" aria-labelledby="signup-title">
  <p class="dq-card-kicker">GET AN ACCOUNT</p><h1 id="signup-title">Create your account</h1><p class="auth-subtitle">Free to join. Post questions, answer threads, follow topics, and keep your drafts.</p>
  <form class="auth-form dq-auth-form" method="post" action="{{ app_url('signup') }}" data-loading-label="Creating account...">@csrf
    <div class="dq-field"><label for="signup-username">Username</label><div class="dq-input-wrap"><i class="bi bi-person" aria-hidden="true"></i><input id="signup-username" name="username" value="{{ old('username') }}" maxlength="50" autocomplete="username" placeholder="Choose a username" required @if($errors->has('username')) aria-invalid="true" aria-describedby="signup-username-error" @endif></div>@error('username')<small class="dq-field-error" id="signup-username-error">{{ $message }}</small>@enderror</div>
    <div class="dq-field"><label for="signup-email">Email</label><div class="dq-input-wrap"><i class="bi bi-envelope" aria-hidden="true"></i><input id="signup-email" name="email" type="email" value="{{ old('email') }}" maxlength="100" autocomplete="email" placeholder="you@domain.com" required @if($errors->has('email')) aria-invalid="true" aria-describedby="signup-email-help signup-email-error" @endif></div><small class="dq-field-help" id="signup-email-help">We'll never share your email with anyone.</small>@error('email')<small class="dq-field-error" id="signup-email-error">{{ $message }}</small>@enderror</div>
    <x-country-selector :countries="$countries" :value="old('country_code')" />
    <div class="dq-field"><label for="signup-password">Password</label><div class="dq-input-wrap"><i class="bi bi-lock" aria-hidden="true"></i><input id="signup-password" name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Create a password" required @if($errors->has('password')) aria-invalid="true" aria-describedby="signup-password-help signup-password-error" @endif></div><small class="dq-field-help" id="signup-password-help">At least 8 characters.</small>@error('password')<small class="dq-field-error" id="signup-password-error">{{ $message }}</small>@enderror</div>
    <div class="dq-field"><label for="signup-confirm">Confirm password</label><div class="dq-input-wrap"><i class="bi bi-lock" aria-hidden="true"></i><input id="signup-confirm" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" placeholder="Confirm your password" required></div><small class="dq-field-help">Make sure it matches your password.</small></div>
    <button class="auth-btn dq-submit" type="submit"><i class="bi bi-person-plus dq-mobile-create-icon" aria-hidden="true"></i><span>Create account</span></button>
  </form>
  @include('auth._social-options', ['googleMode' => 'signup'])
  <p class="q-auth-switch">Already have an account? <a href="{{ app_url('login') }}">Log in</a></p>
</section>
@endsection
@push('styles')
<link rel="stylesheet" href="{{ app_url('assets/css/country-selector.css?v='.filemtime(public_path('assets/css/country-selector.css'))) }}">
@endpush
@push('scripts')
<script src="{{ app_url('assets/js/country-selector.js?v='.filemtime(public_path('assets/js/country-selector.js'))) }}" defer></script>
@endpush
