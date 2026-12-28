<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Services\NotificationInbox;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The notifications of the person who is signed in, whatever they do in the madrasa. */
class NotificationInboxController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly NotificationInbox $inbox) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $category = $this->text($request, 'category', 20);
        $category = in_array($category, NotificationInbox::CATEGORIES, true) ? $category : '';
        $only = $this->text($request, 'show', 10) === 'unread' ? 'unread' : '';
        $known = array_diff(NotificationInbox::CATEGORIES, ['other']);

        return Inertia::render('notifications/index', [
            'items' => $this->inbox->stored($user)
                ->when($only !== '', fn (Builder $query) => $query->whereNull('read_at'))
                ->when($category !== '', fn (Builder $query) => $category === 'other'
                    ? $query->where(fn (Builder $other) => $other->whereNotIn('data->category', $known)->orWhereNull('data->category'))
                    : $query->where('data->category', $category))
                ->latest()->paginate(20)->withQueryString()->through($this->inbox->present(...)),
            // The bell counts them too, so the page shows them above the rest.
            'notices' => $request->integer('page', 1) === 1 && in_array($category, ['', 'notices'], true) ? $this->inbox->newNotices($user) : [],
            'unread' => $this->inbox->unread($user),
            'categories' => NotificationInbox::CATEGORIES,
            'filters' => ['category' => $category, 'show' => $only],
        ]);
    }

    /** For the bell. */
    public function recent(Request $request): JsonResponse
    {
        $items = $this->inbox->latest($user = $this->user($request));

        return response()->json(['notifications' => $items, 'unread_count' => $this->inbox->unread($user), 'timestamp' => now()->toISOString()]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $this->inbox->read($user = $this->user($request), $id);

        return $this->counted($this->inbox->unread($user));
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->inbox->readAll($user = $this->user($request));

        return $this->counted($this->inbox->unread($user));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->inbox->remove($user = $this->user($request), $id);

        return $this->counted($this->inbox->unread($user));
    }

    private function counted(int $unread): JsonResponse
    {
        return response()->json(['success' => true, 'unread_count' => $unread]);
    }
}
