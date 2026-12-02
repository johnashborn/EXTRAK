@php($editing = $user->exists)
@php($self = $editing && $user->is(auth()->user()))
@php($title = $editing ? 'Edit user' : 'Invite a user')

<x-layouts.app :title="$title" :breadcrumbs="[
    ['label' => 'Dashboard', 'url' => route('dashboard')],
    ['label' => 'Users', 'url' => route('users.index')],
    ['label' => $editing ? $user->name : 'Invite', 'url' => null],
]">
    <x-slot:lead>
        {{ $editing ? 'Change the name, role or campus of this account.' : 'EXTRACK makes a one-time invite link for you to send. The account starts when the invitee sets a password.' }}
    </x-slot:lead>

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

    <form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}" class="panel form-narrow stack" data-loading-form>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif
        <div class="field">
            <label for="name">Name</label>
            <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required autocomplete="off">
        </div>
        <div class="field">
            <label for="email">Email</label>
            @if ($editing)
                <input id="email" type="email" value="{{ $user->email }}" disabled>
            @else
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="off">
            @endif
        </div>
        <div class="field-row">
            <div class="field">
                <label for="role">Role</label>
                <select id="role" @unless($self) name="role" @endunless required @disabled($self)>
                    @foreach (\App\Enums\Role::cases() as $role)
                        <option value="{{ $role->value }}" @selected(old('role', $user->role?->value) === $role->value)>{{ $role->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="campus_id">Campus</label>
                <select id="campus_id" @unless($self) name="campus_id" @endunless @disabled($self) aria-describedby="campus-hint">
                    <option value="">None</option>
                    @foreach ($campuses as $campus)
                        <option value="{{ $campus->id }}" @selected((string) old('campus_id', $user->campus_id) === (string) $campus->id)>{{ $campus->name }}</option>
                    @endforeach
                </select>
                <p class="hint" id="campus-hint">Not used for the University President.</p>
            </div>
        </div>
        @if ($self)
            <input type="hidden" name="role" value="{{ $user->role->value }}">
            <input type="hidden" name="campus_id" value="{{ $user->campus_id }}">
            <p class="hint">You can't change your own role or campus.</p>
        @endif
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('users.index') }}">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save' : 'Create invite' }}</button>
        </div>
    </form>
</x-layouts.app>
