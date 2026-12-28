# Attendance

What the attendance module does, what a madrasa has to set, and what must run on the server. Last checked 28 December 2026.

## First steps for a madrasa

1. **Attendance → More → Settings:** the sessions of the day (up to eight), with a name, a start and an end. A session can be for all classes, some classes, or some sections. Hours, names and the number of sessions can be changed at any time: what was marked stays, and the page shows them in the order of the day. Only the head office can change them. **Reminders and "overdue" need a start time or a reminder time.** A session without either never asks anybody.
2. **Academics → Classes:** the class teacher of each class, and the section teacher where a section has its own. They are the ones who see the register, are reminded, and hear of approved leave.
3. **Student record → Guardians:** tick "attendance alerts" for the guardian who agreed to it. Without the tick no message about attendance goes to that guardian.
4. **Attendance → More → Parent alerts:** which news parents get, and by which channel. Until this is saved, parents hear in the app only.
5. **Settings → WhatsApp**, if the madrasa has a WhatsApp Business account. See below.

## Rules that protect the record

| Rule                                                                 | How                                                                                                                                                                                           |
| -------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| One record for each student, day and session                         | A unique key in the database, also for scans and offline entries                                                                                                                              |
| A teacher reaches only the own classes                               | Checked on the server for the register, reports, PDF, scanner and leave                                                                                                                       |
| A register that was handed in is not changed by an approval of leave | The office must tick "Also change the registers that were handed in", or press "Correct registers" later. The old status, the new one, who and why are kept in `student_attendance_histories` |
| Parents and students see only their own report                       | Shared links are signed, for one student and one period                                                                                                                                       |
| A card says nothing about the student                                | The code is random. A lost card can be blocked, a new one replaces it, and cards can expire                                                                                                   |
| Nobody is asked or told twice                                        | `attendance_requests` has one row for each register, `attendance_alert_logs` one for each event                                                                                               |

## Who hears what

| Event                                    | Office         | Teacher                        | Parent  | Student |
| ---------------------------------------- | -------------- | ------------------------------ | ------- | ------- |
| Register is due                          |                | Reminder, up to the number set |         |         |
| Register is overdue                      | Yes            |                                |         |         |
| Register handed in                       | Yes            | Confirmation                   |         |         |
| Absent, late, left early, low attendance | Repeated cases |                                | Yes     | Yes     |
| Leave asked for                          | Yes            | If teachers may answer leave   | Receipt | Yes     |
| Leave approved                           |                | Yes                            | Yes     | Yes     |
| Leave refused                            |                |                                | Yes     | Yes     |
| WhatsApp failed                          | Once a day     |                                |         |         |

In the app everyone reads their own language. Email, WhatsApp and SMS are in the language of the madrasa.

## WhatsApp

Only the official WhatsApp Cloud API of Meta is used. A madrasa can enter its own number under **Settings → WhatsApp**; the keys are kept encrypted and are never shown again. Without that, the number from `.env` is used, if there is one. If neither is set, the page and the message history say so and nothing is sent.

Meta must approve three templates. The settings page has the texts to copy, in English, Urdu and Arabic:

| Template                      | Places                                                                |
| ----------------------------- | --------------------------------------------------------------------- |
| Alert                         | 1 student, 2 class, 3 section, 4 status, 5 date, 6 session, 7 madrasa |
| Notice (leave and other news) | 1 madrasa, 2 text                                                     |
| Report                        | 1 madrasa, 2 text with a link                                         |

To see "delivered" and "read", set the callback address in the Meta app to the one shown on the settings page (`/api/webhooks/whatsapp/…`), with the same verify token and app secret. Calls without a right signature are refused.

**Not tried against the real service.** The tests use a stand-in for Meta. Send yourself a test message before switching it on for parents.

## Scanner

A QR code or barcode is read by the camera, by a USB or Bluetooth scanner, or the person is found by name or number. Reading a **barcode with the camera** depends on the browser: Chrome on Android can, Chrome on Windows and Firefox cannot. There, use a scanner or the QR code. The camera needs HTTPS. No real camera or scanner was tried yet.

## What must run on the server

- The scheduler. `SendAttendanceReminders` runs every five minutes, `SendAttendanceReports` every hour.
- The queue worker. Without it messages wait.

See [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md), section 5.

## Where it is in the code

`AttendanceService` is the only place that writes a record; the register, the scanner, offline entries and leave all go through it. Around it, in `app/Services/Attendance/`: `AttendanceSettings` and `SessionClock` (rules and hours), `Submissions` and `Reminders` (handing in), `LeaveNews` and `AttendanceNews` (who hears what), `ClassReport` and `ParentReports` (figures). Tests: `tests/Feature/Attendance`.

For a message to somebody, ask `LocaleManager::of($person, $tenant)` for the language. `config('app.locale')` follows whoever is signed in.
