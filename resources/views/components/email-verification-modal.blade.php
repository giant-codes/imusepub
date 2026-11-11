<div class="dq-email-verification" data-email-verification-modal role="dialog" aria-modal="true" aria-labelledby="dq-email-verification-title" aria-describedby="dq-email-verification-copy">
    <section class="dq-email-verification__card">
        <span class="dq-email-verification__icon" aria-hidden="true"><i class="bi bi-envelope-check"></i></span>
        <p class="q-card-kicker">ACCOUNT EMAIL</p>
        <h2 id="dq-email-verification-title">Verify your email</h2>
        <p id="dq-email-verification-copy">Confirm <strong>{{ $member->email }}</strong> to receive account notifications and continue to other pages.</p>
        <form method="post" action="{{ app_url('resend-verification') }}" data-email-verification-action>
            @csrf
            <button class="q-button q-button-primary" type="submit">Send verification email</button>
        </form>
        @if(app()->isLocal() && config('mail.default') === 'log' && session('local_verification_user_id') === auth()->id() && session('local_verification_url'))
            <a class="dq-email-verification__local" data-email-verification-allow href="{{ session('local_verification_url') }}">Verify this local account</a>
        @endif
        <button class="dq-email-verification__close" type="button" data-email-verification-close>Continue in dashboard</button>
    </section>
</div>
<script src="{{ app_url('assets/js/email-verification-modal.js?v='.filemtime(public_path('assets/js/email-verification-modal.js'))) }}" defer></script>
