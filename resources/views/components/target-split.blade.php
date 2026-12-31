{{-- A target divided into shares: the summary strip, the mismatch warning, a row per share and the save bar. Used for
     the university's target among the campuses and a campus's among its departments. The sums are worked out here for
     the first render and by targetSplit (app.js) while typing.

     rows: list of ['id', 'name', 'note' => ?string, 'saved' => ?int, 'progress' => Progress]; `id` keys shares[...].
     A row with 'skip' => true is left out of the even split and keeps what its box has.
     totalName: the field name of an editable total, or null when the total is fixed (then totalNote says who set it).
     action: where the form saves, or null to show the numbers only. --}}
@props([
    'heading', 'action' => null, 'totalName' => null, 'totalId' => null, 'totalLabel', 'totalNote' => null,
    'savedTotal' => null, 'done', 'whole', 'part', 'sharesHeading', 'rows', 'empty' => null, 'savedNote' => null,
    'saveLabel' => null,
])

@php
    $editable = $action !== null;
    // What the boxes show: the saved numbers, or what was typed when the save was refused.
    $shown = fn ($value) => is_scalar($value) ? (string) $value : '';
    $rows = collect($rows)->values();
    $savedTotal = $shown($savedTotal);
    $savedBoxes = $rows->map(fn ($row) => $shown($row['saved']));
    $total = $editable && $totalName ? $shown(old($totalName, $savedTotal)) : $savedTotal;
    $boxes = $editable ? $rows->map(fn ($row) => $shown(old("shares.{$row['id']}", $row['saved']))) : $savedBoxes;
    $sum = $boxes->sum(fn ($box) => is_numeric($box) ? $box + 0 : 0);
    $gap = (is_numeric($total) ? $total + 0 : 0) - $sum;
    // No total yet means there is nothing to disagree with.
    $mismatch = is_numeric($total) && $gap != 0;
    $skip = $rows->map(fn ($row) => (bool) ($row['skip'] ?? false));
    $canSplit = is_numeric($total) && $total > 0 && $skip->contains(false);
    // A refused save leaves typed numbers in the boxes, which are not the saved ones.
    $refused = $errors->hasAny(array_filter([$totalName, 'shares', 'shares.*']));
@endphp

<section id="targets-form" class="panel panel-flush target-panel" aria-labelledby="targets-heading" tabindex="-1"
         @if ($editable) x-data="targetSplit({ total: @js($total), shares: @js($boxes), saved: { total: @js($savedTotal), shares: @js($savedBoxes) }, skip: @js($skip) })" @endif>
    <div class="panel-head dash-head">
        <h2 id="targets-heading">{{ $heading }}</h2>
    </div>
    @if ($editable)
        <form method="POST" action="{{ $action }}" class="target-form">
            @csrf
            @method('PUT')
    @endif
    <div class="target-body">
        <div class="target-summary">
            @if ($totalName)
                <div class="field">
                    <label for="{{ $totalId }}">{{ $totalLabel }}</label>
                    <input id="{{ $totalId }}" name="{{ $totalName }}" type="number" inputmode="numeric" min="1" max="9999" step="1" value="{{ $total }}" x-model="total" required @error($totalName) aria-invalid="true" @enderror>
                </div>
            @else
                <dl class="target-figures">
                    <div>
                        <dt>{{ $totalLabel }}</dt>
                        <dd data-figure="total">{{ $total }}</dd>
                        <dd class="target-note">{{ $totalNote }}</dd>
                    </div>
                </dl>
            @endif
            <dl class="target-figures">
                <div>
                    <dt>Unassigned</dt>
                    <dd data-figure="unassigned"@if ($editable) x-text="Math.max(unassigned, 0)"@endif>{{ max($gap, 0) }}</dd>
                </div>
                <div>
                    <dt>Completed so far</dt>
                    <dd data-figure="done">{{ $done }}</dd>
                </div>
            </dl>
        </div>

        <div role="status">
            <div class="callout callout-warning" data-mismatch{{ $mismatch ? '' : ' hidden' }}@if ($editable) x-bind:hidden="! mismatch"@endif>
                <x-icon name="alert" />
                <p @if ($editable) x-text="'The {{ $part }} shares add up to ' + sum + ', ' + Math.abs(unassigned) + (unassigned < 0 ? ' more' : ' less') + ' than the {{ $whole }} target.'" @endif>The {{ $part }} shares add up to {{ $sum }}, {{ abs($gap) }} {{ $gap < 0 ? 'more' : 'less' }} than the {{ $whole }} target.</p>
            </div>
        </div>

        <div class="panel-head">
            <h3 id="shares-heading">{{ $sharesHeading }}</h3>
            @if ($editable)
                <button type="button" class="btn btn-secondary btn-sm" x-on:click="split()" x-bind:disabled="! canSplit" x-cloak{{ $canSplit ? '' : ' disabled' }}>Split evenly</button>
            @endif
        </div>
        @if ($rows->isEmpty())
            <p class="panel-meta">{{ $empty }}</p>
        @else
            <ul class="share-list" aria-labelledby="shares-heading">
                @foreach ($rows as $row)
                    @php $progress = $row['progress']; @endphp
                    <li class="share-row">
                        <{{ $editable ? 'label' : 'span' }} class="share-name"@if ($editable) for="share-{{ $row['id'] }}"@endif>
                            {{ $row['name'] }}
                            @if ($row['note'] ?? null)
                                <span class="chip">{{ $row['note'] }}</span>
                            @endif
                        </{{ $editable ? 'label' : 'span' }}>
                        <div class="share-progress">
                            @if ($progress->target === null)
                                <span>{{ $progress->done }} completed</span>
                            @else
                                <span>{{ $progress->done }} of {{ $progress->target }}</span>
                                <progress max="100" value="{{ $progress->percent() }}" aria-hidden="true"></progress>
                            @endif
                        </div>
                        @if ($editable)
                            <input id="share-{{ $row['id'] }}" name="shares[{{ $row['id'] }}]" type="number" inputmode="numeric" min="0" max="9999" step="1" value="{{ $boxes[$loop->index] }}" x-model="shares[{{ $loop->index }}]" @error('shares.'.$row['id']) aria-invalid="true" @enderror>
                        @else
                            <span class="share-number">{{ $row['saved'] ?? 'No target' }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($savedNote)
            <p class="panel-meta">{{ $savedNote }}</p>
        @endif
    </div>

    @if ($editable)
            <p class="sr-only" role="status" x-text="dirty ? 'Unsaved changes' : ''"></p>
            {{-- Hidden by CSS while nothing differs, only once the script has started: without it Save is always there. --}}
            <div class="save-bar" data-dirty="{{ $refused ? 'true' : 'false' }}" x-bind:data-dirty="String(dirty)" x-init="$el.setAttribute('data-ready', '')">
                <div class="save-bar-inner">
                    <p class="unsaved-note" x-show="dirty" x-cloak>Unsaved changes</p>
                    <button type="button" class="btn btn-secondary" x-on:click="discard()" x-show="dirty" x-cloak>Discard changes</button>
                    <button type="submit" class="btn btn-primary">{{ $saveLabel }}</button>
                </div>
            </div>
        </form>
    @endif
</section>
