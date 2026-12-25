<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Student;
use App\Services\ResultCardPrinter;
use Illuminate\Http\Response;

class StudentDocumentController extends Controller
{
    /**
     * The student's own result card, printed from the browser so that Urdu
     * names are kept.
     */
    public function result(Exam $exam, ResultCardPrinter $printer): Response
    {
        return $printer->cards($exam, [$this->student()]);
    }

    private function student(): Student
    {
        $student = Student::query()->where('user_id', auth()->id())->first();
        abort_unless($student !== null, 403);

        return $student;
    }
}
