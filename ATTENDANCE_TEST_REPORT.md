# Attendance module: test report

Date: 2026-12-25. Branch `shan_darearqam`. PHP 8.4.27, Windows 11.
PHP tests run on SQLite in memory. The migration and the browser checks ran on a separate, throwaway MySQL server. Your own database and `.env` were not touched.

## 1. Results

| Check                        | Result                                                            |
| ---------------------------- | ----------------------------------------------------------------- |
| PHP tests before the work    | 1,021 tests: 1,013 passed, 8 skipped, 0 failed                    |
| **PHP tests now**            | **1,089 tests: 1,081 passed, 8 skipped, 0 failed** (see the note) |
| New attendance tests         | 68 of 68 passed                                                   |
| Frontend tests               | 75 of 75 passed, 6 of them new                                    |
| TypeScript (`tsc --noEmit`)  | 0 errors                                                          |
| `npm run build`              | Completed                                                         |
| PHP syntax                   | 77 changed or new files, no error                                 |
| Pint                         | Passed on the changed and new PHP files                           |
| `php artisan route:list`     | 642 routes, 65 of them attendance, offline and leave              |
| `git diff --check`           | Clean                                                             |
| Migration on throwaway MySQL | Up, undo and up again worked                                      |
| **`npm run check`**          | **Fails**, see below                                              |
| **PHPStan**                  | **434 findings in the whole project**, see below                  |

**Note on the PHP tests.** The suite ran in five parts at the same time, plus `OnlineAdmissionTest` alone. In that run one test failed: a file upload test in `AdmissionWorkflowTest`. Parts that run together share one test folder for uploads. Run alone, the whole file passed (7 of 7). `OnlineAdmissionTest` behaved the same way in an earlier run and passed alone (9 of 9). The skipped tests were skipped before the work too.

After this run only the layout of 14 frontend files changed. TypeScript, the frontend tests and the build were repeated after that.

**`npm run check`** stops at formatting: 108 files before I formatted mine. Of these I formatted my own 11 new files and the 3 changed ones that were tidy before. The other 93 were already untidy before this work and were left alone, to keep the changes readable. Lint on the files of this work gives 14 warnings, all on lines that were there before.

**PHPStan** (level 7) had 483 findings before the type hints were improved. Of the 434 left, 31 are on files or lines of this work. They concern how exactly list types are described. I read them and found no fault in behaviour.

## 2. What the new tests cover

| File                         | Tests | Covers                                                                                                                                                                                                        |
| ---------------------------- | ----- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `RegisterTest`               | 17    | Six statuses, remarks and times, sessions, double saving, bulk marking, future days, time zone, own class, other branch and madrasa, handing in, unmarked students, locking, old days, days off, own sessions |
| `ScannerTest`                | 14    | Present, late, half day, session hours, departure, duplicates, unknown, replaced and foreign cards, switches, teacher and staff cards, the log, the lost answer                                               |
| `LeaveAndCorrectionTest`     | 10    | Pending, approved, refused and withdrawn leave, staff leave, staff attendance, asking and deciding corrections, limits, history of removed records                                                            |
| `ReportsTest`                | 13    | The formula, dashboard figures and filters, old records, days off, every report on screen, as CSV and in print, formula text, own class, own branch, student and parent, history                              |
| `AlertsTest`                 | 7     | Off by default, one alert per event, repeated absence, late, early leaving, low percentage, consent of guardians, honest status, retry                                                                        |
| `OfflineAndSettingsTest`     | 7     | What a device gets, one arrival per record, refusals, revoked and expired devices, sync page, saving and refusing rules                                                                                       |
| `offline-attendance.test.ts` | 6     | Five states, retry, the day of the madrasa, sessions of a class, leave                                                                                                                                        |

## 3. Older tests that were changed

| Test                                                     | Change                                                 | Why                                              |
| -------------------------------------------------------- | ------------------------------------------------------ | ------------------------------------------------ |
| `TenantManagementTest`                                   | Expects the date of Asia/Karachi instead of the server | The dashboard now follows the day of the madrasa |
| `SyllabusUpgradeTest`                                    | Expects the new, empty column `attendance_settings`    | The table `tenants` has one more column          |
| `AttendanceManagementTest`                               | "save as PDF" with a small s                           | The print page is now the shared one             |
| `MenuLinksTest`, `navigation.test.ts`, `navigation.json` | New menu entries                                       | New pages                                        |

No test was removed.

## 4. Migration rehearsal

Up (5 s), demo data, undo (3 s), up again (6 s). Row counts and checksums of attendance, history and leave were the same at each stage. The first undo failed on MySQL because of an index. That was fixed in the migration and the rehearsal repeated. After undo and up again one extra index on `student_attendance_histories` stays. It does no harm.

## 5. Checked in the browser

On the throwaway copy with demo accounts:

- 16 attendance pages in Urdu at phone width (375 px): right to left, nothing wider than the screen, no missing words.
- Register: marked 7 students, reviewed, handed in. The database held the same.
- Scanner: a valid card was recorded, the same card again was "already recorded", a wrong code was refused with a message.
- Offline app: marked 3 students while the connection was simulated as off, then on again. They arrived once. Sending the same request again changed nothing.
- Teacher: admin pages answer 403. Asking for a class of somebody else shows only the own classes.
- Student and parent: own attendance only. Staff and admin pages answer 403.
- Reports: on screen, in print and as CSV.

Not checked:

- A real phone camera, a real USB scanner and an iPhone.
- Real WhatsApp, SMS and email. Only stand-ins were used.
- Your own data and a production server.
- Many people at the same time.

## 6. Checking by hand

First follow section 9 of `ATTENDANCE_IMPLEMENTATION_REPORT.md`, best on a copy of your database.

| #   | Do this                                                                                 | You should see                                       |
| --- | --------------------------------------------------------------------------------------- | ---------------------------------------------------- |
| 1   | As admin open Attendance → Settings, set the morning from 08:00 to 12:00 and save       | The hours stay after reloading                       |
| 2   | Register: choose a class, mark some students, add a remark, review and hand in          | The class shows as handed in, the unmarked are named |
| 3   | Open the same register again and change one student                                     | Other remarks stay. History shows old and new status |
| 4   | Scan the card of a student after 08:15                                                  | "Late" with name, photo and time                     |
| 5   | Scan it again                                                                           | "Already recorded", nothing changes                  |
| 6   | As a teacher ask for a correction, as admin approve it                                  | The status changes and history shows both            |
| 7   | Approve a leave for today for a student marked absent                                   | The status becomes leave                             |
| 8   | As a teacher prepare a phone under Offline, switch off the internet, mark, switch it on | "Waiting", then "Saved at the madrasa"               |
| 9   | Revoke that device and mark again                                                       | The records are refused                              |
| 10  | Open any report, print it and download it                                               | The same rows three times                            |
| 11  | Switch on one alert with your own number as guardian and mark that student absent       | One message. "Sent" only if the provider took it     |
| 12  | As a parent sign in                                                                     | Only the own children                                |

Run the attendance tests again:

```powershell
php artisan test tests/Feature/Attendance
```
