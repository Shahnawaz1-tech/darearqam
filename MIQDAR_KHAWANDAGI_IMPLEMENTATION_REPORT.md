# Miqdar-e-Khawandagi — implementation report

Date: 24 December 2026. Branch: `shan_darearqam`. Nothing is committed yet.
Read with [the audit](MIQDAR_KHAWANDAGI_AUDIT.md) and [the test report](MIQDAR_KHAWANDAGI_TEST_REPORT.md).

## Before it can be used

1. **The migration was run on `darearqam_db`** on 24 December 2026, after a backup in `storage/app/backups` (`darearqam_db-before-miqdar-*.sql`). Every older table has the same rows as before. On another server: back up, then run `artisan migrate` with PHP 8.4 (plain `php` in PowerShell is 8.3 on this computer, which cannot start the project).
2. The scheduler and the queue worker must run, or no alerts go out.
3. WhatsApp needs an approved template named in `WHATSAPP_SYLLABUS_TEMPLATE`. Without it alerts stay in the app, and a chosen message is logged as "not sent".

Where to find it: **Academics → Miqdar-e-Khawandagi**, for the office and for teachers.

## What was built

| Requirement | What there is |
|---|---|
| Syllabus builder | Units, topics and subtopics with order, dates, periods, measure, quantity, first number, prerequisite and objectives. Add, edit, reorder, take out of use, archive. "Add numbered topics" makes Para 1–30 in one step; dates can be spread over the teaching days |
| Versions | A published outline is locked, except its dates. A revision is a copy; publishing it moves the classes to it. Old versions and old lessons stay as they were |
| Templates | Hifz, Nazra, Tajweed and Dars-e-Nizami, the madrasa's own programs and units, and any syllabus saved as a template |
| Shared syllabus | One syllabus for many classes. Sections can keep their own progress |
| Daily entry | Class → topic → from/to or how much of the lesson → save. Works on a phone. Refuses overlaps, amounts beyond the topic, future days and days outside the session |
| Corrections | A teacher corrects or cancels own entries for a set number of days, the office always, with a reason. What stood there before is kept |
| Figures | Completed, remaining, percent, current and next topic, worked out from the entries each time; nothing is stored. Revision counts only if the syllabus says so |
| Planner | Day and week, overdue lessons, fill the week, move, "not held" with a reason. A plan becomes taught only through an entry |
| Dashboard and views | Overview, by class, by subject, one class in detail, teaching history, planned against actual with a chart |
| Teaching days | Timetable first, else working days, without holidays |
| Expected finish | From the pace of the last eight weeks, always marked as an estimate; none with fewer than three teaching days |
| Reports | Thirteen: completion, class, section, subject, teacher, session, daily, weekly, monthly, remaining, delayed, Hifz, Nazra. Each on screen, as a print and as a CSV for Excel |
| Alerts | Six kinds, each can be switched off: tomorrow's lessons, reminder, lesson not recorded, behind plan, target near, completed. In the app, and by WhatsApp or SMS if set up. "Sent" means only that the provider accepted it; the app never says "delivered" |
| Languages | English, Urdu and Arabic, right to left, dark mode |

## Decisions you may want to change

- **The old "Syllabus coverage" pages still work** with their data. They are now called *Term targets*, because they answer another question: how far an exam paper may ask.
- **Pages are not added to ayat.** In a syllabus with one unit, percent is completed ÷ planned. With mixed units every topic weighs the same.
- **On track** means within 5 points of the plan. Teachers can go back 7 days. Both are in the settings.
- **Coverage is not learning.** The pages say so, and student memorisation stays in the Hifz records.

## Security

- Policies and form requests on every action. Class, section, subject, topic and teacher ids are checked again on the server.
- Another madrasa's record gives "not found". A branch admin stays in the own branch, and one without a branch sees nothing.
- Teachers record only for their own classes and subjects, and cannot name another teacher.
- Students, parents and accountants have no access. Operators can read only if the settings allow it.
- Entries are saved in a transaction with a lock, so two people cannot record the same part, and a repeated save makes one entry.
- A class, section, subject or session with a syllabus can no longer be deleted.

## Database

One new migration, `2028_01_02_000001_create_syllabus_progress_tables`. It adds `syllabus_programs`, `syllabi`, `syllabus_versions`, `syllabus_items`, `syllabus_assignments`, `teaching_entries`, `lesson_plans`, `teaching_holidays`, `syllabus_audits`, `syllabus_alerts` and the empty column `tenants.syllabus_settings`. Rolling it back removes only these, **with everything recorded in them**.

## Files

**New:** `app/Http/Controllers/Syllabus` (9), `app/Http/Requests/Syllabus` (7), `app/Services/Syllabus` (19), 10 models, 2 policies, 2 jobs, 1 notification, 1 migration, `resources/js/pages/miqdar` (13), `resources/js/components/miqdar` (12), 6 test files. 79 routes.

**Changed:**

| File | Why |
|---|---|
| `routes/web.php`, `bootstrap/app.php`, `app/Providers/AppServiceProvider.php` | Routes, hourly alert job, policies |
| `app/Models/Tenant.php`, `config/services.php`, `.env.example` | Module settings, WhatsApp template name. `.env` was not touched |
| `Admin/ClassController`, `StudentSectionController`, `SubjectController`, `AcademicSessionController` | No deletion when a syllabus depends on it |
| `NavigationPermissions.php`, `navigation.ts`, `types/auth.ts` | Menu |
| `components/academics/filters.tsx`, `form.tsx` | Date and required filters, two in a row on a phone for this module, no empty row under the filters |
| `lang/*`, `resources/js/i18n/locales/*` | Texts in three languages |
| `tests/Pest.php`, `MenuLinksTest.php`, `AcademicUpgradeTest.php` | Helpers, new menu item, rollback of later migrations first |

## Limits

- Downloads are CSV, which Excel opens. The project has no XLSX library.
- WhatsApp and SMS were tested only against a simulated provider. No real message was sent.
- The Hifz, Nazra and Tajweed starters are plain outlines. A teacher should check them before use.
- Three defects of the old term-target pages, listed in the audit, were left as they are.
