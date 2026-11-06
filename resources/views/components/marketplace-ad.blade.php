@if($ad)
    @php
        $slotClass = 'dq-marketplace-ad--'.$ad['mode'];
    @endphp
    <aside class="dq-marketplace-ad {{ $slotClass }}" data-marketplace-ad aria-label="Marketplace promotion">
        @foreach(['mobile' => 'dq-marketplace-ad__mobile', 'desktop' => 'dq-marketplace-ad__desktop'] as $variant => $class)
            @if($ad[$variant])
                <a class="dq-marketplace-ad__creative {{ $class }}" href="{{ $ad[$variant]['creative']->destination_url }}" target="_self" rel="noopener" aria-label="Marketplace promotion: {{ $ad[$variant]['creative']->name }}">
                    <picture style="--dq-ad-ratio: {{ $ad[$variant]['creative']->gif_width }} / {{ $ad[$variant]['creative']->gif_height }};">
                        {{-- Only when the service set a fallback, i.e. fallback_path is set AND the
                             file exists, so a reduced-motion visitor never fetches a 404 still. --}}
                        @if($ad[$variant]['fallback'])<source media="(prefers-reduced-motion: reduce)" srcset="{{ $ad[$variant]['fallback'] }}">@endif
                        <img src="{{ $ad[$variant]['gif'] }}" alt="{{ $ad[$variant]['creative']->alt_text }}" width="{{ $ad[$variant]['creative']->gif_width }}" height="{{ $ad[$variant]['creative']->gif_height }}" loading="lazy" decoding="async">
                    </picture>
                </a>
            @endif
        @endforeach
    </aside>
@endif
