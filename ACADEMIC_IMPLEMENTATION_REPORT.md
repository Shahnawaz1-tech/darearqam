# Academic module: implementation report

Date: 2026-12-24. Nothing is committed. **The academic and student pages need the new migration.** The configured database has it since it was reset on 2026-12-24 at 20:06 (not by this work); a database restored from an older backup needs `php artisan migrate`.

## Features
- **Overview** (`/admin/academics`): numbers from the records for the chosen session, department and branch, places used, and what needs attention.
- **Sessions**: code, dates, admission dates, one current session, close (refused while students still have a place), reopen, archive, copy of classes with sections, subjects and teachers, change history.
- **Departments, classes, sections, subjects**: forms, detail pages, filters, archive and restore, capacity rules, subjects shared by several classes, compulsory or optional, weekly periods.
- **Teachers**: class, section, assistant and subject roles, history and workload of the current session. Class access follows the role.
- **Enrollment**: in a class, admission pending, without a class, history; first place, change of section, change of class, leaving.
- **Promotion**: nothing is preselected. Decide, check the plan, tick the confirmation, carry out, see the result. A second submit changes nothing.
- **Reports**: on screen, as CSV and as a print page (PDF through the browser's print window). There is no XLSX export: the project has no library for it.
- **Languages**: English, Urdu and Arabic.
- **Live updates**: pages refresh after each action. They do not update by themselves when somebody else changes something.

## Database
One additive migration: `database/migrations/2028_01_01_000001_extend_academic_management.php`.
- New tables: `teacher_assignments`, student placement history and academic activity; new columns on existing tables.
- Teachers who already hold a role are recorded with an **unknown** start date, not an invented one, and get missing class access.
- Active enrollments without a section get the student's section. Closed enrollments are not touched.
- Rolling back removes what the migration added, including history recorded since.

## Security
- Madrasa and branch come from the signed-in user, never from the browser. Every related id is checked on the server.
- Setup is for owner and admin. A branch admin reads the own branch and manages places of its students.
- Bulk actions check every student. Policies, Form Requests and transactions are used. Records are archived, not deleted, when they have history.

## Files
- Controllers: `AcademicReport`, `Department`, `Enrollment`, `Promotion`, `TeacherAssignment` (new); `AcademicSession`, `Class`, `StudentSection`, `Subject` (extended); small changes in `Student`, `StudentEnrollment`, `Staff`, `UserManagement`, `AdmissionSettings`.
- `app/Services/Academics/`, `app/Http/Requests/Admin/Academics/`, `DepartmentPolicy`, models `AcademicActivity`, `StudentPlacement`, `TeacherAssignment`.
- `resources/js/pages/admin/`, `resources/js/components/academics/`, navigation, locale files, `lang/ur*`, `lang/ar*`, `routes/web.php`.
- `tests/Feature/Academics/`, `tests/Feature/Database/AcademicUpgradeTest.php`, `tests/Pest.php`, `MenuLinksTest`.

The full list is in `git status`.

## Before going live
1. Back up the database, then run `php artisan migrate`.
2. Build the frontend with `npm run build`.
3. Do the manual checks in `ACADEMIC_TEST_REPORT.md`.
