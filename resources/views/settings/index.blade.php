<x-layouts.app title="Reference data" :breadcrumbs="[
    ['label' => 'Reference data', 'url' => null],
]">
    <x-slot:lead>The lists records are described with. Hiding an item keeps it on old records and leaves it out of new ones.</x-slot:lead>

    <section class="panel panel-flush">
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th scope="col">List</th>
                    <th scope="col" class="num">Items</th>
                    <th scope="col"><span class="sr-only">Open</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($lists as $type => $list)
                    <tr>
                        <td><span class="cell-primary">{{ $list['title'] }}</span></td>
                        <td class="num">{{ number_format($list['count']) }}</td>
                        <td class="cell-actions"><a class="btn btn-ghost btn-sm" href="{{ route('settings.list', $type) }}">Manage</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
