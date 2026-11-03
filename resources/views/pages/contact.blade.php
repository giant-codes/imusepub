@extends('layouts.public')
@section('title', 'Contact')
@section('content')
<div class="q-page q-static">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol><li><a href="{{ app_url('') }}">Home</a></li><li aria-current="page">Contact</li></ol></nav>
    <article class="q-card q-static-body">
        <p class="q-eyebrow">CONTACT</p>
        <h1>Contact</h1>
        <p class="q-static-lede">One address, read by a person. There is no ticket system behind this and no bot in front of it.</p>

        <div class="q-static-contact">
            <p class="q-static-email"><a href="mailto:{{ config('mail.from.address') }}">{{ config('mail.from.address') }}</a></p>
            <p class="q-meta">Expected response: <strong>2–3 working days</strong>. Often same day, occasionally a week when something is on fire.</p>
        </div>

        <h2>What to use it for</h2>
        <ul>
            <li>Corrections that are awkward to post publicly — see <a href="{{ app_url('corrections') }}">corrections</a> for the faster routes first.</li>
            <li>Attribution: an imported post that is actually yours, and you want it credited to your account.</li>
            <li>Account trouble that the normal reset flow cannot reach: a lost email, a locked account, a duplicate you want merged.</li>
            <li>Moderation appeals. Include the URL and what you think was wrong with the call.</li>
            <li>Anyone who wants to write for the guide side of the site, rather than just posting. Say what you know and link something you have written.</li>
            <li>Press, and anything legal. Ask for a person, not a statement.</li>
        </ul>

        <h2>What not to use it for</h2>
        <ul>
            <li><strong>General questions about privacy, cybersecurity, or dark-web literacy.</strong> Post them on the site so the discussion and its sources can help other readers.</li>
            <li><strong>Urgent security incidents.</strong> Do not post passwords, payment details, personal data, or active vulnerability details publicly. Contact the relevant service provider through its verified security channel.</li>
            <li><strong>Product or transaction support.</strong> Dark Quora does not sell products or handle third-party transactions.</li>
        </ul>

        <h2>What to include</h2>
        <p>The URL, one sentence saying what is wrong or needed, and your account handle if it is account-related. That is genuinely enough. Long emails get read later than short ones.</p>

        <h2>Before you write</h2>
        <p>Have a look at <a href="{{ app_url('about') }}">about</a>, the <a href="{{ app_url('editorial-policy') }}">editorial policy</a>, and <a href="{{ app_url('how-verification-works') }}">how verification works</a>. A fair number of emails are answered by one of those three pages, and you will get your answer faster by reading them than by waiting for us.</p>

        <p class="q-meta q-static-foot">Postal address available on request; the domain is operated remotely, so there is no walk-in office.</p>
    </article>
</div>
@endsection
