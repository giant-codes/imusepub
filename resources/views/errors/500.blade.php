@extends('layouts.auth')
@section('title', 'Please Try Again')
@section('content')
<section class="auth-panel"><h1>We could not load this page</h1><p>Please try again in a moment.</p><a class="auth-btn" href="{{ app_url('login') }}">Continue</a></section>
@endsection
