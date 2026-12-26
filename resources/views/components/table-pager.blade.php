{{-- The "Showing 1 to 10 of 42" line and page links under a paged table. Shows nothing when everything fits on one page. --}}
@props(['items'])

@if ($items->hasPages())
    <div class="table-pager">
        <span>Showing {{ $items->firstItem() }} to {{ $items->lastItem() }} of {{ number_format($items->total()) }}</span>
        {{ $items->links() }}
    </div>
@endif
