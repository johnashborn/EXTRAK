<x-layouts.app title="Dashboard" :breadcrumbs="[['label' => 'Dashboard', 'url' => null]]">
    <x-slot:lead>{{ $user->name }} · {{ $campus->name }} Campus · {{ $user->role->label() }}</x-slot:lead>
    <x-slot:actions>
        @include('dashboard._year')
        @can('create', \App\Models\Service::class)
            <a href="{{ route('services.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add completed service</a>
        @endcan
    </x-slot:actions>
    @if ($noDepartment)
        <div class="callout callout-warning" role="status">
            <x-icon name="alert" />
            <p>Your account has no department yet. Ask the University President to set it.</p>
        </div>
    @endif
    @include('dashboard._totals', ['campusId' => $campus->id, 'lead' => 'services'])

    @if ($drafts !== null)
        <section class="panel panel-flush" aria-labelledby="drafts-title">
            <header class="panel-head dash-head">
                <h2 id="drafts-title">Your drafts</h2>
                <span class="panel-meta">{{ $campus->name }} Campus{{ $user->ownDepartment() ? ' · '.$user->ownDepartment()->code : '' }}, newest first</span>
            </header>
            @if ($drafts->isEmpty())
                <p class="empty dash-pad dash-empty">No drafts right now.</p>
            @else
                <ul class="dash-list">
                    @foreach ($drafts as $draft)
                        <li>
                            <a href="{{ route('services.show', $draft) }}" class="dash-row">
                                <span class="dash-row-main">
                                    <b>{{ $draft->title ?: 'Untitled draft' }}</b>
                                    <span class="cell-secondary">Encoded by {{ $draft->encoder?->name ?? 'unknown' }}</span>
                                </span>
                                <span class="dash-row-side">Edited {{ $draft->updated_at->diffForHumans() }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
    <div class="grid-2">
        @include('dashboard._recent', ['campusId' => $campus->id])
        @include('dashboard._categories', ['campusId' => $campus->id])
    </div>
    @include('dashboard._departments')
</x-layouts.app>
