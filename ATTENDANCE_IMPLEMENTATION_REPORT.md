# Attendance module: implementation report

Date: 2026-12-25. Branch: `shan_darearqam`.
The findings before the work are in `ATTENDANCE_MODULE_AUDIT.md`. The checks and their results are in `ATTENDANCE_TEST_REPORT.md`.

## 1. State in short

The existing attendance system was extended, not replaced. Students, staff, cards, offline sync, leave and corrections all save through one service (`AttendanceService`), in one transaction, with history.

**One step is left for you:** the new migration has not been run on your database. Until then the attendance pages will fail there. See section 9.

## 2. What was there and stays

- Tables `attendances`, `staff_attendances`, `student_attendance_histories`, `leave_requests`, `teaching_holidays`, `attendance_qr_credentials`, the offline tables and `attendance_alert_logs`.
- Card security: hashed token, a new card stops the old one, cards of another madrasa are refused.
- Offline security: encrypted copy behind a PIN, device token, expiry, revocation, one result per operation id.
- Route names and payloads that older pages and phones use.

## 3. Defects that were fixed

All 26 defects from the audit were worked on. The ones that lost or falsified data:

| Defect                                                                    | Now                                                                       |
| ------------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| Saving a register erased all saved notes and the name of the first marker | Only what changed is written                                              |
| Saving the staff register erased arrival and departure times              | Times are kept                                                            |
| No history for staff, nor for a removed record                            | Both are recorded                                                         |
| Record and history were saved separately                                  | One transaction, with the student locked                                  |
| Between midnight and 05:00 the register opened on yesterday               | The day follows the time zone of the madrasa, Asia/Karachi if none is set |
| Percentages were worked out in four ways                                  | One formula, `App\Services\Attendance\Rate`                               |
| Approved leave had no effect on attendance                                | See section 4, Leave                                                      |
| A busy message provider counted as a final failure                        | It is tried again, and can be retried by hand                             |

Found while checking in the browser, and fixed:

- **A lost answer at the scanner.** Pages that refresh themselves could use up the error message of a save made at the same moment. Shown on the running app: without the fix the message was gone, with it the message stayed. Timed refreshes on the eight pages that use `use-refresh.ts` now only read. If an answer is ever missing, the scanner says that nothing was confirmed.
- Urdu names inside an English sentence scrambled the date beside them.
- Whole-day records from before there were sessions counted as half unmarked on the dashboard.
- The numbers on the student page did not add up, because half days and leave were not shown.
- The printed reports showed the date of the server (UTC) and, in Urdu, in the wrong order. The same header is used by the finance, academic and syllabus lists, so they are corrected too.

## 4. What was built

| Area            | What it does                                                                                                                                                                                                                                                                                                                       |
| --------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Overview**    | Active students, teachers and staff, every status, unmarked, percentage of the day and the month, class, section and teacher lists, classes not handed in, frequent absence and lateness, trends, pending leave, latest activity. Filters for year, dates, department, class, section, session, student, teacher, staff and branch |
| **Register**    | Choose, mark, add remarks and times, review, hand in, look again. Six statuses and a visible "not marked". Marking many at once, search, photo, history of a student                                                                                                                                                               |
| **Staff**       | Teachers and other staff with statuses, times and history. Staff see their own attendance and ask for leave                                                                                                                                                                                                                        |
| **Scanner**     | Camera, USB scanner or typed code, and search by name when there is no card. Arrival or departure, session hours, late, half day and early leaving. Every scan is logged, also refused ones, never with the card code                                                                                                              |
| **Corrections** | A teacher asks with a reason, the office decides. The old state stays in the history                                                                                                                                                                                                                                               |
| **History**     | Who changed what, when, from where (register, card, offline, correction, leave)                                                                                                                                                                                                                                                    |
| **Leave**       | The existing module, now also for teachers and staff, with a document. Approved leave turns an absence of those days into leave. Refusing it later turns exactly those back. Pending leave changes nothing                                                                                                                         |
| **Offline**     | Assigned classes only, five states, retry with the same or a new operation id, page for devices and results. The office can shut out a device                                                                                                                                                                                      |
| **Reports**     | Student, staff and whole-madrasa reports with the same rows on screen, in print (save as PDF) and as CSV                                                                                                                                                                                                                           |
| **Alerts**      | Absent, late, early leaving, repeated absence or lateness, several days in a row, low percentage. Parent portal, email, WhatsApp, SMS. One alert per event. "Sent" only after the provider accepted it                                                                                                                             |
| **Settings**    | Sessions with hours and classes, working days, holidays, grace, half day, early leaving, deadlines, locking, what happens to unmarked students, corrections, cards, offline, leave in the percentage                                                                                                                               |

English, Urdu and Arabic; right to left and left to right. Cards on phones, tables on larger screens.

### Decisions to know about

