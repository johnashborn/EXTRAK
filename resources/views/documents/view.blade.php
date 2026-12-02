@php($published = $service->state === \App\Enums\ServiceState::Published)
@php($recordLabel = $service->code ?? 'Draft')
<x-layouts.app :title="$document->original_name" :breadcrumbs="[
    $published
        ? ['label' => 'Repository', 'url' => route('services.index')]
        : ['label' => 'Dashboard', 'url' => route('dashboard')],
    ['label' => $recordLabel, 'url' => route('services.show', $service)],
    ['label' => $document->original_name, 'url' => null],
]">
    <x-slot:lead>
        From <a href="{{ route('services.show', $service) }}">{{ $service->title ?: 'Untitled draft' }}</a> · {{ $recordLabel }}
    </x-slot:lead>

    <section class="panel viewer" aria-label="Document preview">
        <div class="viewer-stage viewer-{{ $kind }}"
             data-viewer
             data-kind="{{ $kind }}"
             data-src="{{ route('documents.content', $document) }}"
             data-record-url="{{ route('services.show', $service) }}"
             aria-live="polite">
            <p class="viewer-status">Opening file</p>
            @if ($kind === 'docx')
                {{-- No allow-scripts: nothing inside the rendered document can run script. --}}
                <iframe class="viewer-frame" title="Document preview" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" hidden></iframe>
            @endif
        </div>
    </section>

    @push('scripts')
        @vite('resources/js/viewer.js')
    @endpush
</x-layouts.app>
