<x-layouts.app title="Deleted records" :breadcrumbs="[
    ['label' => 'Deleted records', 'url' => null],
]">
    <x-slot:lead>Records taken out of the repository, with who deleted each one and why. They no longer count in any total or report.</x-slot:lead>

    <section class="panel panel-flush">
        @if ($services->isEmpty())
            <div class="empty-state">
                <x-icon name="trash" class="empty-icon" />
                <h2>No deleted records</h2>
                <p>A record shows here after you delete it from the repository.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th scope="col">Service</th>
                        <th scope="col">Campus · Dept</th>
                        <th scope="col">Deleted by</th>
                        <th scope="col">Deleted on</th>
                        <th scope="col">Reason</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($services as $service)
                        <tr class="row-open" data-href="{{ $service->pageUrl() }}">
                            <td>
                                <a class="title-link" href="{{ $service->pageUrl() }}">{{ $service->title }}</a>
                                @if ($service->code)
                                    <span class="cell-secondary">{{ $service->code }}</span>
                                @endif
                            </td>
                            <td>{{ $service->campus->name }}<span class="cell-secondary">{{ $service->department?->code ?? 'Unassigned' }}</span></td>
                            <td>{{ $service->deleter?->name ?? 'Unknown' }}</td>
                            <td class="cell-nowrap">{{ $service->deleted_at->format('M j, Y') }}</td>
                            <td>{{ $service->delete_reason ?? 'Not stated' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($services->hasPages())
                <div class="table-pager">
                    <span>Showing {{ $services->firstItem() }} to {{ $services->lastItem() }} of {{ number_format($services->total()) }}</span>
                    {{ $services->links() }}
                </div>
            @endif
        @endif
    </section>
</x-layouts.app>
