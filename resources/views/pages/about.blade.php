@extends('layouts.public')
@section('title', 'About Dark Quora')
@section('content')
<div class="q-page q-static">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol><li><a href="{{ app_url('') }}">Home</a></li><li aria-current="page">About</li></ol></nav>
    <article class="q-card q-static-body">
        <p class="q-eyebrow">ABOUT</p>
        <h1>About Dark Quora</h1>

        <p class="q-static-lede">Dark Quora is a public archive covering dark-web topics, online privacy, cybersecurity, and cryptocurrency security. It includes member contributions and disclosed historical material. Some posts may discuss unlawful activity; all user content can be incomplete, outdated, or inaccurate and is not endorsed by the site. Review sources, dates, and context.</p>

        <h2>What this site is</h2>
        <p>A public archive of discussions, open to guests, with no paywall and no account needed to read. Threads are grouped into {{ number_format($topicCount ?? 308) }} topics; the front page is the community feed. Anyone can read everything. An account is only needed to ask, answer, reply or confirm that something still works.</p>
        <p>Nothing here is curated to look bigger than it is. The numbers on this page are counted from the database, not from a marketing deck.</p>

        <h2>Who runs it</h2>
        <p>A small team: one editor who writes and commissions the long-form guides, and one engineer who builds and maintains the site. Moderation is done by that team plus a handful of long-standing members who were promoted for being reliably right in public rather than for being early.</p>
        <p>Guides are written and revised as dated documents. Their publication and update dates are shown so readers can assess when information was reviewed.</p>

        <h2>When it started</h2>
        <p>The site went live in <strong>October 2026</strong>. The archive underneath it is much older than the software: the earliest discussions carry real 2015 and 2016 dates, and the material runs forward from there. If a thread looks like it was written years ago, that is because it was.</p>

        <h2>The import disclosure, in full</h2>
        <div class="q-static-note">
            <p><strong>A large part of the early archive was imported, not typed here.</strong> Roughly {{ number_format($importedThreads ?? 6539) }} of the {{ number_format($threadCount ?? 6540) }} threads, and their answers and replies, were reconstructed from an external archive and written into this database in bulk.</p>
            <p>Three things follow from that, and we would rather state them plainly than let you work them out:</p>
            <ul>
                <li><strong>The authors are handles, not necessarily accounts.</strong> Imported posts are attributed to the handle that wrote them. Most of those handles have no login behind them, so clicking one takes you to an imported author page rather than a member profile with a follower count. They are real attributions, just not real accounts.</li>
                <li><strong>The dates are historical dates, not publication dates.</strong> An imported thread dated 2015 was written in 2015 by the original author. It was not published on this domain in 2015. Where a date is only known to day precision it is shown as a day, and we do not invent times to make it look more precise.</li>
                <li><strong>Historical posts retain their original wording.</strong> Imported replies keep their original opinions, including claims that later proved inaccurate or outdated. They are not silently revised to appear current.</li>
            </ul>
            <p>Posts written on this site since launch are ordinary member posts and carry ordinary member accounts. The distinction matters most on old threads, where the handle beside an answer is often an archive handle. It is disclosed again in the <a href="{{ app_url('editorial-policy') }}">editorial policy</a>, because it affects how you should read a date and an author name.</p>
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
    </article>
</div>
@endsection
