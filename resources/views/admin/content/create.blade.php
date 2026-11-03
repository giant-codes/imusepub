@extends('admin.layout')
@section('title','Create discussion')
@section('content')
<header class="q-admin-heading"><p>CONTENT</p><h1>Create discussion</h1><span>Admin-created content is published immediately and permanently attributed to the selected member or named historical persona.</span></header>
<section class="q-admin-panel"><form method="post" action="{{ app_url('admin/content/create') }}">@csrf
<label>Content type<select name="kind" required><option value="question">Question</option><option value="answer">Answer</option><option value="comment">Reply</option></select></label>
<label>Assign to an existing member<select name="user_id"><option value="">Use display name below</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ '@'.$user->username }} (#{{ $user->id }})</option>@endforeach</select></label><label>Or attribute to a display name<input name="author_name" maxlength="255" placeholder="@username"></label>
<label>Parent question (required for answer/reply)<select name="question_id"><option value="">Choose question</option>@foreach($questions as $question)<option value="{{ $question->id }}">#{{ $question->id }} · {{ \Illuminate\Support\Str::limit($question->title,120) }}</option>@endforeach</select></label>
<label>Parent answer (required for reply)<select name="answer_id"><option value="">Choose answer</option>@foreach($answers as $answer)<option value="{{ $answer->id }}">#{{ $answer->id }} · {{ \Illuminate\Support\Str::limit(strip_tags($answer->body),90) }} — {{ \Illuminate\Support\Str::limit($answer->question_title,60) }}</option>@endforeach</select></label>
<label>Parent reply (optional nesting)<input type="number" min="1" name="parent_id"></label><label>Question title<input name="title" maxlength="180"></label><label>Body<textarea name="body" required maxlength="15000" rows="8"></textarea></label>
<fieldset><legend>Question topics</legend><div class="q-admin-topic-list">@foreach($topics as $topic)<label class="q-admin-check"><input type="checkbox" name="topic_ids[]" value="{{ $topic->id }}">{{ $topic->name }}</label>@endforeach</div></fieldset>
<button class="q-admin-button">Create and publish</button></form></section>
@endsection
