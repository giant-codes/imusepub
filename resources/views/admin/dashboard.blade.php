@extends('admin.layout')
@section('title','Dashboard')
@section('content')
<header class="q-admin-heading"><p>OVERVIEW</p><h1>Admin dashboard</h1><span>Live totals from the current Dark Quora database.</span></header>
<section class="q-admin-stats">
    @foreach(['users'=>'Registered users','users_today'=>'Users today','users_week'=>'Users this week','users_month'=>'Users this month','verified_users'=>'Verified users','unverified_users'=>'Unverified users','suspended_users'=>'Suspended / banned','questions'=>'Questions','published_questions'=>'Published questions','answers'=>'Answers','replies'=>'Replies','pending'=>'Pending review','pending_questions'=>'Questions awaiting review','pending_answers'=>'Answers awaiting review','pending_replies'=>'Replies awaiting review','rejected'=>'Rejected submissions','hidden'=>'Hidden content','topics'=>'Topics','likes'=>'Native likes','followers'=>'Follow relationships','conversations'=>'Conversations','messages'=>'Messages','reports'=>'Open reports','mail_failures'=>'Email failures'] as $key=>$label)
        <article class="q-admin-stat"><span>{{ $label }}</span><strong>{{ number_format($stats[$key]) }}</strong></article>
    @endforeach
</section>
<div class="q-admin-columns"><section class="q-admin-panel"><div class="q-admin-panel-heading"><h2>Trending questions</h2><a href="{{ app_url('admin/content?type=question') }}">Manage discussions</a></div>@if($trending->isEmpty())<p>No published questions found.</p>@else<div class="q-admin-table-wrap"><table><thead><tr><th>Question</th><th>Followers</th><th>Native likes</th></tr></thead><tbody>@foreach($trending as $question)<tr><td><a href="{{ app_url('admin/content/question/'.$question->id) }}">{{ $question->title }}</a></td><td>{{ number_format($question->follower_count) }}</td><td>{{ number_format($question->native_likes) }}</td></tr>@endforeach</tbody></table></div>@endif</section>
<section class="q-admin-panel"><h2>Recent admin activity</h2>@forelse($recent as $event)<div class="q-admin-event"><strong>{{ str_replace('.',' ', $event->action) }}</strong><span>{{ $event->email ?? 'System' }} · {{ $event->created_at }}</span>@if($event->reason)<small>{{ $event->reason }}</small>@endif</div>@empty<p>Admin actions will appear here.</p>@endforelse</section></div>
@endsection
