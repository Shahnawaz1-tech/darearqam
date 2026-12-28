<?php

namespace App\Policies;

use App\Models\ExamRecheck;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;

/** The office of the exam answers a request. Only the teacher who asked may use the approval or take the request back. */
class ExamRecheckPolicy
{
    public function __construct(private readonly StudentAccess $access, private readonly TenantContext $context, private readonly ExamPolicy $exams) {}

    public function decide(User $user, ExamRecheck $recheck): bool
    {
        return $this->isHere($recheck) && $recheck->exam !== null && $this->exams->update($user, $recheck->exam)
            && $recheck->student !== null && $this->access->canView($user, $recheck->student);
    }

    /** The service asks again whether the subject is still theirs. */
    public function correct(User $user, ExamRecheck $recheck): bool
    {
        return $this->withdraw($user, $recheck) && $recheck->exam !== null && $this->exams->enterResults($user, $recheck->exam);
    }

    public function withdraw(User $user, ExamRecheck $recheck): bool
    {
        return $this->isHere($recheck) && $recheck->requested_by === $user->id;
    }

    private function isHere(ExamRecheck $recheck): bool
    {
        return $recheck->tenant_id === (int) $this->context->current()?->getKey();
    }
}
