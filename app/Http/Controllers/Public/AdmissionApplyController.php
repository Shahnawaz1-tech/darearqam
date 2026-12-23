<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDocumentType;
use App\Models\Branch;
use App\Models\Tenant;
use App\Services\MadrasaSite;
use App\Services\OnlineAdmissions;
use App\Support\Admissions\ApplicationRules;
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

    public function __construct(private readonly OnlineAdmissions $admissions, private readonly MadrasaSite $site) {}

    public function create(): Response
    {
        $madrasa = PublicTenant::find() ?? abort(404);

        return PublicTenant::run($madrasa, function () use ($madrasa): Response {
            $open = $this->admissions->isOpen($madrasa);
            $site = $this->site->chrome($madrasa);
            $branches = $open ? $this->admissions->branches() : collect();

            return Inertia::render('madrasa/apply', [
                'site' => $site,
                'open' => $open,
                'departments' => ! $open ? [] : AdmissionDepartment::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                    ->map(fn (AdmissionDepartment $item): array => ['id' => $item->id, 'name' => $item->localName()])->all(),
                'branches' => $branches->count() < 2 ? [] : $branches->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->values()->all(),
                'documents' => ! $open ? [] : $this->admissions->documentTypes()->map(fn (AdmissionDocumentType $type): array => [
                    'id' => $type->id, 'name' => $type->localName(), 'needed' => $type->is_required,
                    'kinds' => $type->allowed_mimes ?? [],
                    'max_bytes' => min((int) $type->max_size_kb * 1024, 10240 * 1024, $this->serverLimit('upload_max_filesize')),
                ])->all(),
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

            $data = $request->validate([
                ...ApplicationRules::fields($madrasa->id),
                'branch_id' => ApplicationRules::branch($madrasa->id, $this->admissions->branches()->count() > 1),
                ...$this->admissions->documentRules(),
            ]);
            unset($data['documents']);

            $application = $this->admissions->submit($madrasa, $data, (array) $request->file('documents', []));
            $this->remember($request, $madrasa, $application, sent: true);

            return $status;
        });
    }

    public function status(Request $request): Response
    {
        $madrasa = PublicTenant::find() ?? abort(404);

        return PublicTenant::run($madrasa, function () use ($request, $madrasa): Response {
            $site = $this->site->chrome($madrasa);
            $open = $request->session()->get($this->key($madrasa));
            $application = is_array($open) && $open['until'] > now()->timestamp
                ? AdmissionApplication::query()->whereKey($open['id'])->first()
                : null;

            return Inertia::render('madrasa/apply-status', [
                'site' => $site,
                'application' => $application === null ? null : [
                    'number' => $application->admission_number,
                    'student' => $application->student_name,
                    'status' => $application->status,
                    'message' => $application->family_message,
                    'sent_at' => $application->submitted_at?->toDateString(),
                ],
                'sent' => $application !== null && ($open['sent'] ?? false),
                'seo' => [
                    ...PublicSeo::for(PublicTenant::canonicalPath($madrasa, 'apply/status'), __('Check your application').' · '.$site['name'], $site['name']),
                ],
            ]);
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
