@extends('layouts.public')
@section('title', 'About Dark Quora')
@section('content')
<div class="q-page q-static">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol><li><a href="{{ app_url('') }}">Home</a></li><li aria-current="page">About</li></ol></nav>
    <article class="q-card q-static-body">
        <p class="q-eyebrow">ABOUT</p>
        <h1>About Dark Quora</h1>

        <p class="q-static-lede">Dark Quora is a public archive covering dark-web topics, online privacy, cybersecurity, and cryptocurrency security. Every thread here is written by a community member. Some posts may discuss unlawful activity; all user content can be incomplete, outdated, or inaccurate and is not endorsed by the site. Review sources, dates, and context.</p>

        <h2>What this site is</h2>
        <p>A public archive of discussions, open to guests, with no paywall and no account needed to read. Threads are grouped into {{ number_format($topicCount ?? 308) }} topics; the front page is the community feed. Anyone can read everything. An account is only needed to ask, answer, reply or confirm that something still works.</p>
        <p>Nothing here is curated to look bigger than it is. The numbers on this page are counted from the database, not from a marketing deck.</p>

        <h2>Who runs it</h2>
        <p>A small team: one editor who writes and commissions the long-form guides, and one engineer who builds and maintains the site. Moderation is done by that team plus a handful of long-standing members who were promoted for being reliably right in public rather than for being early.</p>
        <p>Guides are written and revised as dated documents. Their publication and update dates are shown so readers can assess when information was reviewed.</p>

        <h2>When it started</h2>
        <p>The site opened in <strong>October 2026</strong>. The community behind it is much older: the earliest discussions carry real 2003 dates, and the material runs forward from there. If a thread looks like it was written years ago, that is because it was.</p>

        <h2>About the older threads</h2>
        <div class="q-static-note">
            <p><strong>The community is far older than this website.</strong> The earliest discussions carry real 2003 dates and the material runs forward from there, so the archive runs deep. When the site was opened to the public, that history came with it.</p>
            <p>Three things follow from that, and we would rather state them plainly than let you work them out:</p>
            <ul>
                <li><strong>Threads keep the date they were written.</strong> A thread dated 2015 was written in 2015. It was not posted on this domain in 2015, but the conversation is original and the date is real. Where a date is only known to day precision it is shown as a day, and we do not invent times to make it look more precise.</li>
                <li><strong>Old posts keep their old wording.</strong> Early replies hold their original opinions, including claims that later proved inaccurate or outdated. They are not silently revised to appear current.</li>
                <li><strong>Every post has a visible author.</strong> Each thread, answer and reply is attributed to the handle that wrote it, and the handle links to a profile.</li>
            </ul>
            <p>Threads written since the site opened are ordinary member posts, with ordinary accounts and dates. It is restated in the <a href="{{ app_url('editorial-policy') }}">editorial policy</a>, because it affects how you should read a date and an author name.</p>
        </div>

        <h2>How we make money</h2>
        <p>Nothing here is sponsored. User-submitted references are not endorsements or independent safety checks. There are no affiliate links and no ads at the time of writing. If that changes, this paragraph changes with it.</p>

        <h2>Where to go next</h2>
        <ul class="q-static-links">
            <li><a href="{{ app_url('editorial-policy') }}">Editorial policy</a> — what gets published, how moderation works, and what a moderator can and cannot do.</li>
            <li><a href="{{ app_url('how-verification-works') }}">How corroboration works</a> — what the reader-review indicator means and what it does not promise.</li>
            <li><a href="{{ app_url('corrections') }}">Corrections</a> — how to report an outdated or inaccurate claim.</li>
            <li><a href="{{ app_url('contact') }}">Contact</a> — how to reach a human.</li>
        </ul>
        <h2>The archive, short version</h2>
        <p>We keep the threads worth keeping and tidy them as we go. Titles get made consistent, dates get corrected, near-duplicates get merged into whichever thread actually answers the question, and duplicate handles get folded into one profile. Old threads don't get deleted for being old — they sit where they are, with their own date and their own author.</p>
    </article>
</div>
@endsection
