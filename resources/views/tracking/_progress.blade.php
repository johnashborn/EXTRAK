{{-- A scope's progress: the line, a bar while there is a target, and its tags. $url, when given, opens the records counted. --}}
<div class="track-progress">
    @isset($url)
        <a class="track-line" href="{{ $url }}">{{ $progress->line() }}</a>
    @else
        <span class="track-line">{{ $progress->line() }}</span>
    @endisset
    @if ($progress->target === null)
        <span class="cell-secondary">{{ number_format($progress->done) }} completed</span>
    @else
        <progress max="100" value="{{ $progress->percent() }}" aria-hidden="true"></progress>
    @endif
    @if ($progress->behind || $progress->quiet)
        <span class="track-tags">
            @if ($progress->behind)<span class="chip chip-warning">Behind pace</span>@endif
            @if ($progress->quiet)<span class="chip chip-neutral">Quiet</span>@endif
        </span>
    @endif
</div>
