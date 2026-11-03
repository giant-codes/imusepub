@extends('layouts.auth')
@section('title', 'Form Expired')
@section('content')
<section class="auth-panel"><h1>Your form has expired</h1><p>Please refresh the page and try again.</p><a class="auth-btn" href="{{ auth()->check() ? app_url('dashboard') : app_url('login') }}">Continue</a></section>
@endsection
