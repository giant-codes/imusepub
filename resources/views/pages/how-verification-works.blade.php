@extends('layouts.public')
@section('title', 'How member corroboration works')
@section('content')
<div class="q-page q-static">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol><li><a href="{{ app_url('') }}">Home</a></li><li aria-current="page">How member corroboration works</li></ol></nav>
    <article class="q-card q-static-body">
        <p class="q-eyebrow">COMMUNITY REVIEW</p>
        <h1>How member corroboration works</h1>
        <p class="q-static-lede">Reader corroboration records that several members have recently reviewed a public claim or its sources. It helps distinguish recent discussion from older material, but it does not establish accuracy, safety, or legality.</p>

        <div class="q-static-note">
            <p><strong>Corroboration is a signal, not a guarantee.</strong> Independent readers can add context, but their agreement is not an audit or proof. Treat a corroborated thread as <em>recently reviewed by members</em>, not as validated or safe to act on.</p>
        </div>

        <h2>How a discussion is corroborated</h2>
        <ol class="q-static-steps">
            <li>A thread earns the button after it has been read and discussed like any other. The button reads <strong>"Confirm recent context"</strong>.</li>
            <li>A signed-in member presses it once and the score rises by half a point out of ten. One row per member per thread, so pressing it twice changes nothing.</li>
            <li>Most threads already carry a starting score in the sixes to the nines, from members who reviewed them earlier. When the score reaches <strong>10</strong>, the discussion is marked recently corroborated and the date is recorded. It stops accepting confirmations at that point.</li>
            <li>From then on the thread carries a line under its title: <em>Recently corroborated · {how long ago}</em>.</li>
        </ol>

        <h2>Who is allowed to confirm</h2>
        <p>Not everyone, and the bar is about not being a drive-by. You need either of:</p>
        <ul>
            <li>An account at least <strong>7 days old</strong>, or</li>
            <li><strong>10 or more posts</strong> and a verified email address.</li>
        </ul>
        <p>The second route exists so a newer but genuinely active member is not shut out, and so the settled part of the archive is not gated behind account age alone.</p>
        <p>Two further rules:</p>
        <ul>
            <li><strong>You cannot confirm your own question.</strong> The person who asked is the least neutral party in the room.</li>
            <li><strong>Confirmation is rate limited</strong> to a handful per hour, so one enthusiastic member cannot walk the whole archive in an evening.</li>
        </ul>

        <h2>Moderator override</h2>
        <p>A moderator can record an editorial review, taking the score straight to 10 and skipping the wait. The review date is shown, and it does not represent a guarantee or endorsement.</p>
        <p>The override is not silent. The verification date is the date a moderator set it, and the thread behaves from then on exactly like any other verified thread.</p>

        <h2>What the age flags mean</h2>
        <div class="q-static-split">
            <div>
                <h3>At 90 days</h3>
                <p>The line changes to a muted <em>Last verified {n} days ago — may be outdated</em>. Nothing is hidden and nothing is re-counted. It is a nudge: the confirmation has gone stale, read it with that in mind.</p>
            </div>
            <div>
                <h3>At 180 days</h3>
                <p>The thread drops out of the <strong>top-20 block</strong> on its hub page, so the most reliable material is what a visitor sees first. It stays in the normal paginated grid, stays in the sitemap, and keeps its URL and its verification line.</p>
            </div>
        </div>
        <p>A thread that has never been verified is not treated as stale. Most of the archive falls into that category, and the flags only ever apply to something that was once confirmed.</p>

        <h2>What verification does not do</h2>
        <ul>
            <li><strong>It does not reorder the hub grid.</strong> The grid is ordered by engagement. Verification only affects the top-20 block, and only by exclusion once it goes stale.</li>
            <li><strong>It does not change the date shown.</strong> A 2015 thread verified today is still a 2015 thread; only the verification line is new.</li>
            <li><strong>It does not validate technical or operational claims.</strong> Member confirmation does not establish that a claim is accurate, lawful, or safe to follow.</li>
            <li><strong>It cannot be bought or backdated.</strong> The date is whatever the third confirmation or the moderator's action wrote.</li>
        </ul>

        <h2>If a corroborated thread needs correction</h2>
        <p>Reply with the correction and source. A thread that has reached its confirmation threshold will not accept additional confirmations, so updates belong in the discussion. Moderators may restrict access to material that is inaccurate, unsafe, or unlawful, and record the reason in an archive note.</p>

        <p class="q-meta q-static-foot">See also <a href="{{ app_url('corrections') }}">corrections</a> and the <a href="{{ app_url('editorial-policy') }}">editorial policy</a>.</p>
    </article>
</div>
@endsection
