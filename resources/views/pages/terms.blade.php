@extends('layouts.public')
@section('title', 'Terms of service')
@section('content')
<div class="q-page q-static">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol><li><a href="{{ app_url('') }}">Home</a></li><li aria-current="page">Terms of service</li></ol></nav>
    <article class="q-card q-static-body">
        <p class="q-eyebrow">TERMS OF SERVICE</p>
        <h1>Terms of service</h1>
        <p class="q-static-lede">The rules for using Dark Quora. They are short, and they are written to be read once rather than skimmed past — especially the part about what the site does and does not promise.</p>
        <p class="q-meta q-static-foot">Last updated: {{ now()->format('j F Y') }}. Using the site means you accept these terms.</p>

        <div class="q-static-note">
            <p><strong>The short version.</strong> Be a real person, post things that are true as far as you know, do not spam. You keep your words; you let us show them. Nothing here is professional advice. Read the <a href="#disclaimer">disclaimer</a> below, because it is the part that matters.</p>
        </div>

        <h2>Who can use the site</h2>
        <p>Anyone can read Dark Quora without an account. To ask, answer, reply, like or confirm something you need a free account. In practice the site suits people aged 13 and over. One person, one account — sockpuppets are allowed but should not vote alongside each other as if independent.</p>

        <h2>Your account</h2>
        <ul>
            <li>Give a working email address and keep it current. It is the only way to reset a password, and a lost address is the most common support case.</li>
            <li>Choose a username you are willing to be quoted under; it is public and it appears on everything you post.</li>
            <li>Keep the password to yourself. Everything done from your account is treated as done by you.</li>
        </ul>

        <h2>Your content, and the licence you give us</h2>
        <p><strong>You keep ownership of what you write.</strong> We claim no copyright in your questions and answers.</p>
        <p>By posting, you grant Dark Quora a non-exclusive, worldwide, royalty-free licence to store, display, format and distribute that content as part of the site — including in feeds, sitemaps and search results — for as long as the site exists. This is what makes an archive an archive: a thread has to still be there when someone finds it in two years.</p>
        <p>You confirm that what you post is yours to post, and that quoting someone else is attributed rather than copied wholesale. Quoting a paragraph with a link is normal and welcome; republishing an entire article is a judgement call.</p>

        <h2>Acceptable use</h2>
        <ul>
            <li><strong>Do not spam.</strong> A bare referral link with no sentence around it, the same answer pasted into six threads, or an affiliate link disguised as a recommendation.</li>
            <li><strong>Do not abuse people.</strong> Disagreement is the product; personal attacks are noise.</li>
            <li><strong>Do not scrape abusively.</strong> A polite crawler is welcome. Hammering the site hard enough to affect readers is not.</li>
            <li><strong>Do not fake corroboration.</strong> Only confirm that you reviewed a claim or source when you actually did so.</li>
            <li><strong>Disclose your interest</strong> when discussing a product, service, or organization you are connected to.</li>
        </ul>

        <h2>Moderation, hiding and merging</h2>
        <p>Moderators can hide content, merge duplicates and move threads. Hidden content is not deleted: the URL keeps working and the page says that it was hidden. Duplicate questions are merged rather than left to compete, and the losing URL redirects. What gets removed, and what a moderator can and cannot do, is set out in full in the <a href="{{ app_url('editorial-policy') }}">editorial policy</a>.</p>
        <p>An appeal goes to the same address as everything else — see <a href="{{ app_url('corrections') }}">corrections</a> — and is answered by a person.</p>

        <h2>Verification, and what it means</h2>
        <p>Any reader with a sufficiently established account can confirm that a thread still works. Independent confirmations "verify" it; a single moderator can verify directly. The thresholds, the staleness flags and the moderator override are described in <a href="{{ app_url('how-verification-works') }}">how verification works</a>.</p>
        <p>Member corroboration is a discussion signal. It is not a certification, independent audit, or endorsement of a claim or third party.</p>

        <h2>The imported archive</h2>
        <div class="q-static-note">
            <p>Part of the early archive was reconstructed in bulk from an older external archive and non-destructively written into this database. Historical dates are original discussion dates rather than publication dates here, and imported posts are attributed to the handle that wrote them rather than to a live account. This is disclosed on the <a href="{{ app_url('about') }}">about page</a> and in the <a href="{{ app_url('editorial-policy') }}">editorial policy</a>, because it changes how a date and an author line should be read.</p>
        </div>

        <h2>External sites and third-party services</h2>
        <p>Dark Quora is not affiliated with external websites, exchanges, or services mentioned by users; their names and marks belong to their owners. We do not process third-party transactions or independently verify external links. Use caution when leaving the site and do not share credentials or payment details.</p>

        <h2 id="disclaimer">Disclaimers</h2>
        <p><strong>Community answers, not professional advice.</strong> Threads are written by members rather than by an institution. Nothing on this site is financial, investment, legal, accounting or tax advice, and no member relationship is created by reading it. Where money is involved, treat a thread as a starting point for your own due diligence.</p>
        <p><strong>No warranty of accuracy.</strong> The site is provided as-is and as-available. User-generated material may be incomplete, outdated, or incorrect, and security conditions can change. We review reports and publish corrections where appropriate, but cannot guarantee that every issue will be found.</p>
        <p><strong>No warranty of availability.</strong> The site may go down for maintenance or for reasons outside our control. The archive is kept, but a window of downtime is not a breach of these terms.</p>

        <h2>Limits of liability</h2>
        <p>To the extent the law allows, Dark Quora and its operators are not liable for indirect or consequential loss arising from use of the site, including reliance on user-generated material or interactions with third-party services. This section does not limit rights that cannot be limited under applicable law.</p>

        <h2>Ending your account</h2>
        <p>You can leave at any time; ask through <a href="{{ app_url('contact') }}">contact</a> and say whether your posts should stay (attributed to the handle) or come down with the account. We may suspend an account that spams, abuses the archive or attacks people, and will say why.</p>

        <h2>Changes to these terms</h2>
        <p>Material changes are dated at the top of this page and described in place. Continuing to use the site after a change means the new terms apply. If a change is significant enough to matter to you, it will be said plainly rather than buried.</p>

        <h2>Which law applies</h2>
        <p>The site is operated remotely by a small independent team, so there is no walk-in office; a postal address is available on request. These terms are governed by the laws applicable at the operator's principal place of business, and disputes are handled by conversation first.</p>

        <div class="q-static-contact">
            <p class="q-static-email"><a href="mailto:{{ config('mail.from.address') }}">{{ config('mail.from.address') }}</a></p>
            <p class="q-meta">For anything legal, or anything that needs a person rather than a form. See also the <a href="{{ app_url('privacy') }}">privacy policy</a> and the <a href="{{ app_url('editorial-policy') }}">editorial policy</a>.</p>
        </div>
    </article>
</div>
@endsection
