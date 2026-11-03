@extends('layouts.auth')
@section('title', 'Log in')
@section('content')
<section class="auth-panel dq-auth-card" aria-labelledby="login-title">
  <p class="dq-card-kicker">WELCOME BACK</p><h1 id="login-title">Log in to Dark Quora</h1><p class="auth-subtitle">Pick up where you left off.</p>
  <form class="auth-form dq-auth-form" action="{{ app_url('login') }}" method="post" data-loading-label="Signing in...">@csrf
    @if(is_string(request()->query('continue')))<input type="hidden" name="continue" value="{{ request()->query('continue') }}">@endif
    <div class="dq-field"><label for="login-email">Username or email</label><div class="dq-input-wrap"><i class="bi bi-person" aria-hidden="true"></i><input id="login-email" name="email" type="text" autocomplete="username" value="{{ old('email') }}" placeholder="Your username or email" required autofocus @if($errors->has('email')) aria-invalid="true" aria-describedby="login-email-error" @endif></div>@error('email')<small class="dq-field-error" id="login-email-error">{{ $message }}</small>@enderror</div>
    <div class="dq-field"><label for="login-password">Password</label><div class="dq-input-wrap"><i class="bi bi-lock" aria-hidden="true"></i><input id="login-password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required @if($errors->has('password')) aria-invalid="true" aria-describedby="login-password-error" @endif></div>@error('password')<small class="dq-field-error" id="login-password-error">{{ $message }}</small>@enderror</div>
    <div class="auth-row dq-login-row"><label class="auth-checkbox"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Remember me</label><a href="{{ app_url('forgot') }}">Forgot password?</a></div>
    <button class="auth-btn dq-submit" type="submit"><span>Log in</span></button>
  </form>
  @include('auth._social-options', ['googleMode' => 'login'])
  <p class="q-auth-switch">New to Dark Quora? <a href="{{ app_url('signup') }}">Create an account</a></p>
</section>
@endsection
