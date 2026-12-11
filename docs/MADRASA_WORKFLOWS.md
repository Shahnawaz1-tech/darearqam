# Madrasa Workflows

## Existing operational paths

### Academic setup and placement

Admins can manage academic-session dates and admission windows, class and section
details and capacities, and subject categories and weekly periods. Admissions are
restricted to the current session and its configured window. Promotion, transfer,
readmission and bulk promotion select an explicit target session, preserve enrollment
history, and enforce class/section capacity; only madrasa admins can override capacity.
Historical subject and class assignments are protected from unsafe changes or deletion.

### Staff-entered student admission

An authorized admin creates a student, provisions or links guardian/portal accounts as permitted, and allocates class/session/section data. Enrollment history and transfer/promotion/re-admission operations are represented. This path must remain available while online admissions are added.

### Applicant intake (gap)

Admission application, document and audit models plus catalog settings exist, but public submission, review queue, assessment, decision and idempotent conversion to student are not connected. Target flow:

`Inquiry → Application → Assessment → Review → Decision → Registration → Enrollment → Guardian linking → Confirmation`

Every decision should record actor, time and remarks. Conversion must run in a transaction and be retry-safe. Uploaded documents must remain private and tenant-bound.

### Daily attendance

General student attendance, staff attendance, QR credential/scanning and offline synchronization have route/service foundations. Keep general presence separate from a subject lesson or hostel roll call; a student may attend the Madrasa and miss a lesson. Corrections need an auditable request/approval flow before ordinary edits are broadened.

### Hifz-ul-Quran

`StudentHifzEnrollment` and `HifzLog` capture Hifz status and daily activity. Traditional Sabaq, Sabqi and Manzil must remain distinct activity types. Teacher-entered records and supervisor verification should remain the authority for completion; any scheduler may recommend revision only. Validate operational forms/exports against the actual migrated fields before extending schema.

### Nazra-ul-Quran (gap)

Build a separate progression: `Enrollment → Reading assessment → Daily lesson → Tajweed/pronunciation evaluation → Para verification → Complete reading → Final assessment → Certificate`. A Para completion requires authorized teacher verification. Do not reuse Hifz records as Nazra lessons.

### Dars-e-Nizami (partial foundation / gap)

Classes, sessions, sections, subjects, teacher assignments, timetable, examinations and results provide reusable academic foundations. The configurable curriculum path should be `Academic year → Program → Class → Section → Subject → Book → Chapter → Lesson`, with diary, syllabus coverage and assignments added independently. Subject names and grading/affiliation rules must be configurable.

### Fees and results

Fees support invoices/payments/discounts and payment reversal; retain posted history and correct through reversals. Exams/results have creation, marks entry and publication endpoints. Publication must remain permission controlled; published mark mutation needs explicit protection tests. Current fee records are not double-entry accounts.

### Parent access

Parents see linked children through `ParentPortalController` and parent authorization tests. New attendance, Quran progress, results, fees and documents must use the same explicit relationship check for each child and each nested resource.

## Future workflow dependencies

Resolve branch and tenant boundaries before adding admission, curriculum or financial records. Admission conversion depends on program/class/session catalogs, guardian linking and student enrollment. Program lessons depend on shared identity and branch/class assignment but must remain independently modeled. Result publishing depends on exam subject allocation and verified marks. Accounting and restricted funds require policy decisions before data is posted.
