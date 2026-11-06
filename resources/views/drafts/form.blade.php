@extends('layouts.app')
@section('title', $kind === 'question' ? 'Ask a question' : 'Write an answer')
@section('page-heading', 'Dark Quora')
@section('content')
@php($answering = $kind === 'answer')
<section class="q-composer{{ request()->routeIs('qa.ask') ? ' q-ask-composer' : '' }}">
  @unless(request()->routeIs('qa.ask', 'qa.answer'))<header class="q-composer-header"><a class="q-button q-button-secondary" href="{{ $question ? app_url('dashboard?section=question&id='.$question->id) : app_url('dashboard') }}" aria-label="Back"><i class="bi bi-arrow-left" aria-hidden="true"></i></a><a class="q-brand-link" href="{{ app_url('') }}" aria-label="Dark Quora home">@include('layouts._brand')</a><button class="q-button q-button-secondary" form="qa-composer" name="intent" value="save" type="submit" formnovalidate><i class="bi bi-file-earmark" aria-hidden="true"></i> Save draft</button></header>@endunless
  <h1>{{ $answering ? 'Write an answer' : 'Ask a question' }}</h1><p class="q-muted">{{ $answering ? 'Provide clear context, reliable sources, and relevant dates. Avoid personal or financial information.' : 'Describe the security, privacy, or research question and include sources where available.' }}</p>
    @if($question)<section class="q-question-context q-glass" aria-label="Question context"><h2 class="q-question-title">{{ $question->title }}</h2><x-content-media :media-json="$question->media_json" /></section>@endif
  <form id="qa-composer" class="q-composer-form" action="{{ app_url('drafts/submit') }}" method="post" enctype="multipart/form-data" data-qa-composer>
    @csrf
    <input type="hidden" name="operation_key" value="{{ old('operation_key', (string)\Illuminate\Support\Str::uuid()) }}"><input type="hidden" name="version" value="{{ old('version', $draft?->version ?? 0) }}"><input type="hidden" name="kind" value="{{ $kind }}">
    @if($draft)<input type="hidden" name="draft_id" value="{{ $draft->id }}">@endif
    @if($question)<input type="hidden" name="question_id" value="{{ $question->id }}">@endif
    <label for="qa-text" id="qa-text-label" class="auth-label">{{ $answering ? 'Your answer' : 'Your question' }} <span aria-hidden="true">*</span></label>
    @if($answering)
      @php($answerInput = is_string(old('content', $payload['content'])) ? old('content', $payload['content']) : '')
      <div class="q-editor q-glass"><textarea id="qa-text" name="content" rows="7" maxlength="15000" required data-answer-editor>{{ $answerInput }}</textarea><template data-answer-initial>{!! app(\App\Services\MediaService::class)->sanitizeHtml($answerInput) !!}</template><div class="q-format-toolbar" role="toolbar" aria-label="Answer formatting" hidden><button type="button" data-format="strong" aria-label="Bold text" title="Bold (Ctrl+B)"><strong>B</strong></button><button type="button" data-format="em" aria-label="Italic text" title="Italic (Ctrl+I)"><em>I</em></button><button type="button" data-format="list" aria-label="Bulleted list" title="Bulleted list"><i class="bi bi-list-ul" aria-hidden="true"></i></button><button type="button" data-format="link" aria-label="Insert link" title="Insert link"><i class="bi bi-link-45deg" aria-hidden="true"></i></button></div></div>
      <p class="q-muted" id="qa-answer-help">Share a clear explanation. Add images below when they help tell the story.</p>
    @else
      <textarea id="qa-text" name="title" rows="2" maxlength="180" required data-question-counter>{{ old('title', $payload['title']) }}</textarea><p class="q-muted"><span data-character-count>0</span>/180 characters</p>
    @endif
    <section class="q-upload-panel q-glass"><h2>{{ $answering ? 'Images' : 'Featured image' }} <small>Optional</small></h2>
      @unless($answering)<label for="qa-featured">Choose or replace the featured image</label><input id="qa-featured" name="featured_image" type="file" accept="image/jpeg,image/png,image/gif,image/webp" data-featured-picker><img data-featured-preview alt="Selected featured image preview" hidden>@endunless
      @if(count($items))<fieldset><legend>Saved attachments</legend>@foreach($items as $index=>$item)<div class="q-saved-attachment"><label><input type="checkbox" name="attachment_ids[]" value="{{ $item['id'] }}" @checked(in_array($item['id'], old('attachment_ids', $payload['attachment_ids'])))> Keep {{ $item['name'] }}</label>@if($item['type']==='image')<img src="{{ $item['url'] }}" alt="{{ $item['name'] }}" loading="lazy">@else<video controls preload="metadata"><source src="{{ $item['url'] }}"></video>@endif</div>@endforeach</fieldset>@endif
      <input type="hidden" name="attachments_present" value="1">
      @unless($answering)<label for="qa-featured-index">Featured image from the saved gallery</label><select name="featured_id" id="qa-featured-index"><option value="">No featured image</option>@foreach($items as $index=>$item)@if($item['type']==='image')<option value="{{ $item['id'] }}" @selected(old('featured_id', $payload['attachment_ids'][$payload['featured_index']??-1]??null)===$item['id'])>{{ $item['name'] }}</option>@endif
