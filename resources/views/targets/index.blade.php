<x-layouts.app title="Targets" :breadcrumbs="[
    ['label' => 'Targets', 'url' => null],
]">
    <x-slot:lead>Set the school years and how many extension services each one should complete.</x-slot:lead>

    @php $changing = old('changing'); @endphp
    @if ($errors->any())
        <div class="callout callout-warning" role="alert">
            <x-icon name="alert" />
            <div>{{ implode(' ', $errors->all()) }}</div>
        </div>
    @endif

    @if ($selected)
        <section class="panel panel-flush">
            <form method="GET" action="{{ route('targets.index') }}" class="filters">
                <div class="field">
                    <label for="school_year">School year</label>
                    <select id="school_year" name="school_year" onchange="this.form.submit()">
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected($selected->is($year))>{{ $year->name() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filters-actions">
                    <noscript><button type="submit" class="btn btn-primary">Show</button></noscript>
                </div>
            </form>
        </section>
    @endif

    <section class="panel panel-flush" aria-labelledby="years-heading">
        <div class="panel-head dash-head">
            <h2 id="years-heading">School years</h2>
        </div>
        <form method="POST" action="{{ route('school_years.store') }}" class="filters">
            @csrf
            <div class="field">
                <label for="new-starts-on">Start date of a new school year</label>
                <input id="new-starts-on" name="starts_on" type="date" min="2000-01-01" max="2100-12-31" value="{{ $changing ? '' : old('starts_on') }}" required>
            </div>
            <div class="filters-actions">
                <button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add</button>
            </div>
        </form>

        @if ($years->isEmpty())
            <div class="empty-state">
                <x-icon name="target" class="empty-icon" />
                <h2>No school year set yet</h2>
                <p>Add the first one above.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table table-stack">
                    <thead>
                    <tr>
                        <th scope="col">School year</th>
                        <th scope="col">Start</th>
                        <th scope="col">Ends</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($years as $year)
                        <tr>
                            <td class="cell-nowrap">
                                <b>{{ $year->name() }}</b>
                                @if ($current?->is($year))
                                    <span class="chip chip-primary">current</span>
                                @endif
                            </td>
                            <td class="cell-nowrap" data-label="Start">{{ $year->starts_on->format('j M Y') }}</td>
                            <td class="cell-nowrap" data-label="Ends">{{ $year->endsOn()->format('j M Y') }}</td>
                            <td class="cell-actions">
                                <form method="POST" action="{{ route('school_years.update', $year) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="changing" value="{{ $year->id }}">
                                    <label for="starts-on-{{ $year->id }}" class="sr-only">New start date of {{ $year->name() }}</label>
                                    <input id="starts-on-{{ $year->id }}" name="starts_on" type="date" min="2000-01-01" max="2100-12-31" value="{{ $changing == $year->id ? old('starts_on') : $year->starts_on->toDateString() }}" required>
                                    <button type="submit" class="btn btn-secondary btn-sm">Change start</button>
                                </form>
                                @if ($year->hasTargets())
                                    <span class="panel-meta">Has targets</span>
                                @else
                                    <form method="POST" action="{{ route('school_years.destroy', $year) }}"
                                          onsubmit="return confirm('Remove {{ $year->name() }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-ghost-danger btn-sm">Remove</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($selected)
        @php
            // What the boxes show: the saved numbers, or what was typed when the save was refused.
            $shown = fn ($value) => is_scalar($value) ? (string) $value : '';
            $total = $shown(old('university', $universityTarget));
            $boxes = $campuses->map(fn ($campus) => $shown(old("shares.{$campus->id}", $shares->get($campus->id))));
            // What is saved, which "Discard changes" goes back to.
            $savedTotal = $shown($universityTarget);
            $savedBoxes = $campuses->map(fn ($campus) => $shown($shares->get($campus->id)));
            $sum = $boxes->sum(fn ($box) => is_numeric($box) ? $box + 0 : 0);
            $gap = (is_numeric($total) ? $total + 0 : 0) - $sum;
            $mismatch = is_numeric($total) && $total > 0 && $gap != 0;
            // A refused save leaves typed numbers in the boxes, which are not the saved ones.
            $refused = $errors->hasAny(['university', 'shares', 'shares.*']);
        @endphp
        <section id="targets-form" class="panel panel-flush target-panel" aria-labelledby="targets-heading" tabindex="-1"
                 x-data="targetSplit({ total: @js($total), shares: @js($boxes), saved: { total: @js($savedTotal), shares: @js($savedBoxes) } })">
            <div class="panel-head dash-head">
                <h2 id="targets-heading">{{ $selected->name() }} target</h2>
            </div>
            <form method="POST" action="{{ route('targets.update', $selected) }}" class="target-form">
                @csrf
                @method('PUT')
                <div class="target-body">
                    <div class="target-summary">
                        <div class="field">
                            <label for="university-target">University target (services)</label>
                            <input id="university-target" name="university" type="number" inputmode="numeric" min="1" max="9999" step="1" value="{{ $total }}" x-model="total" required @error('university') aria-invalid="true" @enderror>
                        </div>
                        <dl class="target-figures">
                            <div>
                                <dt>Unassigned</dt>
                                <dd data-figure="unassigned" x-text="Math.max(unassigned, 0)">{{ max($gap, 0) }}</dd>
                            </div>
                            <div>
                                <dt>Completed so far</dt>
                                <dd data-figure="done">{{ $university->done }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div role="status">
                        <div class="callout callout-warning" data-mismatch{{ $mismatch ? '' : ' hidden' }} x-bind:hidden="! mismatch">
                            <x-icon name="alert" />
                            <p x-text="'The campus shares add up to ' + sum + ', ' + Math.abs(unassigned) + (unassigned < 0 ? ' more' : ' less') + ' than the university target.'">The campus shares add up to {{ $sum }}, {{ abs($gap) }} {{ $gap < 0 ? 'more' : 'less' }} than the university target.</p>
                        </div>
                    </div>

                    <div class="panel-head">
                        <h3 id="shares-heading">Campus shares</h3>
                        <button type="button" class="btn btn-secondary btn-sm" x-on:click="split()" x-cloak>Split evenly</button>
                    </div>
                    <ul class="share-list" aria-labelledby="shares-heading">
                        @foreach ($campuses as $campus)
                            @php $done = $progress[$campus->id]; @endphp
                            <li class="share-row">
                                <label for="share-{{ $campus->id }}">{{ $campus->name }}</label>
                                <div class="share-progress">
                                    @if ($done->target === null)
                                        <span>{{ $done->done }} completed</span>
                                    @else
                                        <span>{{ $done->done }} of {{ $done->target }}</span>
                                        <progress max="100" value="{{ $done->percent() }}" aria-hidden="true"></progress>
                                    @endif
                                </div>
                                <input id="share-{{ $campus->id }}" name="shares[{{ $campus->id }}]" type="number" inputmode="numeric" min="0" max="9999" step="1" value="{{ $boxes[$loop->index] }}" x-model="shares[{{ $loop->index }}]" @error('shares.'.$campus->id) aria-invalid="true" @enderror>
                            </li>
                        @endforeach
                    </ul>

                    @if ($savedNote)
                        <p class="panel-meta">{{ $savedNote }}</p>
                    @endif
                </div>

                <p class="sr-only" role="status" x-text="dirty ? 'Unsaved changes' : ''"></p>
                {{-- Hidden by CSS while nothing differs, only where scripts run: without them Save is always there. --}}
                <div class="save-bar" data-dirty="{{ $refused ? 'true' : 'false' }}" x-bind:data-dirty="String(dirty)">
                    <div class="save-bar-inner">
                        <p class="unsaved-note" x-show="dirty" x-cloak>Unsaved changes</p>
                        <button type="button" class="btn btn-secondary" x-on:click="discard()" x-show="dirty" x-cloak>Discard changes</button>
                        <button type="submit" class="btn btn-primary">Save targets</button>
                    </div>
                </div>
            </form>
        </section>
    @endif
</x-layouts.app>
