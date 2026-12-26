<x-layouts.app title="Users" :breadcrumbs="[
    ['label' => 'Users', 'url' => null],
]">
    <x-slot:lead>Invite people, set their role, campus and department, and deactivate accounts that are no longer used.</x-slot:lead>
    <x-slot:actions>
        <a class="btn btn-primary" href="{{ route('users.create') }}"><x-icon name="mail" /> Invite a user</a>
    </x-slot:actions>

    @if (session('invite_url'))
        <section class="panel invite-panel" aria-labelledby="invite-heading">
            <div class="panel-head">
                <h2 id="invite-heading">Link to set a password</h2>
            </div>
            <p>Copy this link and send it to the person. It works once and expires in {{ config('extrack.invite_days') }} days. If it is lost, press New link for that person.</p>
            <div class="copy-field">
                <label for="invite-url" class="sr-only">Invite URL</label>
                <input id="invite-url" type="text" readonly value="{{ session('invite_url') }}">
                <button type="button" id="copy-invite" class="btn btn-secondary"><x-icon name="copy" /> Copy</button>
                <span id="copy-result" class="copy-result" role="status"></span>
            </div>
        </section>
        <script>
            document.getElementById('copy-invite').addEventListener('click', function () {
                var field = document.getElementById('invite-url');
                var done = function () {
                    document.getElementById('copy-result').textContent = 'Copied';
                    if (window.extrack && window.extrack.toast) window.extrack.toast('Invite link copied.');
                };
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(field.value).then(done);
                } else {
                    field.select();
                    document.execCommand('copy');
                    done();
                }
            });
        </script>
    @endif

    <section class="panel panel-flush">
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th scope="col">Name</th>
                    <th scope="col">Role</th>
                    <th scope="col">Campus</th>
                    <th scope="col">Status</th>
                    <th scope="col">Last sign-in</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($users as $row)
                    <tr>
                        <td>
                            <span class="cell-primary">{{ $row->name }}</span>
                            <span class="cell-secondary">{{ $row->email }}</span>
                        </td>
                        <td>{{ $row->role->label() }}</td>
                        <td>{{ $row->campus?->name ?? 'All campuses' }}@if ($row->department) · {{ $row->department->code }}@endif</td>
                        <td>
                            @if (! $row->is_active)
                                <span class="chip chip-neutral">Deactivated</span>
                            @elseif ($row->password === null)
                                <span class="chip chip-warning">{{ $row->isNewInvite() ? 'Invited' : 'Needs a new password' }}</span>
                            @else
                                <span class="chip chip-success">Active</span>
                            @endif
                        </td>
                        <td class="cell-nowrap">{{ $row->last_login_at?->format('M j, Y g:i A') ?? 'Never' }}</td>
                        <td class="cell-actions">
                            @can('update', $row)
                                <a class="btn btn-ghost btn-sm" href="{{ route('users.edit', $row) }}">Edit</a>
                            @endcan
                            @can('makeLink', $row)
                                <form method="POST" action="{{ route('users.link', $row) }}"
                                      onsubmit="return confirm('Make a new sign-in link? The current password and any earlier link stop working.')">
                                    @csrf
                                    <button type="submit" class="btn btn-ghost btn-sm" aria-label="New link for {{ $row->name }}">New link</button>
                                </form>
                            @endcan
                            @if ($row->role === \App\Enums\Role::President)
                                <span class="cell-secondary">Changed by IT with the handover command</span>
                            @endif
                            @can('setActive', $row)
                                <form method="POST" action="{{ route('users.active', $row) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="is_active" value="{{ $row->is_active ? 0 : 1 }}">
                                    <button type="submit" class="btn btn-sm {{ $row->is_active ? 'btn-ghost-danger' : 'btn-ghost' }}">{{ $row->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <x-table-pager :items="$users" />
    </section>
</x-layouts.app>
