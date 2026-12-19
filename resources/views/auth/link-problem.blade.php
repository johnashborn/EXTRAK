<x-layouts.guest title="This link does not work">
    <section class="card auth-card" aria-labelledby="link-heading">
        <div class="auth-head">
            <x-brand-mark class="brand-mark auth-mark" />
            <h1 id="link-heading">This link does not work</h1>
            <p>{{ $message }}</p>
        </div>
        <a class="btn btn-primary btn-block btn-lg" href="{{ route('login') }}">Go to sign in</a>
    </section>
</x-layouts.guest>
