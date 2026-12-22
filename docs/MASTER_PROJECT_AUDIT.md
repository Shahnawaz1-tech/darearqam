# Master Project Audit

Audit date: 22 December 2026. Branch: `shan_darearqam`, commit `1ca4bda`.

Related documents: [Feature matrix](FEATURE_COMPLETENESS_MATRIX.md), [Security and tenancy](SECURITY_AND_TENANCY_AUDIT.md), [UI and UX](UI_UX_AUDIT.md), [Roadmap](PRODUCTION_READINESS_ROADMAP.md).

## 1. Executive summary

Dare Arqam is a real, broad application, not a mock-up. Student records, manual admission, enrolment, classes, attendance entry, fees, Hifz logging, notices, documents and four role portals have working code behind them. Separation between madrasas held in every direct test.

**It is not ready for production.** The main reasons are:

1. **One critical security hole.** A newly registered user can take over an account in another madrasa.
2. **Several finished-looking features do not work.** The teacher dashboard goes blank when reloaded within 15 seconds. Every QR card tested was rejected. Offline setup returns an error for all four roles tested. Accountants cannot open fees.
3. **Important screens are missing.** There is no screen for exams or marks, and no way to create a branch, homework or a timetable.
4. **The safety net has holes.** 9 of 379 tests fail, static analysis reports 762 errors, and tests on SQLite hide at least one likely MySQL failure.
5. **SaaS functions are not built.** There are no plans, subscriptions, billing, provisioning or platform administration.

The architecture is sound enough to repair in place. A rewrite is not recommended.

## 2. What was checked

| Check | Result |
|---|---|
| TypeScript `tsc --noEmit` | Passed |
| Composer platform requirements | Passed |
| Route discovery | Passed, 212 routes |
| Tests (Pest, in-memory SQLite) | **368 passed, 9 failed, 2 skipped** of 379, with 1 warning |
| PHPStan level 7 | **Failed**, 762 errors, many of them missing type information |
| Pint | **Failed**, style issues |
| `vp check` | **Failed**, formatting in 82 files |
| Throwaway probes | Security and workflow findings reproduced as labelled |
| Fresh migration on SQLite | Passed |
| Disposable running copy with demo data | 49 page checks across owner, teacher, student and parent. The three roles were refused where expected, and every other page opened except `/offline/setup`, which returned 500 |

**Not checked:** MySQL or MariaDB, the live database and its migration state, a new production build, dependency advisories, real email, SMS or WhatsApp delivery, realtime, camera scanning, printers, physical phones, screen readers, load, backups and production hosting. The review copy used the existing files in `public/build`, which may differ slightly from the current source.

### Failing tests

| Tests | Likely cause |
|---|---|
| `ExamResultLockTest` (3) | No tenant set during test setup. The result lock is therefore untested |
| `ClassControllerTest` (3) | Session and department are now required, and the tests are out of date |
| `ClearCachesAuthorizationTest` (1) | A platform owner gets 403 because the route sits inside a madrasa role group |
| Admin dashboard checklist (1) | Expects a permission property that no longer exists |
| `UserManagementTest` pending admission link (1) | Wrong type in the test |

## 3. Confirmed broken functionality

| ID | Severity | Problem | Evidence and cause |
|---|---|---|---|
| BUG-01 | **High** | Teacher dashboard is blank on a second load within 15 seconds | Reproduced in a browser. The page caches Laravel collections (`Teacher/DashboardController.php:37`) while `config/cache.php` forbids restoring classes. Tests use an in-memory cache that never serialises, so they pass |
| BUG-02 | **High** | QR attendance rejects real cards | Reproduced: 20 of 20 failed. Cards use letters and digits, while the scanner accepts only hexadecimal and lowercases the code. A hexadecimal code worked |
| BUG-03 | **High** | Offline attendance is never saved | Reproduced: a valid record was rejected with "Student is no longer active in this class". The API route sets no madrasa. The existing test sets it by hand |
| BUG-04 | **High** | Offline setup page fails | Reproduced: 500 for owner, teacher, student and parent (`OfflineAccessController.php:25`) |
| BUG-05 | **High** | Accountants cannot use fees, and branches cannot be managed | Reproduced: 403. Access needs a branch, but no application code creates a branch or assigns one to a user. The branch admin role also has no assignment screen |
| BUG-06 | Medium | ID card verification fails | Reproduced: guests get 404, signed-in users get 500 because of a missing `View` import |
| BUG-07 | Medium | Archived students cannot be found or restored in the interface | Reproduced: the archived filter returns no archived student |
| BUG-08 | High on MySQL | Parent's child page requests `exams.name`, which does not exist | Column confirmed absent. SQLite hides the error. Failure on MySQL is expected but unverified |
| BUG-09 | Medium | Exams published by a teacher have no result summary | Reproduced. Report cards depend on the summary |
| BUG-10 | Medium | Exam marks reject subjects linked to a class only through the shared link table | Code review |
| BUG-11 | Medium | Syllabus reminders do not reach the notification centre | Code review. No madrasa id is stored, and teachers have no route to the centre |
| BUG-12 | Medium | Parent login details are not sent on admission | Code review |
| BUG-13 | Low | `MadrasaDemoSeeder` stops with a duplicate attendance error on SQLite | Reproduced. MySQL unverified |

## 4. Backend architecture

**Strengths:** clear Laravel structure, shared tenant context, policies for the main models, transactions for admissions and payments, services for attendance and accounts.

