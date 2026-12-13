<x-layouts.app title="Dashboard" :breadcrumbs="[['label' => 'Dashboard', 'url' => null]]">
    <x-slot:lead>{{ $user->name }} · All campuses · {{ $user->role->label() }}</x-slot:lead>
    <x-slot:actions>@include('dashboard._year')</x-slot:actions>
    @include('dashboard._totals')
    @include('dashboard._campus-chart')
    <div class="grid-2">
        @include('dashboard._recent', ['campusId' => null])
        @include('dashboard._categories')
    </div>
    @include('dashboard._departments', ['picker' => true])
</x-layouts.app>
