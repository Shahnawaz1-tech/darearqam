# Admission module: what was built

Date: 24 December 2026, branch `shan_darearqam`. Nothing is committed.
See also [the audit](ADMISSION_MODULE_AUDIT.md) and [the test report](ADMISSION_MODULE_TEST_REPORT.md).

The migrations were applied to the local `darearqam_db` on 24 December 2026.
**Before using this code on any other existing database: back it up and run `php artisan migrate`.** Until then admission pages fail, and so does every page for teachers, because their menu looks for tests given to them.

## The way of an application

```
inquiry -> application -> papers checked -> test -> interview -> decision -> student -> class -> first challan -> confirmed
```

| Status | Meaning | May become |
|---|---|---|
| `draft` | Begun in the office | `pending` |
| `pending` | New | any open step, accepted, refused |
| `under_review` | Being considered | any open step, accepted, refused |
| `documents_incomplete`, `correction_requested` | The family must do something | considered, test, interview, accepted, refused |
| `assessment_scheduled`, `interview_scheduled` | An appointment is open | its result, another step, refused. Not accepted until it is entered or cancelled |
| `assessment_completed`, `interview_completed` | Result entered | any step, accepted, refused |
| `rejected` | Refused | `under_review` (open again) |
| `approved` | A student record waits for a class | `enrolled` |
| `enrolled` | In a class | nothing |

"Confirmed" is a date on an enrolled application, not a status. The rules are in `app/Enums/AdmissionStatus.php`; only `AdmissionWorkflow` changes a status, with a lock on the row and a history entry.

## Features

| Part | What it does | Where |
|---|---|---|
| Overview | Counts by status, share enrolled, latest applications, what to do today, per day, month, session, department and branch; filters by dates, session, department, branch | `/admin/admissions` |
| Applications | List with search and filters, office entry, drafts, correction, print, history | `/admin/admission-applications` |
| Inquiries | "Make an application" on a contact inquiry carries name and phone over, and closes the inquiry | `/admin/contact-inquiries` |
| Form builder | Own parts and questions in ten kinds, three languages, order, required, families/office/not asked; each save is a new version and old applications keep theirs | Settings, Form |
| Papers | Types, kinds, size, required; verify, check, ask again, refuse with a reason; older files stay in the history | Application page; Settings, Papers |
| Tests | Templates with marks, parts and instructions; day, time, place, examiner; pass or fail from the marks | Settings, Tests; application page |
| Interviews | Day, time, place, interviewer, who came, recommendation, remarks | Application page |
| Examiner's page | Teachers enter results for the children given to them, nothing else | `/admission-meetings` |
| Acceptance | One student, father and guardian, every paper that was not refused, number, history. Warns when the child may already be a student, and can reuse a former student's record | Application page |
| Fees | Concession or full waiver, first challan from the existing fee setup, payment state. A challan is not a payment | Application page |
| Confirmation | After a class is given; if the madrasa wishes, only after the first fee is paid | Application page |
| Settings | Sessions, branches, departments, ages, website days and limit, agreements, required steps, numbers, message texts | `/admin/admission-settings` |
| Website form | Step by step, checks each step, review before sending, tracking number | `/m/{madrasa}/apply` |
| Tracking | Where it stands, appointments, message of the office, answer with files | `/m/{madrasa}/apply/status` |
| Messages | Eight events by email, WhatsApp and SMS, in the family's language, sent by the queue with four tries; each is kept with its state | Application page; Settings, Messages |
| Reports | Daily, monthly, session, branch, department, source, website or office, conversion, undecided, accepted, refused, papers, tests; search, filters, CSV | `/admin/admissions/reports` |

A madrasa that never opens the settings works as before: nothing extra is required.

## Database

Three new migrations. They add; no table or column is dropped.

| Migration | Adds | Changes in existing rows |
|---|---|---|
| `2027_12_31_000001_extend_admission_applications` | `admission_form_versions`; settings on the madrasa; Urdu name on students; Arabic name on seven lists; new columns on applications, papers and history | An accepted application whose student already has a class becomes `enrolled`. The decision date is taken from the review date. `nationality` may be empty |
| `2027_12_31_000002_add_admission_assessments_and_interviews` | Templates, tests, interviews | None |
| `2027_12_31_000003_add_admission_messages` | Messages | None |

Undoing them removes what was entered in the new tables and columns, and sets the new statuses back to the old ones.

## Files

- New services in `app/Services/Admissions/`: `AdmissionWorkflow`, `AdmissionForm`, `AdmissionIntake`, `AdmissionDocuments`, `AdmissionAppointments`, `AdmissionConversion`, `AdmissionNotifier`, `AdmissionFigures`, `AdmissionOptions`, `AdmissionPresenter`. `app/Services/ParentAccounts.php` was moved out of `StudentController` so that both ways of admission use it.
- New controllers in `app/Http/Controllers/Admin/`: `AdmissionDocument`, `AdmissionFee`, `AdmissionMeeting`, `AdmissionReport`, `AdmissionSetup`. Extended: `AdmissionApplication`, `AdmissionSettings`, `ContactInquiry`, `Student`, and the public `AdmissionApply`.
- New pages: overview, reports, my admission tests, office form. Shared parts are in `resources/js/components/admissions/`.
- **Removed:** `resources/js/components/admissions/correct-dialog.tsx`. "Correct details" is now a full page with every field, so the small window was no longer used.
- Words were added in English, Urdu and Arabic for the pages, server messages, form mistakes and print.

## To set up before use

1. Run the migrations after a backup.
2. Keep a queue worker running (`php artisan queue:work`); messages wait in the queue without one.
3. Email needs the mail settings, SMS the Twilio settings. WhatsApp needs `WHATSAPP_ADMISSION_TEMPLATE`: a template approved by Meta with two texts, the madrasa's name and the message.
4. In Settings, Messages, turn on the channels. All are off at first. A channel that is not set up says so, and its messages are marked "not sent".

## Limits

- "Sent" means the provider accepted the message. No delivery reports are received, and the page never says "delivered".
- No real email, SMS or WhatsApp message was sent. Those were tested with stand-ins.
- Conditions between questions (show B when A is "yes") cannot be built in the form builder. The guardian questions and the para question have theirs built in.
- Numbers, dates and rules are per madrasa, not per branch.
- Interviews have a recommendation and remarks, no marks.
- Files are not scanned for viruses.
- Applications stored before this update keep "Pakistani" as nationality, since the software had written it for everyone.