**Problems**
- Student, class and dashboard controllers carry too much logic.
- Hifz logging exists twice, about 100 lines each, with different results. Only the admin path sets a completion date. Resubmitting manzil can count the same para again.
- Subject and teacher links live in two places each (`subjects.class_id` and `class_subject`; `subjects.teacher_id` and `teacher_subject`), and different screens update different ones.
- Changing a subject can remove its links to other classes.
- Updating a student without subject ids clears their subjects. A section-only change does not update the enrolment.
- Unused code found by reference search: `EnsureTenantMembership`, `BelongsToMadrasa`, `MadrasaScope`, `BranchScope`, `RoleDashboardController`, `HomeworkSubmissionController`, `LeaveRequestController`, `ThreadReplyController`.
- `AdmissionApplicationListing` and `MadrasaRulesService` are used only by tests.

## 5. Database

- 64 migrations, 88 tables after a fresh SQLite migration.
- **Fresh and upgraded databases may differ.** Early migrations stop when a table does not exist yet, and a later one recreates tables with fewer rules. On a fresh database these are missing:

| Table | Missing on a fresh install |
|---|---|
| `students` | Unique admission number per madrasa |
| `student_fee_invoices` | Unique invoice number; indexes for madrasa, student and status |
| `student_fee_payments` | Unique receipt number; any lookup index |
| `student_sections` | Unique section name per class |
| `student_guardians` | Unique link; any lookup index |
| `student_exam_summaries` | Unique exam and student pair |

- An upgraded database has to be compared before adding these rules, because duplicates may already exist.
- Migration files dated 2027 run after anything created today on a fresh install, so new migrations need careful naming.
- Deleting a madrasa or student at database level can cascade into payments.
- There are two fee records, `fees` and `student_fee_invoices`. Creation, editing and payment keep them in step in the reviewed code. The overdue job marks invoices only.
- `madrasas`, `tenants` and `branches` overlap. A branch requires a `madrasa_id`, but no application screen creates one.

## 6. Module review

**Admissions and students.** Manual admission creates the student, guardians, enrolment and optional account. It needs a current session with an open window, and the form explains this. Public applications, review and approval have tables but no working route. One phone number per madrasa may block siblings; confirm the rule.

**Academics.** Sessions, classes, sections, subjects and syllabus have working screens. Promotion and transfer ignore the student's current status, and there is no transfer between branches.

**Exams.** Create, marks, publish, lock and report-card endpoints exist. No page uses them, so an administrator cannot run an exam from the interface.

**Attendance.** Manual student and staff attendance is the strongest daily workflow. Future dates are accepted, and deleting a record leaves no history. QR and offline attendance are broken.

**Notifications.** Attendance alert code exists. A provider failure is marked failed without retry, and messages are English only. Delivery is unverified.

**Fees.** Creating, collecting, discounting and reversing work at source level and have tests. Missing: class fee plans, monthly bulk invoices, protection from double submission, and a history of amount edits. This is fee management, not accounting.

**Hifz, Nazra and Dars.** Hifz logging and reports work, with the problems in section 4. Nazra is a flag plus basic lesson logging. Dars-e-Nizami has class names only; books, chapters, lessons and diary workflows do not exist.

**Portals.** Student and parent portals are readable. Homework, courses, timetable, resources and discussions show data that only seeders create. Several teacher dashboard buttons do nothing.

**Documents.** Certificates, vouchers, receipts and printable pages exist. Student ID and result PDFs convert text to ASCII, so **Urdu names are lost**, and one contains a fixed madrasa name. Certificates cannot be revoked.

## 7. Performance

- The admin dashboard runs about 30 queries and sends the full member list (code review).
- On the disposable copy most pages took 1.5 to 3 seconds and the ID card page took 8.5 seconds. This was PHP's development server with debugging on, so use the figures for comparison only.
- Hifz reports query per student, and use `substr(date, ...)`, which prevents index use.
- Fee lists calculate paid amounts per invoice, and exports have no limit.
- Google Fonts are loaded through a blocking stylesheet from another site.

## 8. Deployment readiness

- CI runs on PHP 8.5 while the project is pinned to PHP 8.4. It has no MySQL job and no browser tests.
- CI is expected to fail at the current state, because its local equivalents fail.
- The existing build in `public/build` contains a private network address for realtime. Rebuild with production settings before release.
- `.env.example` leaves session encryption off and uses SQLite.
- Queue, scheduler, backup, restore, monitoring and rollback have not been rehearsed.

## 9. Components worth reusing

`TenantContext`, `StudentAccess`, `AttendanceService`, `SafeCsv`, the private file controllers, the invoice and payment models, `components/ui`, `admin-page-header`, `stat-card`, `empty-state`, the shared admission form and the mobile layout.

## 10. Older documents

The older audit files remain useful as history, but parts are outdated: the test suite does run, there are 64 migrations and 212 routes, and QR and offline attendance should no longer be described as functional.

## 11. Decisions needed from the owner

1. Should teachers create or edit student and parent accounts?
2. Can anyone create a madrasa, or does a platform admin approve it?
3. Does a class or student with no branch belong to everyone, or to nobody?
4. Should an accountant cover the whole madrasa or one branch?
5. Can siblings share a guardian's phone number?
6. What are the Nazra and Dars-e-Nizami rules?
7. Will future isolation be per madrasa or per branch?
