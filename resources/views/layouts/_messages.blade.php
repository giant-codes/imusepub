@if (session('status'))
    <div class="auth-notice app-message" role="status">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="auth-error app-message" role="alert">{{ session('error') }}</div>
@endif
@if ($errors->any())
    <div class="auth-error app-message" role="alert" tabindex="-1" data-validation-summary>
        <p>Please check the following:</p>
        <ul>@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
