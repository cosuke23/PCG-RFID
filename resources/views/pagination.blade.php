@if ($paginator->hasPages())
    <nav class="pager">
        @if ($paginator->onFirstPage())<span>‹ Previous</span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Previous</a>@endif
        <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} · {{ $paginator->total() }} total</span>
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next">Next ›</a>@else<span>Next ›</span>@endif
    </nav>
@endif
