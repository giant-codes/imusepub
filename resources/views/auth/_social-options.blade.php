<div class="dq-social-options" aria-labelledby="social-options-title">
  <div class="dq-social-divider" id="social-options-title"><span class="dq-social-divider-desktop">Or Continue with</span><span class="dq-social-divider-mobile">or continue with</span></div>
  <div class="dq-social-buttons" role="group" aria-label="Social sign-in options" aria-describedby="social-options-status">
    <a class="dq-social-button dq-social-google" href="{{ app_url('auth/google/'.($googleMode ?? 'login')) }}" title="Continue with Google">
      <svg class="dq-social-logo" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#4285F4" d="M21.6 12.23c0-.71-.06-1.39-.18-2.05H12v3.88h5.38a4.6 4.6 0 0 1-1.99 3.02v2.51h3.23c1.89-1.74 2.98-4.3 2.98-7.36Z"/><path fill="#34A853" d="M12 22c2.7 0 4.96-.9 6.62-2.41l-3.23-2.51c-.9.6-2.05.97-3.39.97-2.61 0-4.82-1.76-5.61-4.12H3.05v2.59A10 10 0 0 0 12 22Z"/><path fill="#FBBC05" d="M6.39 13.93a6 6 0 0 1 0-3.86V7.48H3.05a10 10 0 0 0 0 9.04l3.34-2.59Z"/><path fill="#EA4335" d="M12 5.95c1.47 0 2.78.51 3.82 1.51l2.86-2.86A9.62 9.62 0 0 0 12 2a10 10 0 0 0-8.95 5.48l3.34 2.59C7.18 7.71 9.39 5.95 12 5.95Z"/></svg>
      <span>Google</span>
    </a>
    <a class="dq-social-button" href="{{ app_url('auth/github/'.($googleMode ?? 'login')) }}" title="Continue with GitHub"><i class="bi bi-github dq-social-logo" aria-hidden="true"></i><span>GitHub</span></a>
    <a class="dq-social-button dq-social-telegram" href="{{ app_url('auth/telegram/'.($googleMode ?? 'login')) }}" title="Continue with Telegram"><i class="bi bi-telegram dq-social-logo" aria-hidden="true"></i><span>Telegram</span></a>
  </div>
  <p class="dq-social-status" id="social-options-status">Continue securely with Google, GitHub, or Telegram.</p>
</div>
