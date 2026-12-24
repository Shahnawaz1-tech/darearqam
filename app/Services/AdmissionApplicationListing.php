<?php

namespace App\Services;

use App\Enums\AdmissionStatus;
use App\Models\AdmissionApplication;
use App\Support\Admissions\ApplicationRules;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;

class AdmissionApplicationListing
{
    /** Format an application with its already-loaded display relationships. */
    public function forDisplay(AdmissionApplication $application): array
    {
        $session = $application->relationLoaded('academicSession') ? $application->getRelation('academicSession') : null;
        $class = $application->relationLoaded('madrasaClass') ? $application->getRelation('madrasaClass') : null;
        $documents = $application->relationLoaded('documents') ? $application->getRelation('documents')->count() : ($application->documents_count ?? 0);

        $result = [
            'id' => (string) $application->id,
            'admission_number' => $application->admission_number,
            'student_name' => $application->student_name ?? '',
            'father_name' => $application->father_name ?? '',
            'admission_date' => $application->admission_date?->format('Y-m-d'),
            'academic_session' => $session?->name,
            'class_name' => $class?->name,
            'status' => $application->status,
            'document_status' => $documents > 0 ? 'pending' : 'incomplete',
            'details' => [
                'date_of_birth' => $application->date_of_birth?->format('Y-m-d'),
                'gender' => $application->gender,
                'father_mobile' => $application->father_mobile,
                'father_occupation' => $application->father_occupation,
                'guardian_name' => $application->guardian_name,
                'guardian_relationship' => $application->guardian_relationship,
                'guardian_whatsapp' => $application->guardian_whatsapp,
                'emergency_contact' => $application->emergency_contact,
                'permanent_address' => $application->permanent_address,
                'current_address' => $application->current_address,
                'previous_school' => $application->previous_school,
                'previous_class' => $application->previous_class,
                'previous_education' => $application->previous_education,
            ],
        ];
        if ($application->relationLoaded('auditLogs')) {
            $result['history'] = $application->getRelation('auditLogs')->map(fn ($entry) => [
                'id' => (string) $entry->id,
                'action' => $entry->action,
                'created_at' => $entry->created_at?->toISOString(),
                'remarks' => $entry->remarks,
            ])->values()->all();
        }

        return $result;
    }

    /** Apply listing options to the application query supplied by the caller. */
    public function paginate(Builder $query, array $filters): LengthAwarePaginator
    {
        $filters = array_map(fn ($value) => $value === '' ? null : $value, $filters);
        $filters = Validator::make($filters, [
            'search' => ['nullable', 'string', 'max:150'],
            // One status, or several with commas between them, as the dashboard's figures link to.
            'status' => ['nullable', 'string', 'regex:/^('.implode('|', AdmissionStatus::values()).')(,('.implode('|', AdmissionStatus::values()).'))*$/'],
            'academic_session_id' => ['nullable', 'integer', 'min:1'],
            'class_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'channel' => ['nullable', 'in:'.implode(',', AdmissionApplication::CHANNELS)],
            // The day it was written down. The admission date below is another one.
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', ...(! empty($filters['date_from']) ? ['after_or_equal:date_from'] : [])],
            'page' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $query = clone $query;
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('student_name', 'like', "%{$search}%")
                    ->orWhere('student_name_ur', 'like', "%{$search}%")
                    ->orWhere('father_name', 'like', "%{$search}%")
                    ->orWhere('admission_number', 'like', "%{$search}%");
                $phone = ApplicationRules::normalMobile($search);
                if ($phone !== null && mb_strlen($phone) >= 7) {
                    $query->orWhere('father_mobile', 'like', "%{$phone}%");
                }
            });
        }

        if (isset($filters['status'])) {
            $query->whereIn('status', explode(',', $filters['status']));
        }
        foreach (['academic_session_id', 'class_id', 'department_id', 'branch_id', 'channel'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }
        // Days of the madrasa, not of the server, as on the dashboard and in the reports.
        $midnight = fn (string $day, int $add = 0): CarbonImmutable => CarbonImmutable::parse($day, app(TenantContext::class)->today()->getTimezone())
            ->addDays($add)->startOfDay()->setTimezone(config('app.timezone'));
        if (isset($filters['from'])) {
            $query->whereRaw('COALESCE(submitted_at, created_at) >= ?', [$midnight($filters['from'])->toDateTimeString()]);
        }
        if (isset($filters['to'])) {
            $query->whereRaw('COALESCE(submitted_at, created_at) < ?', [$midnight($filters['to'], 1)->toDateTimeString()]);
        }
        if (isset($filters['date_from'])) {
            $query->whereDate('admission_date', '>=', $filters['date_from']);
        }
        if (isset($filters['date_to'])) {
            $query->whereDate('admission_date', '<=', $filters['date_to']);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(15, ['*'], 'page', (int) ($filters['page'] ?? 1));
    }
}
