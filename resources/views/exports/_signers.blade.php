<div class="rp-signs">
    @foreach ($signers as $signer)
        <div>
            <small>{{ $signer['label'] }}</small>
            <b>{{ $signer['name'] }}</b>
            @if ($signer['title'])
                <span>{{ $signer['title'] }}</span>
            @endif
        </div>
    @endforeach
</div>
