@php($editing = $user->exists)
@php($title = $editing ? 'Edit user' : 'Invite a user')

<x-layouts.app :title="$title" :breadcrumbs="[
    ['label' => 'Users', 'url' => route('users.index')],
    ['label' => $editing ? $user->name : 'Invite', 'url' => null],
]">
    <x-slot:lead>
        {{ $editing ? 'Change the name, role, campus or department of this account.' : 'EXTRACK makes a one-time invite link for you to send. The account starts when the invitee sets a password.' }}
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

    <form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}" class="panel form-narrow stack" data-loading-form
          x-data="userForm(@js((string) old('campus_id', $user->campus_id)), @js((string) old('role', $user->role?->value ?? \App\Enums\Role::DepartmentUploader->value)))">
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
            @if ($editing && ! $user->isNewInvite())
                <input id="email" type="email" value="{{ $user->email }}" disabled>
            @else
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required autocomplete="off">
            @endif
        </div>
        <div class="field-row">
            <div class="field">
                <label for="role">Role</label>
                <select id="role" name="role" required x-model="role">
                    @foreach ([\App\Enums\Role::DepartmentUploader, \App\Enums\Role::ExtensionDirector, \App\Enums\Role::CampusDirector] as $role)
                        <option value="{{ $role->value }}" @selected(old('role', $user->role?->value) === $role->value)>{{ $role->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="campus_id">Campus</label>
                <select id="campus_id" name="campus_id" required x-model="campus">
                    <option value="">Choose a campus</option>
                    @foreach ($campuses as $campus)
                        <option value="{{ $campus->id }}" @selected((string) old('campus_id', $user->campus_id) === (string) $campus->id)>{{ $campus->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div x-show="role === 'department_uploader'">
            <x-department-select :departments="$departments" :selected="old('department_id', $user->department_id)" all="Choose a department" />
        </div>
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('users.index') }}">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save' : 'Create invite' }}</button>
        </div>
    </form>
</x-layouts.app>
