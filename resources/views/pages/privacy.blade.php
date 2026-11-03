@extends('layouts.public')
@section('title', 'Privacy policy')
@section('content')
<div class="q-page q-static">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol><li><a href="{{ app_url('') }}">Home</a></li><li aria-current="page">Privacy policy</li></ol></nav>
    <article class="q-card q-static-body">
        <p class="q-eyebrow">PRIVACY POLICY</p>
        <h1>Privacy policy</h1>
        <p class="q-static-lede">This page says exactly what Dark Quora collects, why, where it goes, and how to get rid of it. There is no advertising network on this site, so there is nothing to "personalise" and nobody to sell you to.</p>
        <p class="q-meta q-static-foot">Last updated: {{ now()->format('j F Y') }}. The previous version of this page is superseded; material changes are described at the end.</p>

        <div class="q-static-note">
            <p><strong>The short version.</strong> Reading the site as a guest needs one session cookie. Registering adds your username, email address and password hash. Posting adds your words. We do not run ad trackers, we do not sell data, and you can ask us to correct or delete what we hold.</p>
        </div>

        <h2>What we collect</h2>
        <ul>
            <li><strong>Account data.</strong> Your username, email address and a hashed password (bcrypt). If you change your email, verification is required again.</li>
            <li><strong>Profile data, if you fill it in.</strong> Country, location, short bio and an avatar image. All of it is public by design — that is the point of a profile.</li>
            <li><strong>What you publish.</strong> Questions, answers, replies, likes, follows, drafts and reader-corroboration confirmations, plus the timestamps on them.</li>
            <li><strong>Private messages.</strong> Stored in the same database. In the current model your message is reviewed by an admin who replies on behalf of the recipient, and the same reply thread is what you see.</li>
            <li><strong>Technical data.</strong> IP address, browser user agent and a session identifier, used for session tracking, login throttling and spam control.</li>
            <li><strong>Email delivery logs.</strong> When we send you mail we record the template used, the status, and a SHA-256 hash of the recipient address rather than the address itself.</li>
        </ul>

        <h2 id="cookies">Cookies and sessions</h2>
        <p>We use as few as possible, and all of them are first-party:</p>
        <ul>
            <li><strong>Session cookie</strong> (<code>darkquora_laravel_session</code>) — keeps you signed in between page loads. This is the only cookie a guest may receive.</li>
            <li><strong>CSRF token</strong> — a per-session value that stops other sites posting forms as you. Carried with the session, not as a separate tracking cookie.</li>
        </ul>
        <p>There is no advertising pixel and no third-party embed on thread pages. Analytics, when it is switched on, is a single cookie-free script: it counts page views without setting cookies and without following you across other sites. If that changes, this section changes first and the cookie set will be listed here in full.</p>

        <h2>Why we hold it</h2>
        <ul>
            <li>To run your account: signing in, verifying email, resetting a password.</li>
            <li>To show your posts, and to attribute them correctly if they were imported from the archive.</li>
            <li>To send the emails you would expect — verification, a reply to a thread you follow, a private message, and nothing else unless you opt in.</li>
            <li>To keep the place clean: rate limits, duplicate detection, spam and abuse handling.</li>
            <li>To count things honestly. The figures on the <a href="{{ app_url('about') }}">about page</a> and in the footer are real counts, not estimates.</li>
        </ul>

        <h2>Who else touches it</h2>
        <p>Two processors, both ordinary infrastructure:</p>
        <ul>
            <li><strong>The hosting provider</strong> that serves the site and holds the database.</li>
            <li><strong>The mail provider</strong> that relays our transactional email (SMTP). It sees the recipient address and the message body, exactly as any mail server would.</li>
        </ul>
        <p>Nobody else. There is no data broker in the middle, no advertising exchange, and no profiling of readers.</p>

        <h2>How long we keep it</h2>
        <ul>
            <li><strong>Account and posts:</strong> for as long as the account exists. Posts are the archive, so deleting an account does not automatically erase the words unless you ask.</li>
            <li><strong>Hidden or merged content:</strong> kept, because a thread that was merged usually has inbound links worth honouring.</li>
            <li><strong>Session rows:</strong> expire within the session lifetime and are cleaned up after.</li>
            <li><strong>Mail delivery logs:</strong> kept for a short period so that "did the email send?" has an answer.</li>
            <li><strong>Server logs:</strong> rotated on the host's normal schedule.</li>
        </ul>

        <h2>Your choices</h2>
        <ul>
            <li><strong>Email preferences.</strong> Notification categories can be switched off individually from your settings; account-critical mail such as verification always sends.</li>
            <li><strong>Correction.</strong> Username, email, country, bio and avatar are all editable from your profile.</li>
            <li><strong>Deletion.</strong> Ask via <a href="{{ app_url('contact') }}">contact</a> and we will remove the account. Tell us whether the posts should stay (attributed to the handle) or come down with it.</li>
            <li><strong>Imported attribution.</strong> If an imported post is actually yours and you want it credited to your account, say so — the <a href="{{ app_url('editorial-policy') }}">editorial policy</a> explains the archive this applies to.</li>
        </ul>

        <h2>Children</h2>
        <p>There is no age gate and no age bracket collected. Practically, the site suits readers aged 13 and over, which is the age most jurisdictions start caring about consent to process an email address.</p>

        <h2>Security</h2>
        <p>Passwords are stored as bcrypt hashes, never in plain text. Admin secrets, including SMTP credentials, are encrypted at rest. Sessions are invalidated on password change. No system is perfect, and this one is maintained by a small team rather than a security department — so if you find something, please <a href="{{ app_url('contact') }}">tell us</a>.</p>

        <h2>Changes to this policy</h2>
        <p>When something material changes — a new processor, a new cookie, a change in retention — the date at the top of this page changes and the change is described here rather than quietly applied. Reading the site after a change means the change applies to you.</p>

        <div class="q-static-contact">
            <p class="q-static-email"><a href="mailto:{{ config('mail.from.address') }}">{{ config('mail.from.address') }}</a></p>
            <p class="q-meta">Privacy questions, deletion requests and data corrections. Response within 2–3 working days. See also the <a href="{{ app_url('terms') }}">terms of service</a>.</p>
        </div>
    </article>
</div>
@endsection
