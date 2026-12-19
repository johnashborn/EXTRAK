{{-- The whole row opens the record through the click handler in app.js (data-href). The title is the one real link, for keyboard and screen-reader users. --}}
<tr class="row-open" data-href="{{ route('services.show', $service) }}">
    <td>
        <a class="title-link" href="{{ route('services.show', $service) }}">{{ $service->title }}</a>
        @if ($service->code)
            <span class="cell-secondary">{{ $service->code }}</span>
        @endif
    </td>
    <td>{{ $service->campus->name }}<span class="cell-secondary">{{ $service->department?->code ?? 'Unassigned' }}</span></td>
    <td>{{ $service->municipality?->name ?? 'Not set' }}</td>
    <td>{{ $service->category?->name ?? 'Not set' }}</td>
    <td class="cell-nowrap">{{ $service->end_date?->format('M j, Y') ?? 'Not set' }}</td>
    <td class="num">{{ $service->beneficiaries !== null ? number_format($service->beneficiaries) : 'Not set' }}</td>
</tr>