- **Unmarked never becomes absent by itself.** The default is to keep it unmarked. If a madrasa chooses "mark absent", the person must confirm it each time a register is handed in.
- **Nobody is listed for low attendance** until the madrasa enters its own limit.
- **Defaults keep the former behaviour:** morning and evening without fixed hours, new alerts off. A day off is only shown, unless the setting closes it. Two rules are new from the start: a future day is refused, and teachers can change the last 7 days.
- **Not real-time.** Open pages ask for fresh figures every 30 or 60 seconds, and the overview says so.

## 5. Database

One new migration, `2028_01_03_000001_complete_attendance_module.php`. Going forward it adds columns, tables and indexes. It also makes `leave_requests.student_id` optional (for staff leave), widens three status columns, and replaces the alert key "one per day" with "one per event".

| Table                          | Change                                                                                               |
| ------------------------------ | ---------------------------------------------------------------------------------------------------- |
| `tenants`                      | `attendance_settings`                                                                                |
| `attendances`                  | `check_in`, `check_out`, `source`, `leave_request_id`, index                                         |
| `staff_attendances`            | `source`, `leave_request_id`                                                                         |
| `student_attendance_histories` | `source`, `details`, `correction_id`, `leave_request_id`, index                                      |
| `leave_requests`               | `user_id`, `document_path`, `document_name`, index                                                   |
| `attendance_alert_logs`        | `event_key`, `attempts`, `sent_at`, new unique key                                                   |
| New                            | `staff_attendance_histories`, `attendance_corrections`, `attendance_submissions`, `attendance_scans` |

It can be undone, but undoing removes what was saved in the new columns and tables.

## 6. Security

- Every page and save checks role, madrasa, branch and assigned class on the server. Ids from the browser, a card or a phone are looked up again inside those limits.
- Teachers reach only their classes. Branch admins reach only their branch. Students and parents see only their own.
- Nobody answers their own leave. Only the office decides corrections and leave of staff, and only the head office changes the settings.
- Cards and offline records are limited in number per minute. Leave documents are private and need permission to open.
- Downloads turn text that looks like a formula into plain text.

## 7. Files

- **Backend:** `app/Services/Attendance/` (rules, figures, reports, corrections, submissions), `app/Services/AttendanceService.php`, `QrCheckInService.php`, `LeaveRequestService.php`, `app/Http/Controllers/Attendance/`, requests in `app/Http/Requests/Attendance/`, four models, one policy, two jobs, `routes/`.
- **Frontend:** `resources/js/pages/attendance/`, `pages/admin/attendance.tsx`, `pages/admin/attendance/`, `pages/staff/attendance.tsx`, `pages/leave/index.tsx`, `components/attendance/`, `offline.tsx`, `lib/offline-*.ts`, `hooks/use-refresh.ts`, `public/service-worker.js`.
- **Words:** `lang/ur.json`, `lang/ar.json` and the three files in `resources/js/i18n/locales/`.
- **Tests:** `tests/Feature/Attendance/` (6 files), `tests/Frontend/offline-attendance.test.ts`, helpers in `tests/Pest.php`.

Removed, because the new pages replace them:

- `resources/views/attendance-reports/print.blade.php`
- `resources/js/components/mobile/MobileAttendanceRow.tsx`
- `resources/js/components/mobile/screens/MobileAttendance.tsx`
- 94 words in the locale files that nothing used any more

Three words in `lang/ur.json` were changed so that reports say the same as the screens (late, leave, excused).

Probably unused now, but left in place: `app/Http/Controllers/Student/LeaveRequestController.php` and `app/Http/Requests/Student/StoreLeaveRequest.php`.

## 8. Limits

- **Staff by department** means teachers and other staff. Staff have no department in this database.
- A **whole-day record** from before there were sessions counts on its day, but the register of that day shows the class as not started.
- The database allows one record per student, class, day and session. That a student has only one across two classes is ensured by the service, not by a database key.
- PDF is made by "save as PDF" in the print window.
- WhatsApp, SMS and email were tested with stand-ins only. No real message was sent.
- The camera was not tested with a real phone. The code field was.
- The student dashboard and other pages outside this module still use the ordinary timed refresh, so an error message there could still be lost in rare cases.
- Nine files outside this module contain a pattern (`->map(intval(...))`) that can fail when a list has keys: `Admin/AdmissionReportController`, `ClassController`, `SubjectController`, `TeacherAssignmentController`, `StoreSubjectRequest`, and `AcademicOptions`, `AcademicReports`, `SessionCopier`, `TeacherAssignments` in `Services/Academics`. They were not changed.

## 9. Bringing it into use

1. Back up the database.
2. Let the queue finish its waiting jobs. The alert jobs changed, and old ones no longer fit.
3. Look at what will run. Only pending migrations are listed:

    ```powershell
    php artisan migrate:status --pending
    ```

4. Run it:

    ```powershell
    php artisan migrate
    ```

5. Build the frontend:

    ```powershell
    npm run build
    ```

6. Restart the queue worker. Alerts and their retries need it.
7. Open **Attendance → Settings** and enter the session hours, the weekly day off and the limits. Without hours there is no "late" for a card.
8. Phones that work offline should be prepared again, so that they know the sessions.
