<div class="q-topic-pill-marquee" role="group" aria-label="Browse topics">
    <div class="q-topic-pill-track">
        @foreach([false, true] as $duplicate)
            <div class="q-topic-pill-set" @if($duplicate) aria-hidden="true" @endif>
                @foreach($topics as $topic)
                    <a class="q-topic-chip" href="{{ app_url('topics/'.$topic->slug) }}" @if($duplicate) tabindex="-1" @endif>
                        <i class="{{ \App\Support\TopicIcons::for($topic->icon ?? null, $topic->slug) }}" aria-hidden="true"></i>{{ $topic->name }}
                    </a>
                @endforeach
            </div>
        @endforeach
    </div>
</div>
