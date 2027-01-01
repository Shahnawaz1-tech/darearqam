<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\StudentPlacements;
use App\Services\Academics\TeacherAssignments;
use App\Services\StudentPlacementCapacity;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Local-only classroom fixtures for the existing Dar-e-Arqam Madrasa. */
class ClassroomDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Classroom demo data is available only locally or in tests.');
        }

        $password = env('CLASSROOM_DEMO_PASSWORD');
        if (! is_string($password) || strlen($password) < 14) {
            throw new RuntimeException('Set CLASSROOM_DEMO_PASSWORD to at least 14 characters for new demo accounts.');
        }

        $tenant = Tenant::query()->where('name', 'Dar-e-Arqam  Madrasa')->sole();
        app(TenantContext::class)->initialize(Tenant::whereKey($tenant->id)->get(), $tenant);
        $owner = $tenant->users()->wherePivot('role', Tenant::ROLE_OWNER)->firstOrFail();
        $session = AcademicSession::query()->current()->firstOrFail();
        $classes = MadrasaClass::query()->where('is_active', true)
            ->where('academic_session_id', $session->id)->orderBy('sort_order')->orderBy('id')->get();
        if ($classes->isEmpty()) {
            throw new RuntimeException('The current session needs active classes first.');
        }

        $connection = DB::connection((new Student)->getConnectionName());
        $connection->transaction(function () use ($tenant, $owner, $session, $classes, $password): void {
            $teacherNames = ['Muhammad Haroon', 'Abdul Rehman', 'Qari Bilal Ahmed', 'Mufti Hamza Ali', 'Muhammad Salman', 'Qari Yusuf Khan', 'Maulana Umar Farooq', 'Muhammad Ibrahim', 'Qari Zubair Hassan', 'Maulana Saad Ahmed'];
            $teachers = [];
            foreach ($teacherNames as $i => $name) {
                $teachers[] = $this->account($tenant, sprintf('classroom-%d-teacher-%02d@example.test', $tenant->id, $i + 1), $name, Tenant::ROLE_STAFF, $password);
            }

            $firstNames = ['Ahmad', 'Muhammad', 'Abdullah', 'Bilal', 'Zaid', 'Hamza', 'Yusuf', 'Talha', 'Usman', 'Sufyan'];
            $lastNames = ['Khan', 'Ahmed', 'Ali', 'Hussain', 'Farooq', 'Malik', 'Iqbal', 'Shah', 'Rehman', 'Siddiqui'];
            foreach ($classes as $index => $class) {
                if ($class->class_teacher_id === null) {
                    $class->update(['class_teacher_id' => $teachers[$index % count($teachers)]->id]);
                }
                app(TeacherAssignments::class)->sync($class, $owner);

                $count = Student::query()->where('class_id', $class->id)->where('status', 'active')->count();
                for ($number = 1; $count < 10; $number++) {
                    $code = sprintf('CLS-%d-%02d', $class->id, $number);
                    if (Student::withTrashed()->where('admission_number', $code)->exists()) {
                        continue;
                    }
                    $name = $firstNames[($number - 1) % 10].' '.$lastNames[($index + $number - 1) % 10];
                    $father = ['Muhammad', 'Abdul', 'Muhammad', 'Khalid', 'Imran', 'Rashid', 'Nadeem', 'Farooq', 'Javed', 'Tariq'][($number - 1) % 10].' '.$lastNames[($index + $number - 1) % 10];
                    $email = sprintf('classroom-%d-parent-%d-%02d@example.test', $tenant->id, $class->id, $number);
                    $parent = $this->account($tenant, $email, $father, Tenant::ROLE_PARENT, $password);
                    $student = Student::create([
                        'name' => $name, 'father_name' => $father, 'guardian_name' => $father,
                        'guardian_relationship' => 'father', 'guardian_email' => $email,
                        'admission_number' => $code, 'roll_number' => $code, 'is_demo' => true,
                        'branch_id' => $class->branch_id, 'status' => 'active',
                        'admission_date' => today()->toDateString(), 'gender' => 'male',
                    ]);
                    $section = app(StudentPlacementCapacity::class)->takePlace($class->id, null, $class->branch_id, $student->id);
                    app(StudentPlacements::class)->place($student, $session, $class->id, $section, 'enrolled', $owner);
                    StudentGuardian::create([
                        'student_id' => $student->id, 'user_id' => $parent->id, 'name' => $father,
                        'relationship' => 'father', 'email' => $email, 'is_primary' => true,
                    ]);
                    $count++;
                }
            }

            // Give any remaining teachers a class to teach without replacing existing class leads.
            foreach ($teachers as $index => $teacher) {
                if ($index >= $classes->count()) {
                    $class = $classes[$index % $classes->count()];
                    app(TeacherAssignments::class)->addExtraTeacher($class, $teacher->id);
                    app(TeacherAssignments::class)->sync($class, $owner);
                }
            }
        });

        $this->command?->info('Classroom fixtures ready. Existing student and account records were preserved.');
    }

    private function account(Tenant $tenant, string $email, string $name, string $role, string $password): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => $password]);
        if ($user->wasRecentlyCreated) {
            $user->forceFill(['email_verified_at' => now(), 'is_active' => true, 'is_parent_account' => $role === Tenant::ROLE_PARENT])->save();
            $tenant->users()->attach($user->id, ['role' => $role]);
        } elseif (! $tenant->users()->whereKey($user->id)->wherePivot('role', $role)->exists()) {
            throw new RuntimeException('A demo email is already used by another account.');
        }

        return $user;
    }
}
