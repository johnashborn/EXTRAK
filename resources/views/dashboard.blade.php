{{-- Placeholder dashboard inside the shell; Task 9 fills in the figures. --}}
@php($user = auth()->user())
<x-layouts.app title="Dashboard" :breadcrumbs="[['label' => 'Dashboard', 'url' => null]]">
    <x-slot:lead>{{ $user->campus ? $user->campus->name.' Campus' : 'All campuses' }} · {{ $user->role->label() }}</x-slot:lead>
    @can('create', \App\Models\Service::class)
        <x-slot:actions>
            <a href="{{ route('services.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add a completed service</a>
        </x-slot:actions>
    @endcan

    <section class="panel welcome">
        <div class="welcome-text">
            <p class="eyebrow">Welcome back</p>
            <h2>{{ $user->name }}</h2>
            <p>EXTRACK keeps every campus's completed extension services in one place: the accomplishment report, the supporting documents and the photos.</p>
        </div>
        <x-brand-mark class="brand-mark welcome-mark" />
    </section>

    <section class="panel">
        <div class="empty-state">
            <x-icon name="dashboard" class="empty-icon" />
            <h2>Figures for the year are on the way</h2>
            <p>Totals, services per campus and recently published records will show here.</p>
        </div>
    </section>
</x-layouts.app>
