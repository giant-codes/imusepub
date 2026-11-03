@php
    // Facts are counted, not asserted, and cached because the reply archive is large.
    $footerStats = \Illuminate\Support\Facades\Cache::remember('pages.footer.stats', now()->addHours(6), fn () => [
        'threads' => (int) \Illuminate\Support\Facades\DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count(),
        'imported' => (int) \Illuminate\Support\Facades\DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->whereNotNull('historical_source_date')->count(),
        'answers' => (int) \Illuminate\Support\Facades\DB::table('answers')->whereNotNull('published_at')->whereNull('hidden_at')->count(),
        'topics' => (int) \Illuminate\Support\Facades\DB::table('topics')->count(),
        'members' => (int) \Illuminate\Support\Facades\DB::table('users')->count(),
    ]);
    $footerEmail = (string) (app(\App\Services\AdminSettings::class)->get('sender_email') ?: config('mail.from.address', 'info@darkquora.com'));
    $footerSite = rtrim((string) config('app.url'), '/');
@endphp
<footer class="q-footer" role="contentinfo">
    <h2 class="sr-only">Dark Quora: site information, policies and disclaimers</h2>
    <div class="q-footer-inner">
        <div class="q-footer-grid">
            <div class="q-footer-brand">
                <a class="q-brand-link" href="{{ app_url() }}" aria-label="Dark Quora home">@include('layouts._brand')</a>
                <p class="q-footer-tagline">Dark-web literacy, privacy, and digital security.</p>
                <p class="q-footer-about">Dark Quora is a public archive covering online privacy, cybersecurity, cryptocurrency security, and dark-web topics. Posts are user-generated; some may discuss unlawful activity and may be outdated or inaccurate. Check sources, dates, and context before relying on claims.</p>
                <p class="q-footer-stats"><span><strong>{{ number_format($footerStats['threads']) }}</strong> discussions</span><span><strong>{{ number_format($footerStats['answers']) }}</strong> answers</span><span><strong>{{ number_format($footerStats['topics']) }}</strong> topics</span><span><strong>{{ number_format($footerStats['members']) }}</strong> members</span></p>
                <p class="q-footer-badges"><span>Open to read</span><span>No ads</span><span>Unsponsored</span></p>
                <p class="q-footer-note">Statistics are calculated from current database records.</p>
            </div>

            <nav class="q-footer-col" aria-labelledby="q-footer-explore">
                <h2 id="q-footer-explore">Explore</h2>
                <ul>
                    <li><a href="{{ app_url('topics') }}">Browse all topics</a></li>
                    <li><a href="{{ app_url() }}">Latest discussions</a></li>
                    <li><a href="{{ app_url('guides') }}">Guides</a></li>
                    <li><a href="{{ app_url('people') }}">Community members</a></li>
                    <li><a href="{{ app_url('search') }}">Search the archive</a></li>
                </ul>
            </nav>

            <nav class="q-footer-col" aria-labelledby="q-footer-participate">
                <h2 id="q-footer-participate">Take part</h2>
                <ul>
                    <li><a href="{{ app_url('ask') }}">Ask a question</a></li>
                    <li><a href="{{ app_url('signup') }}">Create an account</a></li>
                    <li><a href="{{ $publicMember ? app_url('dashboard') : app_url('login') }}">{{ $publicMember ? 'Your dashboard' : 'Sign in' }}</a></li>
                    <li><a href="{{ app_url('how-verification-works') }}">Confirm something still works</a></li>
                    <li><a href="{{ app_url('corrections') }}">Report a correction</a></li>
                </ul>
            </nav>

            <nav class="q-footer-col" aria-labelledby="q-footer-publisher">
                <h2 id="q-footer-publisher">Who we are</h2>
                <ul>
                    <li><a href="{{ app_url('about') }}">About Dark Quora</a></li>
                    <li><a href="{{ app_url('editorial-policy') }}">Editorial policy</a></li>
                    <li><a href="{{ app_url('how-verification-works') }}">How member corroboration works</a></li>
                    <li><a href="{{ app_url('corrections') }}">Corrections &amp; updates</a></li>
                    <li><a href="{{ app_url('contact') }}">Contact us</a></li>
                </ul>
            </nav>

            <nav class="q-footer-col" aria-labelledby="q-footer-legal">
                <h2 id="q-footer-legal">Policies</h2>
                <ul>
                    <li><a href="{{ app_url('terms') }}">Terms of service</a></li>
                    <li><a href="{{ app_url('privacy') }}">Privacy policy</a></li>
                    <li><a href="{{ app_url('privacy#cookies') }}">Cookies &amp; sessions</a></li>
                    <li><a href="{{ app_url('terms#disclaimer') }}">Content disclaimer</a></li>
                    <li><a href="{{ app_url('sitemap.xml') }}">XML sitemap</a></li>
                </ul>
            </nav>
        </div>

        <div class="q-footer-disclaimers">
            <p><strong>Community discussion, not professional advice.</strong> Posts are written by members and may be incomplete or outdated. They are not financial, investment, legal, or security advice; consult qualified professionals and current official sources for important decisions.</p>
            <p><strong>Member corroboration is not a guarantee.</strong> It records that readers recently reviewed a discussion; it does not establish accuracy, safety, or legality. Information can become outdated. <a href="{{ app_url('how-verification-works') }}">How member corroboration works</a> explains the review threshold and date flags.</p>
            <p><strong>Part of the early archive was imported, and we say so.</strong> {{ number_format($footerStats['imported']) }} of {{ number_format($footerStats['threads']) }} threads were reconstructed in bulk from an older external archive. Historical dates are the original discussion dates, not publication dates on this domain, and imported posts are attributed to the handle that wrote them rather than to a live account. The full disclosure sits in the <a href="{{ app_url('editorial-policy') }}">editorial policy</a> and on the <a href="{{ app_url('about') }}">about page</a>.</p>
            <p><strong>Third-party names and links.</strong> Names and links mentioned in member discussions belong to their respective owners. Dark Quora is not affiliated with or an independent verifier of third-party services.</p>
        </div>

        <div class="q-footer-bottom">
            <p class="q-footer-copy">&copy; {{ date('Y') }} Dark Quora. All rights reserved.</p>
            <p class="q-footer-contact">Independently operated. Editorial and legal enquiries: <a href="mailto:{{ $footerEmail }}">{{ $footerEmail }}</a></p>
            <ul class="q-footer-bottom-links">
                <li><a href="{{ app_url('terms') }}">Terms</a></li>
                <li><a href="{{ app_url('privacy') }}">Privacy</a></li>
                <li><a href="{{ app_url('editorial-policy') }}">Editorial policy</a></li>
                <li><a href="{{ app_url('contact') }}">Contact</a></li>
            </ul>
        </div>
    </div>
</footer>
<script type="application/ld+json">{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'Organization',
    '@id' => $footerSite.'/#organization',
    'name' => 'Dark Quora',
    'alternateName' => 'DarkQuora',
    'url' => $footerSite,
    'logo' => ['@type' => 'ImageObject', 'url' => app_url('assets/img/dark-quora-logo.png'), 'width' => 2172, 'height' => 435],
    'description' => 'Dark Quora is a public discussion archive covering dark-web literacy, online privacy, cybersecurity, cryptocurrency security, and fraud prevention.',
    'foundingDate' => '2026-10',
    'email' => $footerEmail,
    'knowsAbout' => ['dark web literacy', 'cybersecurity', 'online privacy', 'fraud prevention', 'cryptocurrency security', 'threat research', 'operational security'],
    'contactPoint' => ['@type' => 'ContactPoint', 'contactType' => 'editorial and general enquiries', 'email' => $footerEmail, 'url' => app_url('contact')],
    'publishingPrinciples' => app_url('editorial-policy'),
    'correctionsPolicy' => app_url('corrections'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
