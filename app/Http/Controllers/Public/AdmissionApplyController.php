<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionDocument;
use App\Models\AdmissionInterview;
use App\Models\Tenant;
use App\Services\Admissions\AdmissionDocuments;
use App\Services\Admissions\AdmissionForm;
use App\Services\Admissions\AdmissionIntake;
use App\Services\Admissions\AdmissionOptions;
use App\Services\MadrasaSite;
use App\Services\OnlineAdmissions;
use App\Support\Homepage\PublicTenant;
use App\Support\PublicSeo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Families apply for admission, and look up what happened to their application. */
class AdmissionApplyController extends Controller
{
    /** How long a found application stays open in this browser. */
    private const OPEN_MINUTES = 30;

    public function __construct(
        private readonly OnlineAdmissions $admissions,
        private readonly AdmissionOptions $options,
        private readonly AdmissionForm $form,
        private readonly AdmissionDocuments $documents,
        private readonly AdmissionIntake $intake,
        private readonly MadrasaSite $site,
    ) {}

    public function create(): Response
    {
        $madrasa = PublicTenant::find() ?? abort(404);

        return PublicTenant::run($madrasa, function () use ($madrasa): Response {
            $closed = $this->options->closedBecause($madrasa);
            $open = $closed === null;
            $site = $this->site->chrome($madrasa);
            $settings = $this->options->all($madrasa);

            return Inertia::render('madrasa/apply', [
                'site' => $site,
                'open' => $open,
                'closed' => $open ? null : [
                    // Plan and website are the madrasa's own business.
                    'reason' => in_array($closed, ['not_yet', 'over', 'full'], true) ? $closed : null,
                    'opens_on' => $closed === 'not_yet' ? $settings['online']['opens_on'] : null,
                    'message' => AdmissionOptions::text($settings['online']['closed_message']),
                ],
                'sections' => $open ? $this->form->present(AdmissionForm::FAMILY) : [],
                'documents' => $open ? array_map($this->withinServer(...), $this->documents->offered()) : [],
                'documentsRequired' => (bool) $settings['online']['documents_required'],
                'instructions' => AdmissionOptions::text($settings['online']['instructions']),
                'rules' => AdmissionOptions::text($settings['general']['rules']),
                'closesOn' => $open ? $settings['online']['closes_on'] : null,
                'declarations' => $open ? array_map(fn (array $item): array => ['key' => $item['key'], 'text' => AdmissionOptions::text($item['text'])], $this->options->declarations()) : [],
                'maxTotalBytes' => $this->serverLimit('post_max_size'),
                'seo' => PublicSeo::for(PublicTenant::canonicalPath($madrasa, 'apply'), __('Apply for admission').' · '.$site['name'], $site['intro'] ?: $site['name']),
            ]);
        });
    }

    public function store(Request $request): RedirectResponse
    {
        $madrasa = PublicTenant::find() ?? abort(404);
        $status = redirect(PublicTenant::base().'/apply/status');

        // People never see this field; form-filling programs usually fill it.
        if ($request->filled('website')) {
            return $status;
        }

        return PublicTenant::run($madrasa, function () use ($request, $madrasa, $status): RedirectResponse {
            if (! $this->admissions->isOpen($madrasa)) {
                return back()->withErrors(['student_name' => __('Online admission is closed at the moment. Please contact the madrasa.')]);
            }

            $agreements = [];
            foreach ($this->options->declarations() as $item) {
                $agreements["declarations.{$item['key']}"] = ['accepted'];
            }
            $data = $request->validate([
                ...$this->form->rules($madrasa->id, AdmissionForm::FAMILY),
                ...$this->documents->rules(AdmissionForm::FAMILY),
                ...$agreements,
            ], [], $this->documents->names(AdmissionForm::FAMILY));
            $application = $this->intake->create($data, $this->files($request), null, with: $agreements === [] ? [] : ['declared_at' => now()]);
            $this->remember($request, $madrasa, $application, sent: true);

            return $status;
        });
    }

    public function status(Request $request): Response
    {
        $madrasa = PublicTenant::find() ?? abort(404);

        return PublicTenant::run($madrasa, function () use ($request, $madrasa): Response {
            $site = $this->site->chrome($madrasa);
            $application = $this->opened($request, $madrasa);

            return Inertia::render('madrasa/apply-status', [
                'site' => $site,
                'application' => $application === null ? null : $this->forFamily($application),
                'sent' => $application !== null && ($request->session()->get($this->key($madrasa))['sent'] ?? false),
                'maxTotalBytes' => $this->serverLimit('post_max_size'),
                'seo' => PublicSeo::for(PublicTenant::canonicalPath($madrasa, 'apply/status'), __('Check your application').' · '.$site['name'], $site['name']),
            ]);
        });
    }

    /** The family answers what the madrasa asked for. */
    public function reply(Request $request): RedirectResponse
    {
        $madrasa = PublicTenant::find() ?? abort(404);
        $status = redirect(PublicTenant::base().'/apply/status');

        return PublicTenant::run($madrasa, function () use ($request, $madrasa, $status): RedirectResponse {
            $application = $this->opened($request, $madrasa);
            if ($application === null) {
                return $status->withErrors(['number' => __('This page was open for too long. Enter the number and phone again.')]);
            }
            if (! $madrasa->isWritable()) {
                return $status->withErrors(['reply' => __('This is not possible at the moment. Please contact the madrasa.')]);
            }
            $rules = $this->documents->rules(AdmissionForm::FAMILY);
            $data = $request->validate([
                'reply' => ['nullable', 'string', 'max:1000'],
                // Only the papers that are asked for now, and none of them must come at once.
                ...array_map(fn (array $rule): array => ['nullable', ...array_values(array_diff($rule, ['required', 'nullable']))], $rules),
            ], [], $this->documents->names(AdmissionForm::FAMILY));
            $this->intake->reply($application, $data['reply'] ?? null, $this->files($request));

            return $status->with('success', __('Thank you. The madrasa has received your answer.'));
        });
    }

