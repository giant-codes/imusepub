@props(['paginator', 'label' => 'Pagination'])
@if($paginator->hasPages())
<nav class="q-pagination" aria-label="{{ $label }}" data-no-instant-navigation>
    <p>Page {{ $paginator->currentPage() }}@if(method_exists($paginator, 'lastPage')) of {{ $paginator->lastPage() }}@endif</p>
    <div class="q-pagination-links">
        @if($paginator->onFirstPage())<span aria-disabled="true"><i class="bi bi-chevron-left" aria-hidden="true"></i><span>Previous</span></span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page"><i class="bi bi-chevron-left" aria-hidden="true"></i><span>Previous</span></a>@endif
        @if(method_exists($paginator, 'lastPage'))
            @php($first = max(1, $paginator->currentPage() - 2))
            @php($last = min($paginator->lastPage(), $paginator->currentPage() + 2))
            @if($first > 1)
                <a href="{{ $paginator->url(1) }}" aria-label="Go to page 1">1</a>
                @if($first > 2)<span aria-hidden="true">…</span>@endif
            @endif
            @for($page = $first; $page <= $last; $page++)
                @if($page === $paginator->currentPage())<span aria-current="page" aria-label="Current page, {{ $page }}">{{ $page }}</span>@else<a href="{{ $paginator->url($page) }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>@endif
            @endfor
            @if($last < $paginator->lastPage())
                @if($last < $paginator->lastPage() - 1)<span aria-hidden="true">…</span>@endif
                <a href="{{ $paginator->url($paginator->lastPage()) }}" aria-label="Go to page {{ $paginator->lastPage() }}">{{ $paginator->lastPage() }}</a>
            @endif
        @endif
        @if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page"><span>Next</span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>@else<span aria-disabled="true"><span>Next</span><i class="bi bi-chevron-right" aria-hidden="true"></i></span>@endif
    </div>
</nav>
@endif
