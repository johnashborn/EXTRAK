@php($editing = $service->exists)
@php($published = $service->state === \App\Enums\ServiceState::Published)
@php($maxMb = config('extrack.files.max_mb'))
@php($title = $editing ? 'Edit record' : 'Add a completed service')

<x-layouts.app :title="$title" :breadcrumbs="array_values(array_filter([
    $editing
        ? ($service->state === \App\Enums\ServiceState::Published
            ? ['label' => 'Repository', 'url' => route('services.index')]
            : ['label' => 'Dashboard', 'url' => route('dashboard')])
        : null,
    $editing ? ['label' => $service->title ?: ($service->code ?? 'Draft'), 'url' => route('services.show', $service)] : null,
    ['label' => $editing ? 'Edit' : 'Add a completed service', 'url' => null],
]))">
    <x-slot:lead>
        @if ($editing)
            {{ $service->code ?? 'Draft' }} · {{ $published ? 'Published' : 'Draft' }}
        @else
            Upload the accomplishment report, check the details, then attach any supporting files.
        @endif
    </x-slot:lead>

    {{-- Filled in by upload.js from a JSON error; the plain post shows the list below instead. --}}
    <div class="callout callout-danger" data-upload-errors role="alert" @if (! $errors->any()) hidden @endif>
        @if ($errors->any())
            <p>Please fix the following:</p>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    <form method="POST"
          action="{{ $editing ? route('services.update', $service) : route('services.store') }}"
          enctype="multipart/form-data"
          class="record-form"
          data-upload-form
          data-max-mb="{{ $maxMb }}"
          data-keep-alive="{{ route('keep_alive') }}"
          data-max-total="{{ (int) ini_parse_quantity((string) ini_get('post_max_size')) }}"
          data-max-files="{{ (int) ini_get('max_file_uploads') }}">
        @csrf
        @if ($editing)
            @method('PUT')
            {{-- What the form was opened with, so a save never undoes someone else's change. --}}
            <input type="hidden" name="version" value="{{ old('version', $service->version()) }}">
        @endif

        @include('services._step-report')
        @include('services._step-details')
        @include('services._step-files')

        <div class="form-bar">
            <div class="upload-progress" data-upload-progress hidden>
                <label for="upload-progress">Uploading</label>
                <progress id="upload-progress" max="100" value="0"></progress>
                <span data-upload-percent>0%</span>
            </div>
            <div class="form-bar-actions">
                <a class="btn btn-ghost" href="{{ $editing ? route('services.show', $service) : route('dashboard') }}">Cancel</a>
                @if ($published)
                    <button type="submit" class="btn btn-primary" name="intent" value="publish">Save changes</button>
                @else
                    <button type="submit" class="btn btn-secondary" name="intent" value="draft">Save draft</button>
                    @can('publish', $service)
                        <button type="submit" class="btn btn-primary" name="intent" value="publish">Publish record</button>
                    @endcan
                @endif
            </div>
        </div>
    </form>

    @if ($editing && ! $published)
        @can('discard', $service)
            <section class="panel danger-zone">
                <div>
                    <h2>Discard this draft</h2>
                    <p>The draft and its files are removed for good.</p>
                </div>
                <form method="POST" action="{{ route('services.discard', $service) }}"
                      onsubmit="return confirm('Discard this draft? The draft and its files are removed for good.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger"><x-icon name="trash" /> Discard draft</button>
                </form>
            </section>
        @endcan
    @endif

    @push('scripts')
        @vite('resources/js/upload.js')
    @endpush
</x-layouts.app>
