@php($telegram = app(\App\Services\TelegramService::class)->present($post))
@php($mediaProtected = app(\App\Services\AdminSettings::class)->contentProtectionEnabled())
<div data-telegram-region="media" data-telegram-key="{{ hash('sha256', json_encode(array_intersect_key($telegram, array_flip(['remote', 'source', 'url', 'kind', 'name', 'download']))).($mediaProtected ? ':protected' : ':open')) }}">
@if ($telegram['remote'] && $telegram['source'] !== '')
  <div class="telegram-post-embed"><iframe class="telegram-post-frame" src="{{ $telegram['source'] . '?embed=1&userpic=false' }}" title="Telegram post" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; fullscreen" allowfullscreen></iframe></div>
@elseif ($telegram['url'] !== '' && $telegram['kind'] === 'image')
  @if(!$mediaProtected)<a class="telegram-image-link" href="{{ $telegram['url'] }}" target="_blank" rel="noopener">@endif<img class="telegram-media" src="{{ $telegram['url'] }}" alt="{{ $telegram['name'] }}" loading="lazy">@if(!$mediaProtected)</a>@endif
@elseif ($telegram['url'] !== '' && $telegram['kind'] === 'video')
  <video class="telegram-media telegram-native-video" controls @if($mediaProtected) controlslist="nodownload" @endif preload="metadata" playsinline><source src="{{ $telegram['url'] }}">Your browser cannot play this video.</video>
@elseif ($telegram['url'] !== '' && $telegram['kind'] === 'audio')
  <p class="telegram-attachment-name">{{ $telegram['name'] }}</p><audio class="telegram-audio" controls @if($mediaProtected) controlslist="nodownload" @endif preload="metadata"><source src="{{ $telegram['url'] }}">Your browser cannot play this audio.</audio>
@elseif ($telegram['kind'] === 'document' && $telegram['download'] !== '' && (($telegram['metadata']['status'] ?? '') === 'cached' || $telegram['url'] !== ''))
  @if($mediaProtected)<p class="telegram-attachment-name">{{ $telegram['name'] }}<small> Attachment downloads are disabled.</small></p>@else<a class="telegram-document" href="{{ $telegram['download'] }}"><i class="bi bi-file-earmark-arrow-down" aria-hidden="true"></i><span>{{ $telegram['name'] }}<small>Download attachment @if (! empty($telegram['metadata']['size'])) · {{ number_format($telegram['metadata']['size'] / 1024, 1) }} KB @endif</small></span></a>@endif
@elseif ($telegram['kind'] !== '' && $telegram['source'] === '')
  <p class="auth-subtitle">This attachment is unavailable here. Open the original channel in Telegram to view it.</p>
@endif
</div>
<div data-telegram-region="download" data-telegram-key="{{ hash('sha256', $telegram['url'].$telegram['download'].$telegram['kind'].$telegram['name'].($telegram['remote'] ? '1' : '0').($mediaProtected ? ':protected' : ':open')) }}">
@if (!$mediaProtected && $telegram['url'] !== '' && in_array($telegram['kind'], ['image', 'video', 'audio'], true) && $telegram['download'] !== '' && ! $telegram['remote'])
  <p class="telegram-download"><a href="{{ $telegram['download'] }}" download="{{ $telegram['name'] }}">Download {{ $telegram['kind'] }}</a></p>
@endif
</div>
<div data-telegram-region="caption" data-telegram-key="{{ hash('sha256', $telegram['caption']) }}">@if ($telegram['caption'] !== '')<div class="telegram-caption">{!! $telegram['caption'] !!}</div>@endif</div>
<div data-telegram-region="preview" data-telegram-key="{{ hash('sha256', $telegram['preview'].$telegram['previewLink'].$telegram['kind'].($telegram['remote'] ? '1' : '0')) }}">@if ($telegram['preview'] !== '' && $telegram['previewLink'] !== '' && $telegram['kind'] !== 'image' && ! $telegram['remote'])<a class="link-preview" href="{{ $telegram['previewLink'] }}" target="_blank" rel="noopener noreferrer"><img class="link-preview-image" src="{{ $telegram['preview'] }}" alt="Link preview" loading="lazy"><span>{{ parse_url($telegram['previewLink'], PHP_URL_HOST) }}</span></a>@endif</div>
<div data-telegram-region="original" data-telegram-key="{{ $telegram['source'] }}">@if ($telegram['source'] !== '')<p class="telegram-original"><a href="{{ $telegram['source'] }}" target="_blank" rel="noopener noreferrer">View original post in Telegram ↗</a></p>@endif</div>
