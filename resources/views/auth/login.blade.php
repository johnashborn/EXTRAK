<x-layouts.guest title="Sign in">
    <section class="card auth-card" aria-labelledby="sign-in-heading">
        <div class="auth-head">
            <x-brand-mark class="brand-mark auth-mark" />
            <h1 id="sign-in-heading">Sign in to EXTRACK</h1>
            <p>The repository of completed extension services of every BISU campus.</p>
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

        <form method="POST" action="{{ url('/login') }}" class="stack" data-loading-form>
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" autofocus
                       @error('email') aria-invalid="true" @enderror>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primary btn-block btn-lg">Sign in</button>
        </form>

        <p class="auth-note"><x-icon name="lock" /> Accounts are by invitation from the University President.</p>

        @if ($demoUsers->isNotEmpty())
            <div class="auth-demo">
                <h2>Demo accounts</h2>
                <p class="hint">For the prototype only: one click signs in without a password.</p>
                <div class="demo-list">
                    @foreach ($demoUsers as $demoUser)
                        <form method="POST" action="{{ route('login.demo', $demoUser) }}" data-loading-form>
                            @csrf
                            <button type="submit" class="demo-button">
                                <span class="demo-name">Sign in as {{ $demoUser->name }}</span>
                                <span class="demo-role">{{ $demoUser->role->label() }}{{ $demoUser->campus ? ' · '.$demoUser->campus->name.' Campus' : '' }}</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
        @endif
    </section>
</x-layouts.guest>
