# Attendance module: audit and design

Date: 2026-12-25. Branch: `shan_darearqam`. Read before any code was written.

Baseline before the work: 1,021 tests, 1,013 passed, 8 skipped, 0 failed (PHP 8.4.27, SQLite). `tsc --noEmit` clean.

## 1. What existed

| Area                 | Found in the code                                                                                                                              | Verdict                                                                                                                         |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| Student register     | `Admin\AttendanceController`, `Teacher\ActionController::attendance`, `AttendanceService`, page `admin/attendance.tsx`, `MobileAttendance.tsx` | Works for the simple case. Loses notes, no submission, no deadlines                                                             |
| Staff register       | `Admin\StaffAttendanceController`, same page                                                                                                   | Works. Wipes check-in and check-out times, keeps no history                                                                     |
| Sessions             | The words `daily`, `morning`, `evening` in nine places                                                                                         | Hardcoded                                                                                                                       |
| QR and ID cards      | `AttendanceQrController`, `QrCheckInService`, `AttendanceQrCredentialService`, scanner with camera choice and errors                           | Card security is sound: hashed token, reissue stops the old card, other madrasas refused, 60 scans a minute. Time rules missing |
| Offline              | `OfflineAccessController`, `OfflineAttendanceSyncController`, encrypted IndexedDB, service worker                                              | Sound: device token, 14-day expiry, revocation, one result per operation id. Conflict handling is coarse                        |
| Leave                | `leave_requests`, `LeaveRequestService`, pages for students, parents, teachers and the office                                                  | Works, but attendance does not know about it. Students only                                                                     |
| Alerts               | `EvaluateAttendanceAlerts`, `DeliverAttendanceAlert`, WhatsApp and Twilio SMS                                                                  | Only "repeated absent" and "repeated late"                                                                                      |
| Corrections          | None. A record could be overwritten or deleted                                                                                                 | Missing                                                                                                                         |
| Audit                | `student_attendance_histories` with a `reason` column nobody filled. Nothing for staff                                                         | Partial                                                                                                                         |
| Dashboard, analytics | A few tiles on other dashboards                                                                                                                | Missing                                                                                                                         |
| Reports              | One raw export (CSV or print)                                                                                                                  | Partial                                                                                                                         |
| Settings             | Alert thresholds only                                                                                                                          | Missing                                                                                                                         |
| Holidays             | `teaching_holidays` from the syllabus module                                                                                                   | Reused, not duplicated                                                                                                          |

## 2. Defects

**Data loss and integrity**

1. Saving a register posted the whole class without notes, so **every saved note was erased**, and the name and time of the first marker were overwritten on rows nobody touched.
2. Saving the staff register **erased check-in and check-out times**.
3. Staff changes and all deletions left **no history**.
4. The record and its history were written outside a transaction.
5. The unique key includes the class, so a student moved to another class in the middle of a day could have two records for the same session.
6. Nothing stopped a future date, or a teacher rewriting a day from last year.

**Wrong results**

7. The register opened on the UTC day. Between 00:00 and 05:00 in Pakistan it showed yesterday. The parent summary had the same fault.
8. The percentage was worked out in four different ways: unmarked students counted against the class in one place, half days were ignored in another.
9. "At risk below 75%" was fixed in the teacher dashboard.
10. Alerts ignored records of the session `daily`.

**QR**

11. The session was decided by a fixed "before noon". Status was always _present_, never _late_.
12. Staff arrival time was not stored although the columns exist.
13. Session window, holidays and approved leave were not looked at. No scan log. No way to switch scanning off.
14. Check first, write after: a record made in between by a teacher was overwritten.

**Leave**

15. Approved leave had no effect: the student was marked absent like any other, and the parents could get an absence alert.
16. An answer could be reversed without looking at attendance already saved.

**Offline**

17. The same status already on the server was reported as a conflict.
18. The time of marking was the time of the sync, not of the marking.
19. The note was a fixed English sentence.

**Alerts**

20. A busy provider (HTTP 429 or 5xx) was recorded as a final failure. No retry, by the queue or by hand.
21. English text only. No email and no message in the parent portal.
22. The settings could not be saved with both channels off, even with alerts switched off.

**Screens and requests**

23. The phone page offered only Present and Absent. Late, leave and half day looked unmarked.
24. Without a class the page loaded every student of the madrasa, twice.
25. The export had no limit on the period, checked no section, and had English headings only.
26. A malformed `month` in the student history request caused a server error.

## 3. Decisions

**One attendance system.** `attendances`, `staff_attendances`, `leave_requests`, `teaching_holidays`, the QR credentials and the offline tables stay the only place for their data. Existing route names and payloads keep working.

**One place writes.** The register, the teacher dashboard, the scanner, offline sync, corrections and leave all save through `AttendanceService`. It locks the student, touches only what changed, keeps notes and times it was not given, and writes history in the same transaction.

**Schema: one additive migration.**

| Change                                                                                | For                                                      |
| ------------------------------------------------------------------------------------- | -------------------------------------------------------- |
| `tenants.attendance_settings`                                                         | Sessions, times, grace, deadlines, permissions           |
| `attendances.check_in`, `check_out`, `source`, `leave_request_id`                     | Arrival and departure, where a record came from          |
| `staff_attendances.source`, `leave_request_id`                                        | The same                                                 |
| `student_attendance_histories.source`, `details`, `correction_id`                     | Full audit                                               |
| `staff_attendance_histories` (new)                                                    | Staff audit                                              |
| `attendance_corrections` (new)                                                        | Request, approve, refuse                                 |
| `attendance_submissions` (new)                                                        | Which class handed in which register                     |
| `attendance_scans` (new)                                                              | Every scan, also refused ones. The token is never stored |
| `leave_requests.user_id`, `document_path`, `document_name`; `student_id` may be empty | Leave of teachers and staff in the same table            |
| `attendance_alert_logs.event_key` and wider types                                     | One alert per event                                      |

**Defaults keep today's behaviour.** Morning and evening sessions without fixed hours, no automatic absences, leave counted in the percentage as before, new alerts off. Each madrasa changes this in the settings.

**Unmarked is never absent by itself.** Three choices on submission: keep unmarked (default), do not accept the register, or mark absent. The last one asks the person to confirm each time.

**Approved leave wins over "absent".** Marking such a student absent is saved as _leave_. A student who came anyway can be marked present. Approving leave does not write new records; it only turns absences already recorded on those days into leave, and refusing it later turns exactly those back.

**One formula.** `(present + late + ½ half day) ÷ marked sessions`. Unmarked is never part of it. Whether leave counts is a setting.

**No fixed percentage.** Nobody is listed for low attendance until the madrasa enters its own limit.

**Real-time.** The dashboard asks for fresh figures once a minute while it is open, and says so. Scans, saves, approvals and sync refresh their own page. Reverb stays where it already is, for notifications.
