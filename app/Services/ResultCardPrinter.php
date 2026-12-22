<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Student;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\Response;

/**
 * Printable pages for exams. The browser prints them, so Urdu names and
 * right-to-left text come out as they appear on screen. Callers authorise.
 */
class ResultCardPrinter
{
    public function __construct(
        private readonly ExamResultService $results,
        private readonly TenantContext $tenantContext,
    ) {}

    /** @param iterable<Student> $students */
    public function cards(Exam $exam, iterable $students): Response
    {
        $cards = [];
        foreach ($students as $student) {
            $cards[] = ['student' => $student->loadMissing(['class:id,name', 'section:id,name']), ...$this->results->card($exam, $student)];
        }

        return $this->page('documents.result-card', ['exam' => $exam, 'cards' => $cards]);
    }

    public function dateSheet(Exam $exam): Response
    {
        return $this->page('documents.date-sheet', ['exam' => $exam->loadMissing('class:id,name'), 'papers' => $this->results->papers($exam)]);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data): Response
    {
        $tenant = $this->tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);

        return response()
            ->view($view, [...$data, 'tenant' => $tenant, 'rtl' => in_array(app()->getLocale(), ['ur', 'ar'], true)])
            ->header('Cache-Control', 'private, no-store');
    }
}