@endforeach</select>@endunless
      @if($answering)<details><summary>Add optional images</summary><label for="qa-media">Upload images</label><input id="qa-media" name="media[]" type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp"></details>@endif
    </section>
    @unless($answering)<fieldset class="q-topic-choices q-topic-picker" data-topic-picker><legend>Topics <small>Choose up to three; General is used when none is selected.</small></legend><input type="hidden" name="topics_present" value="1"><p class="q-topic-picker-selected" data-topic-selected aria-live="polite">No topics selected</p><details class="q-topic-picker-disclosure"><summary><span>Choose topics</span><span data-topic-count>0 of 3 selected</span></summary><label class="q-topic-search-label" for="qa-topic-search">Search topics</label><input id="qa-topic-search" class="q-topic-search" type="search" autocomplete="off" placeholder="Type a topic name..." data-topic-search><div class="q-topic-picker-options" data-topic-options>@foreach($topics as $topic)<label class="q-topic-chip"><input type="checkbox" name="topic_ids[]" value="{{ $topic->id }}" @checked(in_array($topic->id, old('topic_ids', $payload['topic_ids'])))>{{ $topic->name }}</label>@endforeach</div><p class="q-topic-no-results" data-topic-no-results hidden>No matching topics.</p></details></fieldset>@endunless
    <section class="q-identity-row q-glass"><strong><x-user-identity :username="auth()->user()->username" :user-id="auth()->id()" /></strong>
      <input type="hidden" name="audience" value="public"><p>Public: your displayed name and this {{ $answering ? 'answer' : 'question' }} will be visible to everyone when published.</p>
    </section>
    <p class="q-composer-help q-glass"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ $answering ? 'Be helpful, respectful, and original.' : 'Keep it clear, specific, and respectful.' }} Drafts and previews stay private until you publish.</p>
    <footer class="q-composer-actions">@if(request()->routeIs('qa.ask'))<button class="q-button q-button-secondary" name="intent" value="save" type="submit" formnovalidate><i class="bi bi-file-earmark" aria-hidden="true"></i> Save draft</button>@endif<button class="q-button q-button-secondary" name="intent" value="preview" type="submit" formnovalidate><i class="bi bi-eye" aria-hidden="true"></i> Preview</button><button class="q-button q-button-primary" name="intent" value="publish" type="submit" data-publish-label>{{ $answering ? 'Answer' : 'Ask' }}</button></footer>
    <p role="status" aria-live="polite" data-composer-status></p>
  </form>
</section>
@endsection
@push('scripts')<script src="{{ app_url('assets/js/qa-composer.js?v=5') }}" defer></script>@endpush
