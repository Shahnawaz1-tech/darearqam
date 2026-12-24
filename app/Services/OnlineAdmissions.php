<?php

namespace App\Services;

use App\Models\AdmissionApplication;
use App\Models\Tenant;
use App\Services\Admissions\AdmissionOptions;
use App\Support\Admissions\ApplicationRules;

/** What a visitor of the website may do: see whether admission is open, and find their own application. */
class OnlineAdmissions
{
    public function __construct(private readonly AdmissionOptions $options) {}

    /** Call inside the madrasa's context. */
    public function isOpen(Tenant $madrasa): bool
    {
        return $this->options->closedBecause($madrasa) === null;
    }

    /** Needs both the number and the phone; says nothing about which was wrong. */
    public function find(string $number, string $phone): ?AdmissionApplication
    {
        $wanted = ApplicationRules::plainNumber($number);

        return $wanted === '' ? null : AdmissionApplication::query()
            ->where('father_mobile', ApplicationRules::normalMobile($phone))
            ->where('status', '!=', 'draft')
            ->get()
            ->first(fn (AdmissionApplication $application): bool => ApplicationRules::plainNumber((string) $application->admission_number) === $wanted);
    }
}
