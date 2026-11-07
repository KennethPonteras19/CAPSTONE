@if($paginator->hasPages())
    <nav class="table-pagination" aria-label="Pagination">
        <p>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} &middot; {{ $paginator->total() }} records</p>
        <div class="table-pagination-links">
            @if($paginator->previousPageUrl())
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page">Previous</a>
            @endif
            @php($previousPage = null)
            @foreach(array_unique(array_merge([1], range(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)), [$paginator->lastPage()])) as $page)
                @if($previousPage !== null && $page > $previousPage + 1)
                    <span aria-hidden="true">&hellip;</span>
                @endif
                @if($page === $paginator->currentPage())
                    <span aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>
                @else
                    <a href="{{ $paginator->url($page) }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                @endif
                @php($previousPage = $page)
            @endforeach
            @if($paginator->nextPageUrl())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page">Next</a>
            @endif
        </div>
    </nav>
@endif
