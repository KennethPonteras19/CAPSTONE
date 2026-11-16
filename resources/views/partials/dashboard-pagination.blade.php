@if($paginator->total() > 0)
    <nav class="dashboard-pagination" aria-label="{{ $label }}">
        <p>Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }}</p>
        @if($paginator->hasPages())
            <div class="dashboard-page-links">
                @if($paginator->onFirstPage())
                    <span class="dashboard-page" aria-disabled="true">Previous</span>
                @else
                    <a class="dashboard-page" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>
                @endif
                <span class="dashboard-page-number">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
                @if($paginator->hasMorePages())
                    <a class="dashboard-page" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>
                @else
                    <span class="dashboard-page" aria-disabled="true">Next</span>
                @endif
            </div>
        @endif
    </nav>
@endif
