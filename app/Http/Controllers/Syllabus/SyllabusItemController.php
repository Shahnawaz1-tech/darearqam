<?php

namespace App\Http\Controllers\Syllabus;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Syllabus\ManyItemsRequest;
use App\Http\Requests\Syllabus\SyllabusItemRequest;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use App\Services\Syllabus\SyllabusBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** The units, topics and subtopics of a version. */
class SyllabusItemController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly SyllabusBuilder $builder) {}

    public function store(SyllabusItemRequest $request, SyllabusVersion $version): RedirectResponse
    {
        $this->builder->addItem($version, $request->fields(), $this->user($request));

        return back()->with('success', __('Added to the syllabus.'));
    }

    public function storeMany(ManyItemsRequest $request, SyllabusVersion $version): RedirectResponse
    {
        $count = $this->builder->addMany($version, $request->validated(), $this->user($request));

        return back()->with('success', __(':count topics are added.', ['count' => $count]));
    }

    public function update(SyllabusItemRequest $request, SyllabusItem $item): RedirectResponse
    {
        $this->builder->updateItem($item, $request->fields(), $this->user($request));

        return back()->with('success', __('Topic saved.'));
    }

    public function move(Request $request, SyllabusItem $item): RedirectResponse
    {
        Gate::authorize('update', $item->version->syllabus);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $this->builder->moveItem($item, $data['direction'] === 'up');

        return back();
    }

    public function toggle(Request $request, SyllabusItem $item): RedirectResponse
    {
        Gate::authorize('update', $item->version->syllabus);
        $this->builder->toggleItem($item, $this->user($request));

        return back()->with('success', $item->is_active ? __('The topic is in use again.') : __('The topic is out of use and no longer counted.'));
    }

    public function destroy(Request $request, SyllabusItem $item): RedirectResponse
    {
        Gate::authorize('update', $item->version->syllabus);
        $this->builder->deleteItem($item, $this->user($request));

        return back()->with('success', __('Deleted from the draft.'));
    }
}
