<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Support\ClassAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What the madrasa has announced, in full, for a teacher to read. */
class NoticeController extends Controller
{
    use ActsInMadrasa;

    public function __invoke(Request $request, ClassAccess $access): Response
    {
        $newSince = $this->today()->subDays(7);

        return Inertia::render('teacher/notices', [
            'notices' => Notice::query()->forTeacher($access->query($this->user($request))->pluck('classes.id'))
                ->paginate(15)->withQueryString()->through(fn (Notice $notice): array => [
                    'id' => $notice->id,
                    'title' => $notice->title,
                    'body' => $notice->body,
                    'date' => $notice->published_at?->toDateString(),
                    'isNew' => $notice->published_at !== null && $notice->published_at->gte($newSince),
                ]),
        ]);
    }
}
