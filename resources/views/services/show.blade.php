@php($published = $service->state === \App\Enums\ServiceState::Published)
@php($deleted = $service->trashed())
@php($photos = $service->documents->where('kind', \App\Enums\DocumentKind::Photo)->values())
@php($files = $service->documents->where('kind', '!=', \App\Enums\DocumentKind::Photo)->groupBy(fn ($d) => $d->kind->value))
@php($fieldLabels = ['title' => 'Title', 'description' => 'Description', 'category_id' => 'Category', 'department_id' => 'Department', 'municipality_id' => 'Municipality', 'start_date' => 'Start date', 'end_date' => 'End date', 'beneficiaries' => 'People reached', 'partners' => 'Partners', 'amount_spent' => 'Amount spent', 'narrative' => 'Narrative', 'barangays' => 'Barangays', 'sectors' => 'Beneficiary sectors', 'documents' => 'Documents'])
<x-layouts.app :title="$service->title ?: 'Untitled draft'" :breadcrumbs="[
    $deleted ? ['label' => 'Deleted records', 'url' => route('deleted_services.index')] : ($published
        ? ['label' => 'Repository', 'url' => route('services.index')]
        : ['label' => 'Dashboard', 'url' => route('dashboard')]),
    ['label' => $service->code ?? 'Draft', 'url' => null],
]">
    <x-slot:lead>
        <span class="chip {{ $deleted ? 'chip-danger' : ($published ? 'chip-success' : 'chip-neutral') }}">{{ $deleted ? 'Deleted' : ($published ? 'Published' : 'Draft') }}</span>
        {{ $service->code ?? 'No reference code yet' }} · {{ $service->campus->name }}
        @cannot('update', $service)
            <span class="view-only-note">View only · {{ $service->campus->name }} Campus record</span>
        @endcannot
    </x-slot:lead>

    <x-slot:actions>
        @can('export', $service)
            <a class="btn btn-secondary" href="{{ route('exports.service', $service) }}"><x-icon name="file" /> Export report</a>
        @endcan
        @can('update', $service)
            <a class="btn btn-secondary" href="{{ route('services.edit', $service) }}"><x-icon name="pencil" /> Edit</a>
        @endcan
        @can('publish', $service)
            <form method="POST" action="{{ route('services.publish', $service) }}" data-loading-form>
                @csrf
                <button type="submit" class="btn btn-primary">Publish record</button>
            </form>
        @endcan
        @can('discard', $service)
            <form method="POST" action="{{ route('services.discard', $service) }}"
                  onsubmit="return confirm('Discard this draft? The draft and its files are removed for good.')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-ghost-danger"><x-icon name="trash" /> Discard</button>
            </form>
        @endcan
        @can('delete', $service)
            <button type="button" class="btn btn-danger" data-dialog-open="delete-dialog"><x-icon name="trash" /> Delete</button>
        @endcan
    </x-slot:actions>

    {{-- Why a publish or delete from this page was refused, so the buttons never seem to do nothing. --}}
    @if ($errors->any() || session('publish_failed'))
        <div class="callout callout-danger" role="alert">
            <x-icon name="alert" />
            <div>
                @if (session('publish_failed'))
                    <p>{{ session('publish_failed') }}</p>
                @endif
                @if ($errors->any())
                    <p>{{ $published ? 'That did not work:' : 'This record is not ready to publish:' }}</p>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
                @if (! $published)
                    @can('update', $service)
                        <p><a href="{{ route('services.edit', $service) }}">Edit the record</a></p>
                    @endcan
                @endif
            </div>
        </div>
    @endif

    @if ($deleted)
        <div class="callout callout-warning" role="status">
            <x-icon name="trash" />
            <p>Deleted by {{ $service->deleter?->name ?? 'an unknown user' }} on {{ $service->deleted_at->format('M j, Y') }}. Reason: {{ $service->delete_reason ?? 'not stated' }}</p>
        </div>
    @endif

    <div class="record-grid">
        <div class="record-stack">
            <section class="panel" aria-labelledby="details-heading">
                <div class="panel-head"><h2 id="details-heading">Details</h2></div>
                <dl class="details">
                    <div><dt>Campus</dt><dd>{{ $service->campus->name }}</dd></div>
                    <div><dt>Department</dt><dd>{{ $service->department?->label() ?? 'Unassigned' }}</dd></div>
                    <div><dt>Category</dt><dd>{{ $service->category?->name ?? 'Not set' }}</dd></div>
                    <div>
                        <dt>Dates</dt>
                        <dd>
                            @if ($service->start_date || $service->end_date)
                                {{ $service->start_date?->format('M j, Y') ?? 'Not set' }} to {{ $service->end_date?->format('M j, Y') ?? 'Not set' }}
                            @else
                                Not set
                            @endif
                        </dd>
                    </div>
                    <div><dt>People reached</dt><dd>{{ $service->beneficiaries !== null ? number_format($service->beneficiaries) : 'Not set' }}</dd></div>
                    <div>
                        <dt>Place</dt>
                        <dd>
                            {{ $service->municipality?->name ?? 'Not set' }}
                            @if ($service->barangays->isNotEmpty())
                                <span class="cell-secondary">{{ $service->barangays->pluck('name')->sort()->implode(', ') }}</span>
                            @endif
                        </dd>
                    </div>
                    <div><dt>Beneficiary sectors</dt><dd>{{ $service->sectors->isEmpty() ? 'Not set' : $service->sectors->pluck('name')->implode(', ') }}</dd></div>
                    <div><dt>Partners</dt><dd>{{ $service->partners ?: 'Not set' }}</dd></div>
                    <div><dt>Amount spent</dt><dd>{{ $service->amount_spent !== null ? 'PHP '.number_format($service->amount_spent, 2) : 'Not set' }}</dd></div>
                    @if ($service->description)
                        <div class="wide"><dt>Description</dt><dd class="prose-text">{{ $service->description }}</dd></div>
                    @endif
                    @if ($service->narrative)
                        <div class="wide"><dt>Narrative</dt><dd class="prose-text">{{ $service->narrative }}</dd></div>
                    @endif
                </dl>
            </section>

            @if ($photos->isNotEmpty())
                <section class="panel" aria-labelledby="photos-heading"
                         x-data="gallery(@js($photos->map(fn ($p) => ['src' => route('documents.show', $p), 'name' => $p->original_name])->all()))"
                         @keydown.window="keydown($event)">
                    <div class="panel-head">
                        <h2 id="photos-heading">Photos</h2>
                        <span class="panel-meta">{{ $photos->count() }}</span>
                    </div>
                    <ul class="gallery">
                        @foreach ($photos as $i => $photo)
                            <li>
                                <button type="button" class="gallery-item" aria-label="Open photo {{ $i + 1 }} of {{ $photos->count() }}: {{ $photo->original_name }}"
                                        @click="show({{ $i }}, $el)">
                                    <img src="{{ route('documents.show', $photo) }}" alt="{{ $photo->original_name }}" loading="lazy">
                                </button>
                                <small>{{ $photo->original_name }}</small>
                            </li>
                        @endforeach
                    </ul>

                    <div class="lightbox" x-show="open" x-motion.fade x-cloak role="dialog" aria-modal="true" aria-label="Photo viewer" @click.self="close()">
                        <figure x-ref="box">
                            <button type="button" class="lightbox-close" x-ref="close" @click="close()" aria-label="Close photo viewer"><x-icon name="x" /></button>
                            <button type="button" class="lightbox-nav prev" @click="step(-1)" aria-label="Previous photo" x-show="photos.length > 1"><x-icon name="chevron-right" style="transform: rotate(180deg)" /></button>
                            <img x-ref="photo" :src="current?.src" :alt="current?.name">
                            <button type="button" class="lightbox-nav next" @click="step(1)" aria-label="Next photo" x-show="photos.length > 1"><x-icon name="chevron-right" /></button>
                            <figcaption>
                                <span x-text="current?.name"></span>
                                <span x-text="current ? (shown + 1) + ' of ' + photos.length : ''"></span>
                            </figcaption>
                        </figure>
                    </div>
                </section>
            @endif

            <section class="panel" aria-labelledby="docs-heading">
                <div class="panel-head">
                    <h2 id="docs-heading">Documents</h2>
                    <span class="panel-meta">{{ $files->flatten()->count() }} {{ Str::plural('file', $files->flatten()->count()) }}</span>
                </div>
                @if ($files->isEmpty())
                    <p class="empty">No documents.</p>
                @else
                    @foreach (\App\Enums\DocumentKind::cases() as $kind)
                        @if ($files->has($kind->value))
                            <div class="doc-group">
                                <h3>{{ $kind->label() }}</h3>
                                <ul class="doc-list">
                                    @foreach ($files[$kind->value] as $document)
                                        <li>
                                            <span class="doc-icon" aria-hidden="true">{{ strtoupper(pathinfo($document->original_name, PATHINFO_EXTENSION)) ?: 'FILE' }}</span>
                                            <span class="doc-meta">
                                                @if ($document->viewUrl())
                                                    <a href="{{ $document->viewUrl() }}" class="doc-name">{{ $document->original_name }}</a>
                                                @else
                                                    <span class="doc-name">{{ $document->original_name }}</span>
                                                @endif
                                                <small>{{ $document->copy_type === \App\Enums\CopyType::Scanned ? 'Scanned copy' : 'Soft copy' }}</small>
                                            </span>
                                            <span class="doc-actions">
                                                @if ($document->viewUrl())
                                                    <a class="btn btn-ghost btn-sm" href="{{ $document->viewUrl() }}"><x-icon name="eye" /> View</a>
                                                @endif
                                                <a class="btn btn-ghost btn-sm" href="{{ route('documents.download', $document) }}"><x-icon name="download" /> Download</a>
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @endforeach
                @endif
            </section>
        </div>

        <div class="record-stack">
            <section class="panel" aria-labelledby="who-heading">
                <div class="panel-head"><h2 id="who-heading">Record</h2></div>
                <dl class="details">
                    <div class="wide"><dt>Encoded by</dt><dd>{{ $service->encoder?->name ?? 'Unknown' }} on {{ $service->created_at->format('M j, Y') }}</dd></div>
                    @if ($published)
                        <div class="wide"><dt>Published by</dt><dd>{{ $service->publisher?->name ?? 'Unknown' }} on {{ $service->published_at?->format('M j, Y') ?? 'Unknown date' }}</dd></div>
                    @endif
                </dl>
            </section>

            <section class="panel" aria-labelledby="history-heading">
                <div class="panel-head"><h2 id="history-heading">History</h2></div>
                @if ($history->isEmpty())
                    <p class="empty">No history yet.</p>
                @else
                    <ol class="timeline">
                        @foreach ($history as $entry)
                            <li>
                                <b>{{ ucfirst($entry->action) }}</b> by {{ $entry->user?->name ?? 'a removed user' }}
                                <small>{{ $entry->created_at->format('M j, Y g:i A') }}</small>
                                @if ($entry->action === 'updated' && $entry->changes)
                                    <small>Changed: {{ collect($entry->changes)->keys()->map(fn ($key) => $fieldLabels[$key] ?? str_replace('_', ' ', $key))->implode(', ') }}</small>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </div>

    @can('delete', $service)
        <dialog id="delete-dialog" class="modal" aria-labelledby="delete-title">
            <form method="POST" action="{{ route('services.delete', $service) }}" class="stack">
                @csrf
                @method('DELETE')
                <h2 id="delete-title">Delete this record</h2>
                <p>It leaves the repository, the map and every total. Only the University President can still open it, under Deleted records.</p>
                <div class="field reason-field">
                    <label for="delete-reason">Reason</label>
                    <textarea id="delete-reason" name="reason" required minlength="10" maxlength="255" autofocus></textarea>
                    <span class="hint">At least 10 characters.</span>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" data-dialog-close>Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete record</button>
                </div>
            </form>
        </dialog>
    @endcan
</x-layouts.app>
