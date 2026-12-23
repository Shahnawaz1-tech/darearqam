<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\Hostel;
use App\Models\HostelResidency;
use App\Models\HostelRollCall;
use App\Models\HostelRoom;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\User;
use App\Services\HostelStays;
use App\Support\HostelAccess;
use App\Support\StaffAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Darul Iqama: the hostels, their rooms, and who lives where. */
class HostelController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly HostelAccess $access, private readonly HostelStays $stays) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        abort_unless($this->access->canOpenAny($user), 403);
        $canManage = $this->access->canManage($user);
        $hostels = $this->access->hostels($user)->with(['branch:id,name', 'warden:id,name'])
            ->withCount(['rooms', 'residencies as residents_count' => fn (Builder $query) => $query->whereNull('left_on')])
            ->withSum('rooms as beds_sum', 'beds')
            ->orderByDesc('is_active')->orderBy('name')->get();
        $tonight = HostelRollCall::query()->whereIn('hostel_id', $hostels->modelKeys())
            ->whereDate('night', $this->today()->toDateString())->get(['hostel_id', 'status'])->groupBy('hostel_id');

        return Inertia::render('hostel/index', [
            'hostels' => $hostels->map(fn (Hostel $hostel): array => [
                ...$this->summary($hostel, $user),
                'rooms' => (int) $hostel->getAttribute('rooms_count'),
                'beds' => (int) $hostel->getAttribute('beds_sum'),
                'residents' => (int) $hostel->getAttribute('residents_count'),
                'marked' => $tonight->get($hostel->id)?->count() ?? 0,
                'missing' => $tonight->get($hostel->id)?->where('status', 'missing')->count() ?? 0,
            ]),
            'canManage' => $canManage,
            'branches' => $this->access->branches($user),
            'staff' => $canManage ? StaffAccounts::options($this->access->limit($user)) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeManage($user);
        Hostel::create($this->hostelData($request, $user));

        return back()->with('success', __('Hostel saved.'));
    }

    public function update(Request $request, Hostel $hostel): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeManage($user, $hostel);
        $data = $this->hostelData($request, $user, $hostel);
        $lived = $hostel->residencies()->whereNull('left_on')->exists();
        if ($lived && ($data['gender'] !== $hostel->gender || $data['branch_id'] !== $hostel->branch_id)) {
            throw ValidationException::withMessages(['gender' => __('Students live here, so who it is for cannot change.')]);
        }
        if ($lived && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => __('Students live here. End their stays before closing the hostel.')]);
        }
        $hostel->update($data);

        return back()->with('success', __('Hostel saved.'));
    }

    public function destroy(Request $request, Hostel $hostel): RedirectResponse
    {
        $this->access->authorizeManage($this->user($request), $hostel);
        if ($hostel->residencies()->exists() || HostelRollCall::query()->where('hostel_id', $hostel->id)->exists()) {
            throw ValidationException::withMessages(['message' => __('This hostel has history, so it cannot be deleted. Close it instead.')]);
        }
        $hostel->rooms()->get()->each->delete();
        $hostel->delete();

        return to_route('hostel.index')->with('success', __('Hostel deleted.'));
    }

    public function show(Request $request, Hostel $hostel): Response
    {
        $user = $this->user($request);
        $this->access->authorizeOpen($user, $hostel);
        $search = $this->text($request, 'search');
        $manages = $this->access->manages($user, $hostel);
        $matches = fn (Builder $query) => $query->where(fn (Builder $student) => $student
            ->where('name', 'like', $this->like($search))
            ->orWhere('admission_number', 'like', $this->like($search))
            ->orWhere('roll_number', 'like', $this->like($search)));
        $current = HostelResidency::query()->current()->where('hostel_id', $hostel->id)
            ->with(['student.class:id,name'])
            ->when($search !== '', fn (Builder $query) => $query->whereHas('student', $matches))
            ->orderBy('joined_on')->orderBy('id')->get()->groupBy('room_id');
        $occupied = HostelResidency::query()->current()->where('hostel_id', $hostel->id)
            ->selectRaw('room_id, count(*) as total')->groupBy('room_id')->pluck('total', 'room_id');

        return Inertia::render('hostel/show', [
            'hostel' => $this->summary($hostel, $user),
            'rooms' => $hostel->rooms()->orderBy('name')->get()->map(fn (HostelRoom $room): array => [
                'id' => $room->id,
                'name' => $room->name,
                'beds' => $room->beds,
                'taken' => (int) ($occupied[$room->id] ?? 0),
                'residents' => ($current->get($room->id) ?? collect())->map(fn (HostelResidency $stay): array => [
                    'id' => $stay->id,
                    'joinedOn' => substr($stay->joined_on, 0, 10),
                    'student' => $this->studentLine($stay->student, $hostel),
                ])->values(),
            ]),
            'past' => HostelResidency::query()->where('hostel_id', $hostel->id)->whereNotNull('left_on')
                ->with(['student:id,name,admission_number', 'room:id,name'])
                ->when($search !== '', fn (Builder $query) => $query->whereHas('student', $matches))
                ->latest('left_on')->latest('id')->paginate(15, ['*'], 'past_page')->withQueryString()
                ->through(fn (HostelResidency $stay): array => [
                    'id' => $stay->id,
                    'name' => (string) $stay->student?->name,
                    'room' => (string) $stay->room?->name,
                    'joinedOn' => substr($stay->joined_on, 0, 10),
                    'leftOn' => substr((string) $stay->left_on, 0, 10),
                    'reason' => $stay->left_reason,
                ]),
            'filters' => ['search' => $search],
            'canManage' => $manages,
            'classes' => $manages ? $this->classes($hostel, $user) : [],
            'students' => Inertia::optional(fn (): array => $manages ? $this->candidates($hostel, $user, $request->integer('for_class')) : []),
            'today' => $this->today()->toDateString(),
        ]);
    }

    public function storeRoom(Request $request, Hostel $hostel): RedirectResponse
    {
        $this->access->authorizeManage($this->user($request), $hostel);
        $hostel->rooms()->save(new HostelRoom($this->roomData($request, $hostel)));

        return back()->with('success', __('Room saved.'));
    }

    public function updateRoom(Request $request, HostelRoom $room): RedirectResponse
    {
        $hostel = $room->hostel()->firstOrFail();
        $this->access->authorizeManage($this->user($request), $hostel);
        $data = $this->roomData($request, $hostel, $room);
        if ($data['beds'] < $room->residencies()->whereNull('left_on')->count()) {
            throw ValidationException::withMessages(['beds' => __('More students live in this room than that.')]);
        }
        $room->update($data);

        return back()->with('success', __('Room saved.'));
    }

    public function destroyRoom(Request $request, HostelRoom $room): RedirectResponse
    {
        $this->access->authorizeManage($this->user($request), $room->hostel()->firstOrFail());
        if ($room->residencies()->exists()) {
            throw ValidationException::withMessages(['message' => __('Students have lived in this room, so it cannot be deleted. Set its beds to 0 instead.')]);
        }
        $room->delete();

        return back()->with('success', __('Room deleted.'));
    }

    public function place(Request $request, Hostel $hostel): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeManage($user, $hostel);
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'room_id' => ['required', 'integer', Rule::exists('hostel_rooms', 'id')->where('hostel_id', $hostel->id)],
            'joined_on' => $this->dayRule(),
        ]);
        // Only a student this person may see.
        $student = $this->eligible($hostel, $user)->whereKey($data['student_id'])->first();
        if ($student === null) {
            throw ValidationException::withMessages(['student_id' => __('Choose a student who can live in this hostel.')]);
        }
        $this->stays->place($student, HostelRoom::query()->findOrFail((int) $data['room_id']), $data['joined_on'], $user);

        return back()->with('success', __('Bed given.'));
    }

    public function move(Request $request, HostelResidency $residency): RedirectResponse
    {
        $user = $this->user($request);
        $hostel = $residency->hostel()->firstOrFail();
        $this->access->authorizeOpen($user, $hostel);
        $data = $request->validate([
            'room_id' => ['required', 'integer', Rule::exists('hostel_rooms', 'id')->where('hostel_id', $hostel->id)],
            'day' => $this->dayRule(),
        ]);
        $this->stays->move($residency, HostelRoom::query()->findOrFail((int) $data['room_id']), $data['day'], $user);

        return back()->with('success', __('Student moved.'));
    }

    public function leave(Request $request, HostelResidency $residency): RedirectResponse
    {
        $user = $this->user($request);
        $this->access->authorizeManage($user, $residency->hostel()->firstOrFail());
        $data = $request->validate([
            'left_on' => $this->dayRule(),
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $this->stays->leave($residency, $data['left_on'], $data['reason'] ?? null, $user);

        return back()->with('success', __('Stay ended.'));
    }

    /** @return array<string, mixed> */
    private function summary(Hostel $hostel, User $user): array
    {
        return [
            'id' => $hostel->id,
            'name' => $hostel->name,
            'gender' => $hostel->gender,
            'branchId' => $hostel->branch_id,
            'branch' => $hostel->branch?->name,
            'wardenId' => $hostel->warden_id,
            'warden' => $hostel->warden?->name,
            'isActive' => $hostel->is_active,
            'canManage' => $this->access->manages($user, $hostel),
        ];
    }

    /** @return array<string, mixed> */
    private function studentLine(?Student $student, Hostel $hostel): array
    {
        $problems = [];
        if ($student === null || $student->trashed() || $student->status !== 'active') {
            $problems[] = 'left';
        }
        if ($student !== null && $hostel->branch_id !== null && (int) $student->branch_id !== $hostel->branch_id) {
            $problems[] = 'branch';
        }

        return [
            'id' => $student?->id,
            'name' => (string) $student?->name,
            'number' => $student->admission_number ?? $student?->roll_number,
            'class' => $student?->class?->name,
            'problems' => $problems,
        ];
    }

    /**
     * Students who can be given a bed here: active, of the right gender and
     * branch, within what this person sees, and not living anywhere now.
     *
     * @return Builder<Student>
     */
    private function eligible(Hostel $hostel, User $user): Builder
    {
        $limit = $this->access->limit($user);

        return Student::query()->where('status', 'active')->where('gender', $hostel->gender)
            ->when($hostel->branch_id !== null, fn (Builder $query) => $query->where('branch_id', $hostel->branch_id))
            ->when($limit !== null, fn (Builder $query) => $query->where('branch_id', $limit))
            ->whereDoesntHave('hostelStays', fn (Builder $query) => $query->whereNull('left_on'));
    }

    /** @return list<array{id: int, name: string, number: string|null, hasParent: bool}> */
    private function candidates(Hostel $hostel, User $user, int $classId): array
    {
        return array_values($this->eligible($hostel, $user)->where('class_id', $classId)->orderBy('name')
            ->get(['id', 'name', 'admission_number'])
            ->map(fn (Student $student): array => [
                'id' => (int) $student->id,
                'name' => (string) $student->name,
                'number' => $student->admission_number,
                'hasParent' => false,
            ])->all());
    }

    /** @return list<array{id: int, name: string}> */
    private function classes(Hostel $hostel, User $user): array
    {
        $branchId = $hostel->branch_id ?? $this->access->limit($user);

        return array_values(MadrasaClass::query()->where('is_active', true)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (MadrasaClass $class): array => ['id' => (int) $class->id, 'name' => (string) $class->name])->all());
    }

    /** @return array{name: string, gender: string, branch_id: int|null, warden_id: int|null, is_active: bool} */
    private function hostelData(Request $request, User $user, ?Hostel $existing = null): array
    {
        $tenantId = $this->tenant()->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('hostels', 'name')->where('tenant_id', $tenantId)->ignore($existing?->id)],
            'gender' => ['required', Rule::in(Hostel::GENDERS)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'warden_id' => ['nullable', 'integer'],
            'is_active' => ['boolean'],
        ]);
        // A person limited to a branch cannot put a hostel elsewhere.
        $branchId = $this->access->limit($user) ?? (isset($data['branch_id']) ? (int) $data['branch_id'] : null);
        $wardenId = isset($data['warden_id']) ? (int) $data['warden_id'] : null;
        if ($wardenId !== null && $wardenId !== $existing?->warden_id
            && ! collect(StaffAccounts::options($this->access->limit($user)))->contains('id', $wardenId)) {
            throw ValidationException::withMessages(['warden_id' => __('This account is not one of your staff.')]);
        }

        return [
            'name' => $data['name'],
            'gender' => $data['gender'],
            'branch_id' => $branchId,
            'warden_id' => $wardenId,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /** @return array{name: string, beds: int} */
    private function roomData(Request $request, Hostel $hostel, ?HostelRoom $existing = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('hostel_rooms', 'name')->where('hostel_id', $hostel->id)->ignore($existing?->id)],
            'beds' => ['required', 'integer', 'min:0', 'max:200'],
        ]);

        return ['name' => $data['name'], 'beds' => (int) $data['beds']];
    }

    /** @return list<mixed> A day that has come: never in the future. */
    private function dayRule(): array
    {
        return ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->today()->toDateString()];
    }
}
