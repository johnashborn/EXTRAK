<x-layouts.guest title="Accept invite">
    <section class="card auth-card" aria-labelledby="invite-heading">
        <div class="auth-head">
            <x-brand-mark class="brand-mark auth-mark" />
            <h1 id="invite-heading">Welcome, {{ $invitee->name }}</h1>
            <p>Choose a password to activate your EXTRACK account.</p>
            <span class="chip chip-primary">{{ $invitee->role->label() }}{{ $invitee->campus ? ' · '.$invitee->campus->name.' Campus' : '' }}</span>
        </div>

        @if ($errors->any())
            <div class="callout callout-danger" role="alert">
                <x-icon name="alert" />
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ url()->full() }}" class="stack" data-loading-form>
            @csrf
            <div class="field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password" autofocus
                       aria-describedby="password-hint" @error('password') aria-invalid="true" @enderror>
                <p class="hint" id="password-hint">At least 8 characters.</p>
            </div>
            <div class="field">
                <label for="password_confirmation">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary btn-block btn-lg">Set password and sign in</button>
        </form>
    </section>
</x-layouts.guest>
