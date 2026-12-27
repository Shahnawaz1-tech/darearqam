<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Students\GenerateAdmissionNumber;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Academics\SaveDepartmentRequest;
use App\Jobs\DeliverAdmissionMessage;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionBloodGroup;
use App\Models\AdmissionCatalog;
use App\Models\AdmissionCity;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDistrict;
use App\Models\AdmissionDocumentType;
use App\Models\AdmissionMessage;
use App\Models\AdmissionProvince;
use App\Models\AdmissionTajweedLevel;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Services\Admissions\AdmissionForm;
use App\Services\Admissions\AdmissionOptions;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

class AdmissionSettingsController extends Controller
{
    /**
     * @var array<string, class-string<AdmissionCatalog>>
     */
    private const CATALOGS = [
        'departments' => AdmissionDepartment::class,
        'tajweed-levels' => AdmissionTajweedLevel::class,
        'blood-groups' => AdmissionBloodGroup::class,
        'provinces' => AdmissionProvince::class,
        'districts' => AdmissionDistrict::class,
        'cities' => AdmissionCity::class,
        'document-types' => AdmissionDocumentType::class,
    ];

    public function index(Request $request, AdmissionOptions $options, AdmissionForm $form): Response
    {
        $madrasa = app(TenantContext::class)->current() ?? abort(403);

        return Inertia::render('admin/admission-settings', [
            // A branch admin reads the settings; they belong to the whole madrasa.
            'canEdit' => (bool) $request->user()?->isMadrasaAdmin(),
            ...AdmissionSetupController::page($options, $form),
            'online' => [
                'open' => $madrasa->admissions_open,
                'website_open' => PublicTenant::isOpen($madrasa),
                'url' => PublicTenant::link($madrasa, 'apply'),
                'reason' => $options->closedBecause($madrasa),
            ],
            // For the example beside the prefix.
            'numbering' => ['prefix' => GenerateAdmissionNumber::standardPrefix($madrasa), 'year' => GenerateAdmissionNumber::year(AcademicSession::query()->current()->value('name'))],
            'channels' => array_map(fn (string $channel): array => ['key' => $channel, 'ready' => DeliverAdmissionMessage::ready($channel)], AdmissionMessage::CHANNELS),
            'sessions' => $options->sessions(office: true)->map(fn (AcademicSession $session): array => [
                'id' => $session->id, 'name' => $session->name, 'current' => (bool) $session->is_current, 'open' => $session->admissionsAreOpen(Carbon::parse(app(TenantContext::class)->today()->toDateString())),
            ])->values(),
            'branches' => $options->branches(office: true)->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->values(),
            'catalogs' => [
                'departments' => $this->records(AdmissionDepartment::class),
                'tajweed-levels' => $this->records(AdmissionTajweedLevel::class),
                'blood-groups' => $this->records(AdmissionBloodGroup::class),
                'provinces' => $this->records(AdmissionProvince::class),
                'districts' => $this->records(AdmissionDistrict::class, ['province:id,name']),
                'cities' => $this->records(AdmissionCity::class, ['district:id,name,province_id']),
                'document-types' => $this->records(AdmissionDocumentType::class),
            ],
        ]);
    }

    public function store(Request $request, string $catalog): RedirectResponse
    {
        $model = $this->newCatalog($catalog);
        $model->create($this->validated($request, $model));

        return back()->with('success', __('Admission setting created.'));
    }

    public function update(Request $request, string $catalog, int $record): RedirectResponse
    {
        $model = $this->newCatalog($catalog);
        $item = $model->newQuery()->findOrFail($record);
        $item->update($this->validated($request, $model, $item->getKey()));

        return back()->with('success', __('Admission setting updated.'));
    }

    public function destroy(string $catalog, int $record): RedirectResponse
    {
        $model = $this->newCatalog($catalog);
        $item = $model->newQuery()->findOrFail($record);

        abort_if($this->hasDependencies($catalog, $item), 422, __('This setting is in use and cannot be deleted. Deactivate it instead.'));

        $item->delete();

        return back()->with('success', __('Admission setting deleted.'));
    }

    /**
     * @param  class-string<AdmissionCatalog>  $modelClass
     * @param  array<int, string>  $relations
     * @return array<int, array<string, mixed>>
     */
    private function records(string $modelClass, array $relations = []): array
    {
        return $modelClass::query()
            ->with($relations)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->toArray();
    }

    private function newCatalog(string $catalog): AdmissionCatalog
    {
        $modelClass = self::CATALOGS[$catalog] ?? abort(404);

        return new $modelClass;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, AdmissionCatalog $model, ?int $ignoreId = null): array
    {
        $catalog = array_search($model::class, self::CATALOGS, true);
        if (! is_string($catalog)) {
            throw new LogicException('Admission catalog model is not registered.');
        }

        $tenantId = app(TenantContext::class)->current()?->getKey();
        abort_unless($tenantId !== null, 403);

        [$nameMax, $codeMax] = match ($catalog) {
            'blood-groups' => [10, 10],
            'provinces' => [100, 20],
            'departments', 'tajweed-levels', 'districts', 'cities' => [100, 40],
            'document-types' => [120, 50],
            default => throw new LogicException('Admission catalog limits are not configured.'),
        };

        $rules = [
            'name' => ['required', 'string', "max:{$nameMax}"],
            'name_ur' => ['nullable', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                "max:{$codeMax}",
                Rule::unique($model->getTable(), 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($ignoreId),
            ],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ];

        if ($catalog === 'departments') {
            $rules['description'] = ['nullable', 'string', 'max:2000'];
            $rules['name'][] = function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId): void {
                if (is_string($value) && SaveDepartmentRequest::nameTaken($value, $ignoreId)) {
                    $fail(__('A department with this name already exists.'));
                }
            };
        }

        if ($catalog === 'districts') {
            $rules['province_id'] = ['required', 'integer', Rule::exists('admission_provinces', 'id')->where('tenant_id', $tenantId)];
        }

        if ($catalog === 'cities') {
            $rules['district_id'] = ['required', 'integer', Rule::exists('admission_districts', 'id')->where('tenant_id', $tenantId)];
        }

        if ($catalog === 'document-types') {
            $rules['allowed_mimes'] = ['required', 'array', 'min:1'];
            $rules['allowed_mimes.*'] = ['required', 'string', Rule::in(['jpg', 'jpeg', 'png', 'pdf'])];
            $rules['max_size_kb'] = ['required', 'integer', 'min:1', 'max:20480'];
            $rules['is_required'] = ['required', 'boolean'];
        }

        return $request->validate($rules);
    }

    private function hasDependencies(string $catalog, AdmissionCatalog $item): bool
    {
        return match ($catalog) {
            'departments' => MadrasaClass::query()->where('department_id', $item->id)->exists()
                || AdmissionApplication::query()->where('department_id', $item->id)->exists(),
            'tajweed-levels' => AdmissionApplication::query()->where('tajweed_level_id', $item->id)->exists(),
            'blood-groups' => AdmissionApplication::query()->where('blood_group_id', $item->id)->exists(),
            'provinces' => AdmissionDistrict::query()->where('province_id', $item->id)->exists()
                || AdmissionApplication::query()->where('province_id', $item->id)->exists(),
            'districts' => AdmissionCity::query()->where('district_id', $item->id)->exists()
                || AdmissionApplication::query()->where('district_id', $item->id)->exists(),
            'cities' => AdmissionApplication::query()->where('city_id', $item->id)->exists(),
            'document-types' => $item->documents()->exists(),
            default => true,
        };
    }
}
