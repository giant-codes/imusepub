@extends('layouts.auth')
@section('title', 'Email Verification')
@section('content')
<section class="auth-panel"><h1>{{ $verified ? 'Email verified' : 'Verification link expired' }}</h1><p class="auth-subtitle">{{ $verified ? 'Your account is ready.' : 'Please sign in and request a new verification email.' }}</p><a class="auth-btn" href="{{ app_url('login') }}">Go to Login</a></section>
@endsection
