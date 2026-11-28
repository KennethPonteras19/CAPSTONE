<nav class="workspace-pagination no-print" aria-label="{{ $paginationLabel ?? 'Pagination' }}">
    <p class="pagination-summary">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} &middot; {{ $paginator->total() }} records</p>
    @if($paginator->hasPages())
        @php($previousPage = null)
        @php($pageWindow = min($paginator->currentPage(), $paginator->lastPage()))
        <div class="pagination-pages">
            @if($paginator->previousPageUrl())<a class="button secondary" href="{{ $paginator->previousPageUrl() }}" aria-label="Previous page">Previous</a>@endif
            @foreach(array_unique(array_merge([1], range(max(1, $pageWindow - 2), min($paginator->lastPage(), $pageWindow + 2)), [$paginator->lastPage()])) as $page)
                @if($previousPage !== null && $page > $previousPage + 1)<span aria-hidden="true">&hellip;</span>@endif
                @if($page === $paginator->currentPage())<span class="pagination-current" aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>
                @else<a class="button secondary" href="{{ $paginator->url($page) }}" aria-label="Page {{ $page }}">{{ $page }}</a>@endif
                @php($previousPage = $page)
            @endforeach
            @if($paginator->nextPageUrl())<a class="button secondary" href="{{ $paginator->nextPageUrl() }}" aria-label="Next page">Next</a>@endif
        </div>
    @endif
</nav>
