<?php

namespace App\Http\Controllers;

use App\Actions\Reference\AddReferenceItem;
use App\Actions\Reference\RenameReferenceItem;
use App\Actions\Reference\SetReferenceHidden;
use App\Http\Requests\HideReferenceItemRequest;
use App\Http\Requests\ReferenceListRequest;
use App\Http\Requests\SaveReferenceItemRequest;
use App\Models\Campus;
use App\Models\Municipality;
use App\Services\ListReturn;
use App\Services\ReferenceTypes;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The lists the President keeps: campuses, categories, sectors, barangays and departments.
 * Routes are limited to the `manage_reference` ability and to the known list types.
 */
class ReferenceDataController extends Controller
{
    public function index(): View
    {
        Gate::authorize('manage_reference');

        return view('settings.index', [
            'lists' => collect(ReferenceTypes::all())->mapWithKeys(fn (string $type) => [
                $type => ['title' => ReferenceTypes::title($type), 'count' => ReferenceTypes::model($type)::count()],
            ]),
        ]);
    }

    public function list(ReferenceListRequest $request, string $type): View
    {
        $parent = $request->parentId($type);
        $needsParent = $type === 'barangays' && $parent === null;

        return view('settings.list', [
            'type' => $type,
            'title' => ReferenceTypes::title($type),
            'singular' => ReferenceTypes::singular($type),
            'editable' => $type !== 'campuses',
            'parent' => $parent,
            'needsParent' => $needsParent,
            'items' => $needsParent ? null : ReferenceTypes::query($type, $parent)->paginate(config('extrack.per_page'))->withQueryString(),
            'municipalities' => Municipality::orderBy('name')->get(),
            'campuses' => Campus::orderBy('name')->get(),
        ]);
    }

    public function store(SaveReferenceItemRequest $request, string $type, AddReferenceItem $add): RedirectResponse
    {
        $item = $add->handle($request->user(), $type, $request->validated());

        return $this->back($type, $item, ucfirst(ReferenceTypes::singular($type)).' added.');
    }

    public function update(SaveReferenceItemRequest $request, string $type, int $item, RenameReferenceItem $rename): RedirectResponse
    {
        $model = $rename->handle($request->user(), $type, ReferenceTypes::find($type, $item), $request->validated());

        return $this->back($type, $model, ucfirst(ReferenceTypes::singular($type)).' saved.');
    }

    public function hide(HideReferenceItemRequest $request, string $type, int $item, SetReferenceHidden $hide): RedirectResponse
    {
        $model = $hide->handle($request->user(), $type, ReferenceTypes::find($type, $item), $request->hidden());

        return $this->back($type, $model, $request->hidden() ? 'Hidden from new records.' : 'Shown again.');
    }

    /**
     * Back to the list the person was on, with its page and filters. Otherwise the list from the start (a barangay list
     * needs its municipality).
     */
    private function back(string $type, Model $item, string $status): RedirectResponse
    {
        $scope = match ($type) {
            'barangays' => ['municipality_id' => $item->municipality_id],
            default => [],
        };

        $list = route('settings.list', ['type' => $type]);
        $from = ListReturn::url($list, url()->previous());

        return redirect()->to($from === $list ? route('settings.list', ['type' => $type] + $scope) : $from)->with('status', $status);
    }
}
