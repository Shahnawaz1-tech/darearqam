<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\HostelResidency;
use App\Models\Student;
use App\Support\OwnStudents;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A student's own room, or the rooms of a parent's children. */
class MyHostelController extends Controller
{
    use ActsInMadrasa;

    public function index(Request $request, OwnStudents $own): Response
    {
        $stays = HostelResidency::query()->current()
            ->whereIn('student_id', $own->of($this->user($request))->select('id'))
            ->with(['student:id,name', 'hostel:id,name,warden_id', 'hostel.warden:id,name', 'room:id,name'])
            ->orderBy('joined_on')->get();

        return Inertia::render('my-hostel', [
            'stays' => $stays->map(fn (HostelResidency $stay): array => [
                'id' => $stay->id,
                'student' => (string) $stay->student?->name,
                'hostel' => (string) $stay->hostel?->name,
                'room' => (string) $stay->room?->name,
                'warden' => $stay->hostel?->warden?->name,
                'since' => substr($stay->joined_on, 0, 10),
            ]),
        ]);
    }
}
