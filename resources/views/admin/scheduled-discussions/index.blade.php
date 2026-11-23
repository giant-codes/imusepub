@extends('admin.layout')
@section('title', 'Scheduled discussions')
@section('content')
<header class="q-admin-heading">
    <p>CONTENT</p>
    <h1>Scheduled discussions</h1>
    <span>Prepare a complete public thread and publish its question, answers, replies, and starting like counts together.</span>
    <p><a class="q-admin-button" href="{{ app_url('admin/scheduled-discussions/create') }}">Schedule a discussion</a></p>
</header>
<section class="q-admin-panel">
    <div class="q-admin-table-wrap">
        <table>
            <thead><tr><th>Discussion</th><th>Publish time</th><th>Thread</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse($items as $item)
                <tr>
                    <td><strong>{{ $item->thread_title }}</strong>@if($item->last_error)<small class="scheduled-error"><br>{{ $item->last_error }}</small>@endif</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($item->scheduled_at)->format('D, d M Y · H:i') }}<small><br>Africa/Kampala</small></td>
                    <td>{{ $item->answer_count }} {{ \Illuminate\Support\Str::plural('answer', $item->answer_count) }}<br>{{ $item->reply_count }} {{ \Illuminate\Support\Str::plural('reply', $item->reply_count) }}</td>
                    <td>{{ ucfirst($item->status) }}@if($item->published_at)<small><br>{{ \Illuminate\Support\Carbon::parse($item->published_at)->format('d M Y · H:i') }}</small>@endif</td>
                    <td>
                        @if($item->status !== 'published')
                            <a href="{{ app_url('admin/scheduled-discussions/'.$item->id.'/edit') }}">{{ $item->status === 'failed' ? 'Review / retry' : 'Edit' }}</a>
                            <form method="post" action="{{ app_url('admin/scheduled-discussions/'.$item->id) }}" onsubmit="return confirm('Cancel this scheduled discussion?')" style="display:inline;margin-left:10px">@csrf @method('DELETE')<button class="q-admin-link-button" type="submit">Cancel</button></form>
                        @elseif($item->published_question_id)
                            <a href="{{ app_url('admin/content/question/'.$item->published_question_id) }}">View published thread</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">No scheduled discussions yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->links() }}
</section>
@endsection
