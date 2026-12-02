{{-- University footer in three columns: the BISU seal, the copyright, then social links and the developers. --}}
@php($footer = (array) config('extrack.footer', []))
<footer class="shell-footer">
    <div class="footer-inner">
        <div class="footer-start">
            <img src="{{ asset('images/logo.png') }}" alt="Bohol Island State University seal" width="44" height="44" loading="lazy">
            <span class="footer-org">
                <span class="footer-org-name">Bohol Island State University</span>
                <span class="footer-org-unit">Research, Innovation and Extension Office</span>
            </span>
        </div>

        <div class="footer-center">
            <p>© {{ date('Y') }} Bohol Island State University</p>
            <p><a href="{{ route('terms') }}">Terms and Conditions</a></p>
        </div>

        <div class="footer-end">
            @if (! empty($footer['social']))
                <ul class="footer-social" aria-label="BISU on social media">
                    @foreach ($footer['social'] as $social)
                        <li><a href="{{ $social['url'] }}" rel="noopener" target="_blank">{{ $social['name'] }}</a></li>
                    @endforeach
                </ul>
            @endif
            <p class="footer-dev">Developed by {{ $footer['developers'] ?? 'the EXTRACK team' }}</p>
        </div>
    </div>
</footer>
