@props(['items' => null, 'mediaJson' => null])
@php($attachments = $items ?? app(\App\Services\MediaService::class)->decode($mediaJson))
@if(count($attachments))
  <div class="idea-media">
    @foreach($attachments as $attachment)
      @php($mediaUrl = app_media_url($attachment['url'] ?? ''))
      @if($mediaUrl)
        @if(($attachment['type'] ?? '') === 'image')
          <img src="{{ $mediaUrl }}" alt="{{ $attachment['name'] ?? 'Attached image' }}" class="idea-media-image" loading="lazy">
        @elseif(($attachment['type'] ?? '') === 'video')
          <div class="idea-media-video-wrap"><video class="idea-media-video" controls preload="metadata"><source src="{{ $mediaUrl }}"></video></div>
        @else
          <a class="auth-link" href="{{ $mediaUrl }}" target="_blank" rel="noopener noreferrer">{{ $attachment['name'] ?? 'Attachment' }}</a>
        @endif
      @endif
    @endforeach
  </div>
@endif
