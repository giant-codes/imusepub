<!doctype html>
<html lang="en">
<head>@include('layouts._head')<link rel="stylesheet" href="{{ app_url('assets/css/auth.css?v='.filemtime(public_path('assets/css/auth.css'))) }}"></head>
<body class="dashboard-page{{ app(\App\Services\AdminSettings::class)->contentProtectionEnabled() ? ' dq-content-protected' : '' }} auth-body q-auth-body">
@include('components.matrix-background')
<a class="skip-link" href="#main-content">Skip to content</a>
<main class="dq-auth-layout" id="main-content" tabindex="-1">
  @include('auth._hero')
  <section class="dq-auth-form-side"><div class="auth-shell dq-auth-content">@include('layouts._messages')@yield('content')</div></section>
</main>
@if(!request()->routeIs('login', 'register') && !empty($globalActivityPopup))
    @include('components.community-activity-popup', ['events' => $globalActivityPopup['events'], 'options' => $globalActivityPopup['options']])
@endif
<script src="{{ app_url('assets/js/app.js?v='.filemtime(public_path('assets/js/app.js'))) }}" defer></script><script src="{{ app_url('assets/js/dark-quora.js?v='.filemtime(public_path('assets/js/dark-quora.js'))) }}" defer></script><script src="{{ app_url('assets/js/auth.js?v='.filemtime(public_path('assets/js/auth.js'))) }}" defer></script><script src="{{ app_url('assets/js/instant-navigation.js?v='.filemtime(public_path('assets/js/instant-navigation.js'))) }}" defer></script>@stack('scripts')
</body></html>
