<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Services\Admissions\AdmissionNotifier;
use App\Services\Finance\ChallanMaker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The first challan of a new student. It is an ordinary challan of the month:
 * the monthly run finds it and does not bill the child twice.
 */
class AdmissionFeeController extends Controller
{
    use ActsInMadrasa;

    public function __invoke(Request $request, AdmissionApplication $application, ChallanMaker $maker, AdmissionNotifier $notifier): RedirectResponse
    {
        Gate::authorize('update', $application);
        $student = Student::query()->findOrFail($application->student_id);
        Gate::authorize('manageFees', $student);
        $user = $this->user($request);
        $data = $request->validate(['due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$this->today()->toDateString(), 'before:'.$this->today()->addYear()->toDateString()]]);
        $month = $this->today()->format('Y-m');

        $result = $maker->make($month, $maker->students($user, null, null)->whereKey($student->id), $data['due_date'] ?? null, $user);
        if ($result['made'] === 0) {
            throw ValidationException::withMessages(['message' => $result['already'] > 0
                ? __('This month’s challan is already there.')
                : __('No fee matches this student yet. Add the fees under Fee setup first.')]);
        }
        $bill = StudentFeeInvoice::query()->live()->where('student_id', $student->id)->where('billing_month', $month)->latest('id')->firstOrFail();
        if ($bill->balance > 0) {
            $notifier->send($application, 'fee_due', ['amount' => number_format($bill->balance), 'date' => $bill->due_date?->toDateString()]);
        }

        return back()->with('success', __('The challan is made.'));
    }
}
