<x-layouts.app :title="$title" :breadcrumbs="[
    ['label' => 'Reference data', 'url' => route('settings.index')],
    ['label' => $title, 'url' => null],
]">
    <x-slot:lead>
        @if ($type === 'campuses')
            Campuses can be renamed. They cannot be added or hidden.
        @else
            Add, rename or hide {{ strtolower($title) }}. Hidden ones stay on the records that use them.
        @endif
    </x-slot:lead>

    @php($renaming = old('renaming'))
    @if ($errors->any())
        <div class="callout callout-warning" role="alert">
            <x-icon name="alert" />
            <div>{{ implode(' ', $errors->all()) }}</div>
        </div>
    @endif

    @if ($type === 'barangays' || $type === 'departments')
        <section class="panel panel-flush">
            <form method="GET" action="{{ route('settings.list', $type) }}" class="filters">
                <div class="field">
                    @if ($type === 'barangays')
                        <label for="municipality_id">Municipality</label>
                        <select id="municipality_id" name="municipality_id" onchange="this.form.submit()">
                            <option value="">Choose a municipality</option>
                            @foreach ($municipalities as $municipality)
                                <option value="{{ $municipality->id }}" @selected($parent === $municipality->id)>{{ $municipality->name }}</option>
                            @endforeach
                        </select>
                    @else
                        <label for="campus_id">Campus</label>
                        <select id="campus_id" name="campus_id" onchange="this.form.submit()">
                            <option value="">All campuses</option>
                            @foreach ($campuses as $campus)
                                <option value="{{ $campus->id }}" @selected($parent === $campus->id)>{{ $campus->name }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                <div class="filters-actions">
                    <noscript><button type="submit" class="btn btn-primary">Show</button></noscript>
                </div>
            </form>
        </section>
    @endif

    @if ($editable && ! $needsParent)
        <section class="panel" aria-labelledby="add-heading">
            <div class="panel-head">
                <h2 id="add-heading">Add a {{ $singular }}</h2>
            </div>
            <form method="POST" action="{{ route('settings.store', $type) }}" class="filters">
                @csrf
                @if ($type === 'barangays')
                    <input type="hidden" name="municipality_id" value="{{ $parent }}">
                @elseif ($type === 'departments')
                    <div class="field">
                        <label for="new-campus">Campus</label>
                        <select id="new-campus" name="campus_id" required>
                            @foreach ($campuses as $campus)
                                <option value="{{ $campus->id }}" @selected(($parent ?? old('campus_id')) == $campus->id)>{{ $campus->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="new-code">Code</label>
                        <input id="new-code" class="input-code" name="code" type="text" maxlength="20" value="{{ $renaming ? '' : old('code') }}" required>
                    </div>
                @endif
                <div class="field filter-search">
                    <label for="new-name">Name</label>
                    <input id="new-name" name="name" type="text" maxlength="255" value="{{ $renaming ? '' : old('name') }}" required>
                </div>
                <div class="filters-actions">
                    <button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add</button>
                </div>
            </form>
        </section>
    @endif

    <section class="panel panel-flush">
        @if ($needsParent)
            <div class="empty-state">
                <x-icon name="database" class="empty-icon" />
                <h2>Choose a municipality</h2>
                <p>There are over a thousand barangays, so they are listed one municipality at a time.</p>
            </div>
        @elseif ($items->isEmpty())
            <div class="empty-state">
                <x-icon name="database" class="empty-icon" />
                <h2>Nothing here yet</h2>
                <p>Add the first {{ $singular }} above.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        @if ($type === 'departments')
                            <th scope="col">Campus</th>
                            <th scope="col" class="cell-code">Code</th>
                        @endif
                        <th scope="col">Name</th>
                        @if ($editable)
                            <th scope="col">Status</th>
                        @endif
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($items as $item)
                        <tr>
                            @if ($type === 'departments')
                                <td>{{ $item->campus->name }}</td>
                                <td class="cell-code">
                                    <label for="code-{{ $item->id }}" class="sr-only">Code of {{ $item->name }}</label>
                                    <input id="code-{{ $item->id }}" class="input-code" name="code" type="text" maxlength="20" value="{{ $renaming == $item->id ? old('code') : $item->code }}" form="rename-{{ $item->id }}" required>
                                </td>
                            @endif
                            <td>
                                <label for="name-{{ $item->id }}" class="sr-only">Name of {{ $item->name }}</label>
                                <input id="name-{{ $item->id }}" name="name" type="text" maxlength="255" value="{{ $renaming == $item->id ? old('name') : $item->name }}" form="rename-{{ $item->id }}" required>
                            </td>
                            @if ($editable)
                                <td>
                                    <span class="chip {{ $item->is_hidden ? 'chip-neutral' : 'chip-success' }}">{{ $item->is_hidden ? 'Hidden' : 'Shown' }}</span>
                                </td>
                            @endif
                            <td class="cell-actions">
                                <form id="rename-{{ $item->id }}" method="POST" action="{{ route('settings.update', [$type, $item]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="renaming" value="{{ $item->id }}">
                                    <button type="submit" class="btn btn-secondary btn-sm">Rename</button>
                                </form>
                                @if ($editable)
                                    <form method="POST" action="{{ route('settings.hide', [$type, $item]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_hidden" value="{{ $item->is_hidden ? 0 : 1 }}">
                                        <button type="submit" class="btn btn-sm {{ $item->is_hidden ? 'btn-ghost' : 'btn-ghost-danger' }}">{{ $item->is_hidden ? 'Show' : 'Hide' }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($items->hasPages())
                <div class="table-pager">
                    <span>Showing {{ $items->firstItem() }} to {{ $items->lastItem() }} of {{ number_format($items->total()) }}</span>
                    {{ $items->links() }}
                </div>
            @endif
        @endif
    </section>
</x-layouts.app>
