<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionAssessmentTemplate;
use App\Models\AdmissionInterview;
use App\Models\User;
use App\Services\Admissions\AdmissionAppointments;
use App\Services\Admissions\AdmissionOptions;
use App\Services\Admissions\AdmissionPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admission tests and interviews. The office plans them; the person named for
 * one enters its result, and sees no more of the application than that needs.
 */
class AdmissionMeetingController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly AdmissionAppointments $appointments) {}

    /** The tests and interviews given to the person who is signed in. */
    public function index(Request $request, AdmissionOptions $options): Response
    {
        $user = $this->user($request);
        $since = $this->today()->subDays(30)->toDateString();
        $row = function (AdmissionAssessment|AdmissionInterview $meeting): array {
            $application = $meeting->application;

            return [
                ...($meeting instanceof AdmissionAssessment ? AdmissionPresenter::assessment($meeting) : AdmissionPresenter::interview($meeting)),
                'kind' => $meeting instanceof AdmissionAssessment ? 'assessments' : 'interviews',
                'open' => (bool) $application?->stage()->isOpen(),
                'number' => $application?->admission_number,
                'student' => $application?->student_name,
                'father' => $application?->father_name,
                'age' => $application?->date_of_birth === null ? null : (int) Carbon::parse($application->date_of_birth)->diffInYears($this->today()),
                'department' => $application?->department?->localName(),
                'hifz_status' => $application?->getAttribute('hifz_status'),
                'current_para' => $application?->getAttribute('current_para'),
            ];
        };
        $mine = fn (string $model, string $who) => $model::query()->where($who, $user->id)->with($model === AdmissionAssessment::class ? ['application.department', 'template'] : ['application.department'])
            ->where(fn ($query) => $query->where('status', 'scheduled')->orWhere(fn ($done) => $done->where('status', 'completed')->whereDate('scheduled_on', '>=', $since)))
            ->orderBy('scheduled_on')->orderBy('scheduled_time')->limit(200)->get();

        return Inertia::render('admin/admission-meetings', [
            'meetings' => [
                ...$mine(AdmissionAssessment::class, 'evaluator_id')->map($row)->all(),
                ...$mine(AdmissionInterview::class, 'interviewer_id')->map($row)->all(),
            ],
            'today' => $this->today()->toDateString(),
        ]);
    }

    public function store(Request $request, AdmissionApplication $application, string $type): RedirectResponse
    {
        Gate::authorize('update', $application);
        $user = $this->user($request);
        if ($type === 'interviews') {
            $this->appointments->planInterview($application, $this->when($request), $user);

            return back()->with('success', __('The interview is planned.'));
        }
        $data = $request->validate([
            'template_id' => ['required', 'integer', Rule::exists('admission_assessment_templates', 'id')->where('tenant_id', $this->tenant()->id)->where('is_active', true)],
        ]);
        $template = AdmissionAssessmentTemplate::query()->findOrFail((int) $data['template_id']);
        $this->appointments->planAssessment($application, $template, $this->when($request), $user);

        return back()->with('success', __('The test is planned.'));
    }

    public function update(Request $request, AdmissionApplication $application, string $type, int $meeting): RedirectResponse
    {
        Gate::authorize('update', $application);
        $this->appointments->replan($this->find($application, $type, $meeting), $this->when($request), $this->user($request));

        return back()->with('success', __('The new day is saved.'));
    }

    public function cancel(Request $request, AdmissionApplication $application, string $type, int $meeting): RedirectResponse
    {
        Gate::authorize('update', $application);
        $missed = (bool) ($request->validate(['missed' => ['nullable', 'boolean']])['missed'] ?? false);
        $this->appointments->cancel($this->find($application, $type, $meeting), $this->user($request), $missed);

        return back()->with('success', $missed ? __('Recorded: the child did not come.') : __('The appointment is cancelled.'));
    }

    /** By the office, or by the person the test or interview was given to. */
    public function record(Request $request, string $type, int $meeting): RedirectResponse
    {
        $user = $this->user($request);
        $record = $this->find(null, $type, $meeting);
        $this->authorizeResult($user, $record);

        if ($record instanceof AdmissionInterview) {
            $data = $request->validate([
                'student_attended' => ['required', 'boolean'],
                'parent_attended' => ['required', 'boolean'],
                'recommendation' => ['required', Rule::in(AdmissionInterview::RECOMMENDATIONS)],
                'remarks' => ['nullable', 'string', 'max:2000'],
            ]);
            $this->appointments->recordInterview($record, [
                'student_attended' => (bool) $data['student_attended'],
                'parent_attended' => (bool) $data['parent_attended'],
                'recommendation' => $data['recommendation'],
                'remarks' => $data['remarks'] ?? null,
            ], $user);
        } else {
            $this->appointments->recordAssessment($record, $request->validate([
                'marks' => [($record->criteria ?? []) === [] ? 'required' : 'nullable', 'numeric', 'decimal:0,2'],
                'scores' => [($record->criteria ?? []) === [] ? 'nullable' : 'required', 'array', 'max:20'],
                'scores.*' => ['required', 'numeric', 'decimal:0,2'],
                'remarks' => ['nullable', 'string', 'max:2000'],
            ]), $user);
        }

        return back()->with('success', __('The result is saved.'));
    }

    private function authorizeResult(User $user, AdmissionAssessment|AdmissionInterview $record): void
    {
        $named = $record instanceof AdmissionAssessment ? $record->evaluator_id : $record->interviewer_id;
        $application = $record->application()->firstOrFail();
        abort_unless((int) $named === (int) $user->id || Gate::forUser($user)->allows('update', $application), 403);
    }

    private function find(?AdmissionApplication $application, string $type, int $id): AdmissionAssessment|AdmissionInterview
    {
        $query = $type === 'interviews' ? AdmissionInterview::query() : AdmissionAssessment::query();

        return $query->when($application !== null, fn ($query) => $query->where('admission_application_id', $application?->id))->findOrFail($id);
    }

    /** @return array{scheduled_on: string, scheduled_time: string|null, place: string|null, examiner_id: int|null} */
    private function when(Request $request): array
    {
        $data = $request->validate([
            'scheduled_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today()->toDateString(), 'before:'.$this->today()->addYear()->toDateString()],
            'scheduled_time' => ['nullable', 'date_format:H:i'],
            'place' => ['nullable', 'string', 'max:150'],
            'examiner_id' => ['nullable', 'integer'],
        ]);

        return [
            'scheduled_on' => $data['scheduled_on'],
            'scheduled_time' => $data['scheduled_time'] ?? null,
            'place' => $data['place'] ?? null,
            'examiner_id' => isset($data['examiner_id']) ? (int) $data['examiner_id'] : null,
        ];
    }
}
