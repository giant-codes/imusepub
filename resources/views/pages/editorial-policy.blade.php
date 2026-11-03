@extends('layouts.public')
@section('title', 'Editorial policy')
@section('content')
<div class="q-page q-static">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol><li><a href="{{ app_url('') }}">Home</a></li><li aria-current="page">Editorial policy</li></ol></nav>
    <article class="q-card q-static-body">
        <p class="q-eyebrow">EDITORIAL POLICY</p>
        <h1>Editorial policy</h1>
        <p class="q-static-lede">This page exists so you can tell, without guessing, where the words on this site come from, who is allowed to change them, and what the archive actually is.</p>

        <h2>What gets published</h2>
        <p>Almost everything. Dark Quora is a community archive first and an edited publication second, so the bar for a member question or answer is "is this useful and legible", not "would an editor have written it".</p>
        <p>Things that do get removed or hidden:</p>
        <ul>
            <li>Duplicates. The same question asked twice is merged rather than left to compete with itself (see <em>Merging and archiving</em> below).</li>
            <li>Spam and referral noise — a bare link with no sentence around it.</li>
            <li>Answers that are demonstrably wrong <em>and</em> misleading rather than merely incomplete. Being incomplete is normal, so those usually stay with a correcting reply underneath.</li>
            <li>Abuse: personal attacks, and threads where the argument has fully replaced the subject.</li>
        </ul>
        <p>Hidden content is not deleted. It keeps its URL and its history, and the page says so.</p>

        <h2>How moderation works</h2>
        <p>There are two tiers.</p>
        <p><strong>Moderators</strong> are appointed from long-standing members. They are chosen for being reliably right in public, not for tenure or for asking. They have the tools listed below and nothing else.</p>
        <p><strong>Admins</strong> are the small operating team behind the site. They can do everything a moderator can, plus change site settings and appoint moderators.</p>
        <p>Moderation is reactive. Very little is pre-approved: a member's post appears immediately and is dealt with if it becomes a problem. That is a deliberate trade — it keeps the archive growing, at the cost of the occasional bad post being live for a few hours.</p>

        <h2>What a moderator can and cannot do</h2>
        <div class="q-static-split">
            <div>
                <h3>A moderator can</h3>
                <ul>
                    <li>Hide a thread, an answer or a reply (reversible, URL preserved).</li>
                    <li>Record an editorial review, which bypasses the three-member corroboration threshold.</li>
                    <li>Merge a duplicate thread into its twin, and correct an obviously broken title.</li>
                    <li>Resolve reports and leave a short reason.</li>
                </ul>
            </div>
            <div>
                <h3>A moderator cannot</h3>
                <ul>
                    <li>Rewrite your words. An edit by a moderator is rare; the answer body is left as typed, typos and all.</li>
                    <li>Delete anything permanently, except obvious spam.</li>
                    <li>Change who a post is attributed to, or backdate a post to look older.</li>
                    <li>Edit the counts. Likes, replies and verification are computed from rows, never typed in by hand.</li>
                </ul>
            </div>
        </div>

        <h2>Merging and archiving</h2>
        <p><strong>Merging</strong> happens when the same question has been asked twice with the same title. One thread is kept — the one with the higher engagement score — the other's answers and replies are moved into it, and the losing URL answers with a permanent 301 redirect to the winner. Nobody's post is thrown away and no inbound link breaks.</p>
        <p><strong>Archiving</strong> happens when a thread is hidden but worth keeping. The URL stays live, the title, body and answers still render, the page carries a visible "archived" note, and it is served as <code>410 Gone</code> so search engines know it is retired rather than lost. It is dropped from the sitemap at the same time.</p>

        <h2>The import disclosure, in full</h2>
        <div class="q-static-note">
            <p><strong>Most of the early archive was imported in bulk from an external source rather than typed here.</strong> The posts are real discussions; the database they now live in is ours.</p>
            <ul>
                <li><strong>Authorship is by handle.</strong> An imported post is attributed to the handle that wrote it. Almost none of those handles have an account behind them, so their names link to an imported author page instead of a member profile. Where a handle has since been claimed by a real account, the link goes to the profile and the imported page redirects to it.</li>
                <li><strong>Dates are the original dates.</strong> A post carrying a 2015 date was written in 2015. The domain is much newer, so an old thread is old but was not hosted here at the time. Dates are day-precision; no times or timezones are invented to sharpen them.</li>
                <li><strong>Content was not modernised.</strong> Imported opinions, including the ones that aged badly, are left as written.</li>
                <li><strong>Editorial framing was added, posts were not rewritten.</strong> Titles, slugs, topics and meta descriptions were assigned so the material could be navigated. Bodies were left alone.</li>
                <li><strong>Engagement floors exist.</strong> Imported answers and replies carry like counts and engagement scores. Where a native like could not exist, a stored baseline stands in so the archive is not a wall of zeroes.</li>
            </ul>
            <p>Everything posted since launch is an ordinary member post with an ordinary account and timestamp. It is restated on <a href="{{ app_url('about') }}">the about page</a>.</p>
        </div>

        <h2>Corrections</h2>
        <p>Half of this subject area is out of date within a year. Corrections are treated as normal editorial traffic, not as errors — see <a href="{{ app_url('corrections') }}">corrections</a> for how to send one.</p>
    </article>
</div>
@endsection