    public function find(Request $request): RedirectResponse
    {
        $madrasa = PublicTenant::find() ?? abort(404);
        $data = $request->validate([
            'number' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        return PublicTenant::run($madrasa, function () use ($request, $madrasa, $data): RedirectResponse {
            $application = $this->admissions->find($data['number'], $data['phone']);
            if ($application === null) {
                return back()->withErrors(['number' => __('No application matches this number and phone. Check both and try again.')]);
            }
            $this->remember($request, $madrasa, $application);

            return redirect(PublicTenant::base().'/apply/status');
        });
    }

    /** Several families may share a computer. */
    public function forget(Request $request): RedirectResponse
    {
        $request->session()->forget($this->key(PublicTenant::find() ?? abort(404)));

        return redirect(PublicTenant::base().'/apply/status');
    }

    /**
     * Enough to follow the application, and nothing that another person who
     * learned the number and phone could misuse.
     *
     * @return array<string, mixed>
     */
    private function forFamily(AdmissionApplication $application): array
    {
        $place = fn (string $kind): string => AdmissionOptions::text($this->options->get("{$kind}.instructions"));
        $meeting = fn (string $kind, AdmissionAssessment|AdmissionInterview $item): array => [
            'kind' => $kind, 'date' => $item->scheduled_on->toDateString(), 'time' => $item->scheduled_time, 'place' => $item->place, 'note' => $place($kind),
        ];
        $open = $application->stage()->isOpen();
        $limits = array_column($this->documents->offered(), null, 'id');
        $own = array_column($this->form->fileFields(AdmissionForm::FAMILY), null, 'key');

        return [
            'number' => $application->admission_number,
            'student' => $application->student_name,
            'status' => $application->status,
            'message' => $application->family_message,
            'sent_at' => $application->submitted_at?->toDateString(),
            'steps' => [
                'sent' => $application->submitted_at?->toDateString(),
                'read' => $application->reviewed_at?->toDateString(),
                'decided' => $application->decided_at?->toDateString(),
                'admitted' => $application->confirmed_at?->toDateString() ?? $application->enrolled_at?->toDateString(),
            ],
            'meetings' => ! $open ? [] : [
                ...$application->assessments()->where('status', 'scheduled')->orderBy('scheduled_on')->get()->map(fn (AdmissionAssessment $test): array => $meeting('assessment', $test))->all(),
                ...$application->interviews()->where('status', 'scheduled')->orderBy('scheduled_on')->get()->map(fn (AdmissionInterview $interview): array => $meeting('interview', $interview))->all(),
            ],
            'canReply' => $this->intake->canReply($application),
            'papers' => ! $open ? [] : array_map(fn (array $row): array => $this->withinServer([
                'name' => $row['name'],
                'input' => $row['type_id'] !== null ? "documents.{$row['type_id']}" : "files.{$row['field_key']}",
                'status' => $row['status'],
                'remarks' => in_array($row['status'], AdmissionDocument::REFUSED, true) ? $row['current']?->remarks : null,
                'kinds' => $row['type_id'] !== null ? $limits[$row['type_id']]['kinds'] : $own[$row['field_key']]['kinds'],
                'max_bytes' => $row['type_id'] !== null ? $limits[$row['type_id']]['max_bytes'] : $own[$row['field_key']]['max_kb'] * 1024,
            ]), $this->documents->wantedFromFamily($application)),
        ];
    }

    /** The application this browser proved it knows, for a short while. */
    private function opened(Request $request, Tenant $madrasa): ?AdmissionApplication
    {
        $open = $request->session()->get($this->key($madrasa));

        return is_array($open) && $open['until'] > now()->timestamp
            ? AdmissionApplication::query()->whereKey($open['id'])->first()
            : null;
    }

    /** @return array{documents: array<int|string, mixed>, files: array<string, mixed>} */
    private function files(Request $request): array
    {
        return ['documents' => (array) $request->file('documents', []), 'files' => (array) $request->file('files', [])];
    }

    /**
     * @param  array<string, mixed>  $paper
     * @return array<string, mixed>
     */
    private function withinServer(array $paper): array
    {
        return [...$paper, 'max_bytes' => min((int) $paper['max_bytes'], $this->serverLimit('upload_max_filesize'))];
    }

    private function remember(Request $request, Tenant $madrasa, AdmissionApplication $application, bool $sent = false): void
    {
        $request->session()->put($this->key($madrasa), [
            'id' => $application->id, 'sent' => $sent, 'until' => now()->addMinutes(self::OPEN_MINUTES)->timestamp,
        ]);
    }

    /** What PHP itself accepts; 0 means no limit there. */
    private function serverLimit(string $setting): int
    {
        return ini_parse_quantity((string) ini_get($setting)) ?: PHP_INT_MAX;
    }

    private function key(Tenant $madrasa): string
    {
        return "admission_application_{$madrasa->id}";
    }
}
