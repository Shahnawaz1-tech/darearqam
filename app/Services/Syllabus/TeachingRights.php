<?php

namespace App\Services\Syllabus;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\SubjectTeachers;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * Who teaches a track, from the timetable, the subject, the section and the
 * class. The same answer decides who may record it and whose name is shown.
 */
class TeachingRights
{
    public function __construct(private readonly SubjectTeachers $subjects, private readonly TenantContext $context) {}

    /**
     * The teachers who may record each track, the likeliest first. Where nobody
     * is named for the subject it is the section or class teacher, else anyone
     * who may open the class.
     *
     * @param  Collection<string, Track>  $tracks
     * @return array<string, list<int>>
     */
    public function teachers(Collection $tracks): array
    {
        return $this->subjects->of($tracks->map(fn (Track $track): array => [
            'class' => $track->assignment->class,
            'section' => $track->section,
            'subject' => $track->assignment->subject,
        ]));
    }

    /**
     * The section and class teacher read every subject of their class.
     *
     * @return list<int>
     */
    public function leads(Track $track): array
    {
        return $this->subjects->leads($track->assignment->class, $track->section);
    }

    /** The role in the open madrasa. */
    public function role(User $user): ?string
    {
        $tenantId = $this->context->current()?->getKey();

        return $tenantId === null ? null : PlatformDatabase::table('tenant_user')
            ->where('tenant_id', $tenantId)->where('user_id', $user->id)->whereNull('suspended_at')->value('role');
    }

    public function isTeacher(User $user): bool
    {
        return in_array($this->role($user), [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true);
    }
}
