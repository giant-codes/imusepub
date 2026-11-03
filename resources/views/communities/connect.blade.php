@extends('layouts.app')
@section('title', 'Connect Telegram Channel')
@section('page-heading', 'Connect Telegram Channel')
@section('content')
<section class="dashboard-card">
  <h1>Prove control of your channel</h1>
  <p>Add {{ $botUsername ? '@'.$botUsername : 'the configured Telegram bot' }} as a channel administrator. Publish the one-use message in that exact channel to prove control. Typing an administrator's username does not connect a channel.</p>
  @if ($challenge && ($proofState['state'] ?? '') === 'pending')
  <div class="auth-notice" data-telegram-proof="{{ $challenge['id'] }}" data-proof-status="{{ app_url('communities/connection_status') }}">
    <p>Publish this exact message in <strong>{{ '@'.$challenge['channel'] }}</strong> before <time datetime="{{ $challenge['expires_at'] }}">{{ \Illuminate\Support\Carbon::parse($challenge['expires_at'])->format('H:i') }}</time>. Use a new channel post, not an edited or forwarded message.</p>
    <label for="telegram-proof-message">One-use verification message</label><textarea id="telegram-proof-message" readonly rows="3">{{ $challenge['message'] }}</textarea>
    <p role="status" aria-live="polite" data-proof-feedback>Waiting for the signed Telegram callback. You may delete the verification message from Telegram after connection succeeds.</p>
    <button class="auth-btn auth-btn--ghost" type="button" data-proof-check>Check connection</button>
    <p>Real verification requires an explicitly configured reachable HTTPS callback. Localhost alone cannot receive Telegram callbacks. Dark Quora does not post or register a webhook for you.</p>
  </div>
  @elseif (($proofState['state'] ?? '') === 'connected')
    <p class="auth-notice">Channel control verified.</p><a class="auth-btn" href="{{ $proofState['url'] }}">Open channel</a>
  @elseif (($proofState['state'] ?? '') === 'expired')
    <p class="auth-error" role="status">This message expired. Create a new verification message below.</p>
  @elseif (($proofState['state'] ?? '') === 'unavailable')
    <p class="auth-error" role="status">This channel is already connected. Existing ownership was preserved and this challenge cannot be reused.</p>
  @endif
  <form class="auth-form" method="post" action="{{ app_url('communities/connect_telegram') }}">@csrf<input type="hidden" name="action" value="connect_telegram"><label for="channel">Public channel username</label><input id="channel" name="channel" value="{{ old('channel') }}" placeholder="yourchannel" maxlength="33" required><button class="auth-btn">Create verification message</button></form>
</section>
@endsection
@push('scripts')<script src="{{ app_url('assets/js/telegram-connect.js') }}" defer></script>@endpush
