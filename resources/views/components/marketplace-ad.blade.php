@if($ad)
    @php
        $slotClass = 'dq-marketplace-ad--'.$ad['mode'];
    @endphp
    <aside class="dq-marketplace-ad {{ $slotClass }}" data-marketplace-ad aria-label="Marketplace promotion">
        @foreach(['mobile' => 'dq-marketplace-ad__mobile', 'desktop' => 'dq-marketplace-ad__desktop'] as $variant => $class)
            @if($ad[$variant])
                <a class="dq-marketplace-ad__creative {{ $class }}" href="{{ $ad[$variant]['creative']->destination_url }}" target="_self" rel="noopener" aria-label="Marketplace promotion: {{ $ad[$variant]['creative']->name }}" data-ad-device="{{ $variant }}" data-ad-options="{{ json_encode($rotationOptions[$variant] ?? [], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}">
                    <picture style="--dq-ad-ratio: {{ $ad[$variant]['creative']->gif_width }} / {{ $ad[$variant]['creative']->gif_height }};">
                        {{-- Reduced motion: prefer the auto still WebP, else the admin fallback. Only
                             emitted when the file exists, so a reduced-motion visitor never fetches 404. --}}
                        @php($still = ($ad[$variant]['still'] ?? null) ?: $ad[$variant]['fallback'])
                        <source data-ad-still media="(prefers-reduced-motion: reduce)" @if($still) srcset="{{ $still }}" @endif>
                        {{-- Animated WebP when present: roughly 60-80% lighter than the GIF, same frames. --}}
                        <source data-ad-webp type="image/webp" @if($ad[$variant]['webp'] ?? null) srcset="{{ $ad[$variant]['webp'] }}" @endif>
                        <img data-ad-image src="{{ $ad[$variant]['gif'] }}" alt="{{ $ad[$variant]['creative']->alt_text }}" width="{{ $ad[$variant]['creative']->gif_width }}" height="{{ $ad[$variant]['creative']->gif_height }}" loading="lazy" decoding="async">
                    </picture>
                </a>
            @endif
        @endforeach
    </aside>
@endif
