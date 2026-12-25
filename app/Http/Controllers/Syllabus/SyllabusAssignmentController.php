<?php

namespace App\Http\Controllers\Syllabus;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Syllabus\AssignmentRequest;
use App\Models\Syllabus;
use App\Models\SyllabusAssignment;
use App\Services\Syllabus\SyllabusBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Which classes follow a syllabus. */
class SyllabusAssignmentController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly SyllabusBuilder $builder) {}

    public function store(AssignmentRequest $request, Syllabus $syllabus): RedirectResponse
    {
        $this->builder->assign($syllabus, $request->validated(), $this->user($request));

        return back()->with('success', __('The class now follows this syllabus.'));
    }

    public function update(AssignmentRequest $request, SyllabusAssignment $assignment): RedirectResponse
    {
        $this->builder->updateAssignment($assignment, $request->validated(), $this->user($request));

        return back()->with('success', __('The dates are saved.'));
    }

    public function end(Request $request, SyllabusAssignment $assignment): RedirectResponse
    {
        Gate::authorize('view', $assignment->class);
        $this->builder->end($assignment, $this->user($request));

        return back()->with('success', __('The class no longer follows this syllabus. What was taught is kept.'));
    }

    public function reopen(Request $request, SyllabusAssignment $assignment): RedirectResponse
    {
        Gate::authorize('view', $assignment->class);
        $this->builder->reopen($assignment, $this->user($request));

        return back()->with('success', __('The class follows this syllabus again.'));
    }
}
