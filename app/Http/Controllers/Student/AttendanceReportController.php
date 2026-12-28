<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Attendance\AsksForPeriod;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use App\Services\Attendance\ParentReports;
use App\Support\PdfWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The own attendance report of a student, for printing or as a file. */
class AttendanceReportController extends Controller
{
    use AsksForPeriod;

    public function __invoke(Request $request, ParentReports $reports): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $student = Student::query()->where('user_id', $user->id)->where('status', 'active')->firstOrFail();
        $student->load(['class:id,name,tenant_id', 'section:id,name,tenant_id']);
        $period = $this->period($request, $reports);

        return $request->input('format') === 'pdf'
            ? PdfWriter::answer($reports->file($student, $period), ParentReports::fileName($student, $period))
            : $reports->print(collect([$student]), $period);
    }
}
