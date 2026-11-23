@extends('admin.layout')
@section('title', isset($item) ? 'Edit scheduled discussion' : 'Schedule a discussion')
@section('content')
@php($questionDefaults = $defaults['question'] ?? [])
@php($answerDefaults = old('answers', $defaults['answers'] ?? []))
<header class="q-admin-heading">
    <p>CONTENT</p>
    <h1>{{ isset($item) ? 'Edit scheduled discussion' : 'Schedule a discussion' }}</h1>
    <span>Build the full question-and-answer thread. The content stays out of public pages until its scheduled time.</span>
</header>
<section class="q-admin-panel scheduled-form-panel">
    <form method="post" action="{{ isset($item) ? app_url('admin/scheduled-discussions/'.$item->id) : app_url('admin/scheduled-discussions') }}">
        @csrf
        @if(isset($item)) @method('PUT') @endif
        <label>Publish date and time <small>(Africa/Kampala)</small><input type="datetime-local" name="scheduled_at" required value="{{ old('scheduled_at', $scheduledValue) }}"></label>

        <fieldset class="scheduled-item">
            <legend>Question</legend>
            <label>Title<input name="question[title]" maxlength="180" required value="{{ old('question.title', $questionDefaults['title'] ?? '') }}"></label>
            <label>Question body<textarea name="question[body]" maxlength="15000" rows="6" required>{{ old('question.body', $questionDefaults['body'] ?? '') }}</textarea></label>
            <div class="scheduled-author-grid">
                <label>Attribute to a member<select name="question[user_id]"><option value="">Choose member…</option>@foreach($users as $user)<option value="{{ $user->id }}" @selected((string) old('question.user_id', $questionDefaults['user_id'] ?? '') === (string) $user->id)>{{ '@'.$user->username }} (#{{ $user->id }})</option>@endforeach</select></label>
                <label>Or display name<input name="question[author_name]" maxlength="255" placeholder="@username" value="{{ old('question.author_name', $questionDefaults['author_name'] ?? '') }}"></label>
            </div>
            <fieldset><legend>Topics</legend><div class="q-admin-topic-list">@foreach($topics as $topic)<label class="q-admin-check"><input type="checkbox" name="topic_ids[]" value="{{ $topic->id }}" @checked(in_array((string) $topic->id, array_map('strval', old('topic_ids', $defaults['topic_ids'] ?? [])), true))>{{ $topic->name }}</label>@endforeach</div></fieldset>
        </fieldset>

        <div class="scheduled-section-heading"><h2>Answers and replies</h2><button class="q-admin-button q-admin-ghost" type="button" data-add-answer>Add answer</button></div>
        <div data-answer-list>
            @foreach($answerDefaults as $answerIndex => $answer)
                <fieldset class="scheduled-item" data-answer>
                    <legend>Answer {{ $answerIndex + 1 }}</legend>
                    <button class="q-admin-link-button scheduled-remove" type="button" data-remove-answer>Remove answer</button>
                    <label>Answer body<textarea name="answers[{{ $answerIndex }}][body]" maxlength="15000" rows="5" required>{{ old("answers.$answerIndex.body", $answer['body'] ?? '') }}</textarea></label>
                    <div class="scheduled-author-grid">
                        <label>Attribute to a member<select name="answers[{{ $answerIndex }}][user_id]"><option value="">Choose member…</option>@foreach($users as $user)<option value="{{ $user->id }}" @selected((string) old("answers.$answerIndex.user_id", $answer['user_id'] ?? '') === (string) $user->id)>{{ '@'.$user->username }} (#{{ $user->id }})</option>@endforeach</select></label>
                        <label>Or display name<input name="answers[{{ $answerIndex }}][author_name]" maxlength="255" placeholder="@username" value="{{ old("answers.$answerIndex.author_name", $answer['author_name'] ?? '') }}"></label>
                    </div>
                    <div class="scheduled-replies">
                        <div class="scheduled-section-heading"><h3>Replies</h3><button class="q-admin-button q-admin-ghost" type="button" data-add-reply>Add reply</button></div>
                        <div data-reply-list>
                            @foreach(old("answers.$answerIndex.replies", $answer['replies'] ?? []) as $replyIndex => $reply)
                                <fieldset class="scheduled-reply" data-reply>
                                    <legend>Reply {{ $replyIndex + 1 }}</legend>
                                    <button class="q-admin-link-button scheduled-remove" type="button" data-remove-reply>Remove reply</button>
                                    <label>Reply body<textarea name="answers[{{ $answerIndex }}][replies][{{ $replyIndex }}][body]" maxlength="15000" rows="3" required>{{ old("answers.$answerIndex.replies.$replyIndex.body", $reply['body'] ?? '') }}</textarea></label>
                                    <div class="scheduled-author-grid">
                                        <label>Attribute to a member<select name="answers[{{ $answerIndex }}][replies][{{ $replyIndex }}][user_id]"><option value="">Choose member…</option>@foreach($users as $user)<option value="{{ $user->id }}" @selected((string) old("answers.$answerIndex.replies.$replyIndex.user_id", $reply['user_id'] ?? '') === (string) $user->id)>{{ '@'.$user->username }} (#{{ $user->id }})</option>@endforeach</select></label>
                                        <label>Or display name<input name="answers[{{ $answerIndex }}][replies][{{ $replyIndex }}][author_name]" maxlength="255" placeholder="@username" value="{{ old("answers.$answerIndex.replies.$replyIndex.author_name", $reply['author_name'] ?? '') }}"></label>
                                    </div>
                                </fieldset>
                            @endforeach
                        </div>
                    </div>
                </fieldset>
            @endforeach
        </div>
        <p class="scheduled-note">At publication, each question, answer, and reply receives a random aggregate starting count of 159–259 likes. Each item then receives 15 more aggregate likes every month from its own publish time. Replies publish with their parent answer.</p>
        <button class="q-admin-button" type="submit">{{ isset($item) ? 'Save schedule' : 'Schedule discussion' }}</button>
        <a class="q-admin-button q-admin-ghost" href="{{ app_url('admin/scheduled-discussions') }}">Back to schedule list</a>
    </form>
</section>
<template id="scheduled-answer-template">
    <fieldset class="scheduled-item" data-answer><legend>Answer __A_LABEL__</legend><button class="q-admin-link-button scheduled-remove" type="button" data-remove-answer>Remove answer</button>
        <label>Answer body<textarea name="answers[__A__][body]" maxlength="15000" rows="5" required></textarea></label>
        <div class="scheduled-author-grid"><label>Attribute to a member<select name="answers[__A__][user_id]"><option value="">Choose member…</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ '@'.$user->username }} (#{{ $user->id }})</option>@endforeach</select></label><label>Or display name<input name="answers[__A__][author_name]" maxlength="255" placeholder="@username"></label></div>
        <div class="scheduled-replies"><div class="scheduled-section-heading"><h3>Replies</h3><button class="q-admin-button q-admin-ghost" type="button" data-add-reply>Add reply</button></div><div data-reply-list></div></div>
    </fieldset>
</template>
<template id="scheduled-reply-template">
    <fieldset class="scheduled-reply" data-reply><legend>Reply __R_LABEL__</legend><button class="q-admin-link-button scheduled-remove" type="button" data-remove-reply>Remove reply</button>
        <label>Reply body<textarea name="answers[__A__][replies][__R__][body]" maxlength="15000" rows="3" required></textarea></label>
        <div class="scheduled-author-grid"><label>Attribute to a member<select name="answers[__A__][replies][__R__][user_id]"><option value="">Choose member…</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ '@'.$user->username }} (#{{ $user->id }})</option>@endforeach</select></label><label>Or display name<input name="answers[__A__][replies][__R__][author_name]" maxlength="255" placeholder="@username"></label></div>
    </fieldset>
</template>
@endsection
@push('scripts')
<script>
(() => {
    const list = document.querySelector('[data-answer-list]');
    if (!list) return;
    const answerTemplate = document.querySelector('#scheduled-answer-template').innerHTML;
    const replyTemplate = document.querySelector('#scheduled-reply-template').innerHTML;
    const answerIndexFrom = answer => {
        const name = answer.querySelector('textarea[name^="answers["]')?.name || '';
        return Number(name.match(/^answers\[(\d+)\]/)?.[1] || 0);
    };
    let answerIndex = Math.max(-1, ...[...list.querySelectorAll('[data-answer]')].map(answerIndexFrom)) + 1;
    document.querySelector('[data-add-answer]').addEventListener('click', () => {
        const html = answerTemplate.replaceAll('__A__', answerIndex).replaceAll('__A_LABEL__', String(answerIndex + 1));
        list.insertAdjacentHTML('beforeend', html);
        answerIndex++;
    });
    list.addEventListener('click', event => {
        if (event.target.closest('[data-remove-answer]')) {
            if (list.querySelectorAll('[data-answer]').length > 1) event.target.closest('[data-answer]').remove();
            return;
        }
        if (event.target.closest('[data-add-reply]')) {
            const answer = event.target.closest('[data-answer]');
            const replyList = answer.querySelector('[data-reply-list]');
            const thisAnswer = answerIndexFrom(answer);
            const replyIndexFrom = reply => {
                const name = reply.querySelector('textarea[name^="answers["]')?.name || '';
                return Number(name.match(/\[replies\]\[(\d+)\]/)?.[1] || 0);
            };
            const replyIndex = Math.max(-1, ...[...replyList.querySelectorAll('[data-reply]')].map(replyIndexFrom)) + 1;
            const html = replyTemplate.replaceAll('__A__', thisAnswer).replaceAll('__R__', replyIndex).replaceAll('__R_LABEL__', String(replyIndex + 1));
            replyList.insertAdjacentHTML('beforeend', html);
            return;
        }
        if (event.target.closest('[data-remove-reply]')) event.target.closest('[data-reply]').remove();
    });
})();
</script>
@endpush
