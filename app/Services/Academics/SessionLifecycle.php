<?php

namespace App\Services\Academics;

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Upcoming, active, completed, archived. One session at most is the current
 * one. Closing or archiving never deletes anything.
 */
class SessionLifecycle
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TeacherAssignments $teachers,
        private readonly AcademicLog $log,
    ) {}

    /**
     * Places in a session that nobody has decided about yet. Old records know
     * their session only by its name.
     *
     * @return Builder<StudentEnrollment>
     */
    public function openPlaces(AcademicSession $session): Builder
    {
        return StudentEnrollment::query()->active()->whereHas('student')
            ->where(fn (Builder $query) => $query->where('academic_session_id', $session->id)
                ->orWhere(fn (Builder $old) => $old->whereNull('academic_session_id')->where('academic_year', $session->name)));
    }

    /** Only one form at a time may decide which session is the current one. */
    public function lock(): void
    {
        $tenantId = $this->context->current()?->getKey();
        abort_unless($tenantId !== null, 403);

        PlatformDatabase::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
    }

    public function makeCurrent(AcademicSession $session, User $by): void
    {
        DB::transaction(function () use ($session, $by): void {
            $this->lock();
            $session->refresh();
            if ($session->closed_at !== null || $session->archived_at !== null) {
                $this->fail('session', __('This session is closed. Reopen it first.'));
            }
            if (! $session->is_active) {
                $this->fail('session', __('The current academic session must be active.'));
            }
            AcademicSession::query()->whereKeyNot($session->id)->where('is_current', true)->update(['is_current' => false]);
            $session->update(['is_current' => true]);
            $this->log->record('made_current', $session, $by);
        });
    }

    /**
     * Closes a session in which every student has been promoted, kept back,
     * finished or withdrawn.
     */
    public function close(AcademicSession $session, User $by, ?int $nextId = null, bool $archiveClasses = false): void
    {
        DB::transaction(function () use ($session, $by, $nextId, $archiveClasses): void {
            $this->lock();
            $session->refresh();
            if ($session->closed_at !== null || $session->archived_at !== null) {
                $this->fail('session', __('This session is already closed.'));
            }
            $open = $this->openPlaces($session)->count();
            if ($open > 0) {
                $this->fail('session', __(':count students still have a place in this session. Promote them, keep them back, or record that they finished or left.', ['count' => $open]));
            }

            $next = null;
            if ($nextId !== null) {
                $next = AcademicSession::query()->whereKeyNot($session->id)->active()->whereNull('closed_at')->whereNull('archived_at')->find($nextId);
                if ($next === null) {
                    $this->fail('next_session_id', __('Choose another active session as the next one.'));
                }
            }

            $now = now()->startOfSecond();
            $wasCurrent = $session->is_current;
            $session->forceFill(['closed_at' => $now, 'closed_by' => $by->id, 'is_active' => false, 'is_current' => false])->save();
            if ($next !== null) {
                AcademicSession::query()->whereKeyNot($next->id)->where('is_current', true)->update(['is_current' => false]);
                $next->update(['is_current' => true]);
            }

            $classes = $archiveClasses ? $this->ownClasses($session)->where('is_active', true)->get() : collect();
            foreach ($classes as $class) {
                // The same moment as the closing, so reopening knows which classes it put away.
                $class->forceFill(['is_active' => false, 'archived_at' => $now])->save();
                $this->teachers->sync($class, $by);
            }

            $this->log->record('closed', $session, $by, ['classes_archived' => $classes->count(), 'next' => $next?->name, 'was_current' => $wasCurrent]);
        });
    }

    public function reopen(AcademicSession $session, User $by): void
    {
        DB::transaction(function () use ($session, $by): void {
            $this->lock();
            $session->refresh();
            if ($session->archived_at !== null) {
                $this->fail('session', __('Take this session out of the archive first.'));
            }
            if ($session->closed_at === null) {
                $this->fail('session', __('This session is not closed.'));
            }

            $classes = $this->ownClasses($session)->where('is_active', false)->where('archived_at', $session->closed_at)->get();
            foreach ($classes as $class) {
                $class->forceFill(['is_active' => true])->save();
                $this->teachers->sync($class, $by);
            }
            $session->forceFill(['closed_at' => null, 'closed_by' => null, 'is_active' => true])->save();
            $this->log->record('reopened', $session, $by, ['classes_restored' => $classes->count()]);
        });
    }

    public function archive(AcademicSession $session, User $by): void
    {
        DB::transaction(function () use ($session, $by): void {
            $this->lock();
            $session->refresh();
            if ($session->archived_at !== null) {
                return;
            }
            if ($session->closed_at === null) {
                $this->fail('session', __('Close the session before you archive it.'));
            }
            $session->forceFill(['archived_at' => now()])->save();
            $this->log->record('archived', $session, $by);
        });
    }

    public function restore(AcademicSession $session, User $by): void
    {
        DB::transaction(function () use ($session, $by): void {
            $this->lock();
            $session->refresh();
            if ($session->archived_at === null) {
                return;
            }
            $session->forceFill(['archived_at' => null])->save();
            $this->log->record('restored', $session, $by);
        });
    }

    /**
     * Classes made for this session. One that also serves another open session
     * is still needed there.
     *
     * @return Builder<MadrasaClass>
     */
    private function ownClasses(AcademicSession $session): Builder
    {
        return MadrasaClass::query()->where('academic_session_id', $session->id)
            ->whereDoesntHave('academicSessions', fn (Builder $other) => $other->whereKeyNot($session->id)->whereNull('academic_sessions.closed_at'));
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
