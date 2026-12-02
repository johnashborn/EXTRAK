{{-- Stub record page inside the shell; Task 8 builds the full one. --}}
@php($published = $service->state === \App\Enums\ServiceState::Published)
<x-layouts.app :title="$service->title ?: 'Untitled draft'" :breadcrumbs="[
    ['label' => 'Dashboard', 'url' => route('dashboard')],
    ['label' => $service->code ?? 'Draft', 'url' => null],
]">
    <x-slot:lead>
        <span class="chip {{ $published ? 'chip-success' : 'chip-neutral' }}">{{ $published ? 'Published' : 'Draft' }}</span>
        {{ $service->code ?? 'No reference code yet' }}
    </x-slot:lead>

    <x-slot:actions>
        @can('update', $service)
            <a class="btn btn-secondary" href="{{ route('services.edit', $service) }}"><x-icon name="pencil" /> Edit</a>
        @endcan
        @can('publish', $service)
            <form method="POST" action="{{ route('services.publish', $service) }}" data-loading-form>
                @csrf
                <button type="submit" class="btn btn-primary">Publish record</button>
            </form>
        @endcan
    </x-slot:actions>

    <section class="panel">
        <div class="panel-head">
            <h2>Documents</h2>
            <span class="panel-meta">{{ $service->documents->count() }} {{ Str::plural('file', $service->documents->count()) }}</span>
        </div>
        @if ($service->documents->isEmpty())
            <p class="empty">No documents.</p>
        @else
            <ul class="doc-list">
                @foreach ($service->documents as $document)
                    <li>
                        <span class="doc-icon" aria-hidden="true">{{ strtoupper(pathinfo($document->original_name, PATHINFO_EXTENSION)) ?: 'FILE' }}</span>
                        <span class="doc-meta">
                            <a href="{{ route('documents.show', $document) }}" class="doc-name">{{ $document->original_name }}</a>
                            <small>{{ $document->kind->label() }}</small>
                        </span>
                        <span class="doc-actions">
                            <a class="btn btn-ghost btn-sm" href="{{ route('documents.show', $document) }}"><x-icon name="eye" /> View</a>
                            <a class="btn btn-ghost btn-sm" href="{{ route('documents.download', $document) }}"><x-icon name="download" /> Download</a>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
