@extends('layouts.public')
@section('title', 'Corrections and updates')
@section('content')
<div class="q-page q-static">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol><li><a href="{{ app_url('') }}">Home</a></li><li aria-current="page">Corrections</li></ol></nav>
    <article class="q-card q-static-body">
        <p class="q-eyebrow">CORRECTIONS</p>
        <h1>Corrections and updates</h1>
        <p class="q-static-lede">Security and privacy information can become outdated as services, software, and threats change. Corrections help readers understand what is known, when it was checked, and where uncertainty remains.</p>

        <h2>What is worth reporting</h2>
        <ul>
            <li><strong>An outdated security claim.</strong> Identify the statement and explain what has changed, with a date and reliable source where possible.</li>
            <li><strong>An inaccurate technical detail.</strong> Point to the relevant passage and include a source readers can verify.</li>
            <li><strong>A broken reference.</strong> Report an unavailable source, moved public resource, or expired discussion link.</li>
            <li><strong>A factual error.</strong> Explain what is incorrect and provide evidence or appropriate context.</li>
            <li><strong>A factual error.</strong> Something stated flatly that is not true.</li>
            <li><strong>A misattribution.</strong> A post credited to the wrong handle, or an imported post that belongs to you.</li>
        </ul>

        <h2>How to send one</h2>
        <ol class="q-static-steps">
            <li><strong>Reply in the thread, if it is open.</strong> This is the best route, because the correction lands next to the thing it corrects and everyone reading later sees it. Replies are permanent and a correcting reply usually outranks the answer it corrects.</li>
            <li><strong>Or use the report link.</strong> Every thread, answer and reply has a report action. Use it for structural problems — a duplicate thread, a broken permalink, wrong attribution — rather than for disagreeing with an opinion.</li>
            <li><strong>Or email <a href="mailto:{{ config('mail.from.address') }}">{{ config('mail.from.address') }}</a></strong> with the URL and a brief description. Use this channel for sensitive or private concerns that should not be posted publicly.</li>
        </ol>
        <p>One report is enough. Duplicate reports do not raise priority and do raise the amount of reading.</p>

        <h2>What happens next</h2>
        <ul>
            <li><strong>Reply-based corrections</strong> need nothing from us. They stand on their own and are the fastest path.</li>
            <li><strong>Structural corrections</strong> are looked at within a few working days. The fix is normally one of: correct the title, re-point a broken link, merge a duplicate, or hide a thread that has fully died with an archived note explaining why.</li>
            <li><strong>Where it is a matter of degree</strong> rather than fact — "this no longer works for everyone" rather than "this is broken" — nothing is hidden. The thread gets a confirmation, which is exactly what the verification system is for. See <a href="{{ app_url('how-verification-works') }}">how verification works</a>.</li>
            <li><strong>Corrections are logged, not silent.</strong> An answer that has been edited once says <em>Edited</em>. A thread that has been hidden says it is archived and why. Nothing changes shape underneath you without the page admitting it.</li>
        </ul>

        <h2>What we will not do</h2>
        <p>We will not silently rewrite an old answer to make it appear current. Historical material remains dated so readers can distinguish the original claim from later corrections.</p>
        <p>Where material is inaccurate, unsafe, or unlawful, moderators may restrict access under the editorial policy. Appropriate corrections and context are added transparently.</p>
    </article>
</div>
@endsection
