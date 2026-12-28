# Database Changes and Integrity Review

## Current inventory

- 56 migration files are present, including the academic workflow extension below.
- Tables cover tenants/branches, students/guardians/enrollments, sessions/classes/sections/subjects, exams/results, attendance, fees/payments/reversals, Hifz, admissions, documents, QR/offline sync and related features.
- Legacy admission/session columns coexist with newer application/session relations.
- Migration filenames include 2027 dates and at least one duplicate timestamp stem; source ordering and deployed state need confirmation.

## Findings

1. New academic pivots store `tenant_id` while their foreign keys independently reference classes, subjects, users and sessions. The database does not visibly prove that each referenced row has the same tenant.
2. Application writes often filter allowed IDs by tenant, but imports, jobs or future code could bypass those checks. Use composite ownership constraints where supported and safe, plus service/request validation.
3. Historical data and current migration ledger cannot be confirmed because configured `migrate:status` did not complete during baseline. Do not rename/reorder existing migration files.
   The migration ledger is still unverified, so the 2027-prefixed migration files remain unchanged.
4. Financial corrections are designed around reversal records; preserve posted payments and invoice history. Any accounting extension needs append-only posted entries and double-entry validation.
5. `StudentFeeInvoice` derives paid balance from payment/reversal records; verify numeric precision, currency units and rounding policy before adding new financial calculations.

## Safe change procedure

1. Identify every deployed migration ledger and database engine/version.
2. Back up and restore a representative copy into an isolated environment.
3. Audit for orphaned or cross-tenant references before adding constraints.
4. Add a follow-up migration with staged nullable/backfill/constraint steps where needed; do not rewrite applied history.
5. Verify migration up/down behavior on a disposable fresh database and upgrade copy, including MySQL-compatible schema behavior.
6. Run domain tests and inspect resulting schema/foreign keys.

## No schema changes in this audit pass

No migration has been added or executed. This avoids assuming that the local/deployed migration history is empty or that a destructive rollback is acceptable.

## Follow-up academic workflow extension

Migration `2027_12_05_000001_extend_academic_setup_workflows.php` adds optional Hijri
labels, admission windows and descriptions to academic sessions; class codes,
descriptions and capacities; section teacher, room, description and capacity fields;
and subject category and weekly-period fields. It also adds a tenant/session-scoped
unique class-code index. It is an additive follow-up migration; keep applied migration
history intact and verify deployed migration prerequisites before release.

## Marks attempts, rechecks and Wifaq subjects

Migration `madrasa/2028_01_14_000001_add_marks_attempts_rechecks_and_wifaq_papers.php` only adds:

- `exams.academic_session_id` and `exams.marks_due_on`. Exams that name one of the madrasa's own sessions are tied to it.
- `exam_sections`: the sections an exam is for. No row means the whole class.
- `exam_mark_attempts`: each mark as it was every time a teacher submitted the paper.
- `exam_rechecks`: requests to correct a locked mark. One open request for each mark, by a unique key.
- `student_exam_summaries.missing_subjects`: what had no mark when the office published anyway.
- `wifaq_papers` and `wifaq_marks`: the subjects of a darja in one year, and the marks of each student.

It does not change or remove existing marks or results. The exam and Wifaq pages need it, so run it together with the new code.

## Attendance reminders, WhatsApp and cards

Two migrations that only add; no record is changed.

- `2028_01_15_000001_add_whatsapp_settings.php`: `tenants.whatsapp_settings`, encrypted, for a WhatsApp number of the madrasa's own.
- `madrasa/2028_01_15_000002_extend_attendance.php`:
    - `attendance_requests`: one row for each register that is due, so a teacher is not asked twice.
    - `attendance_alert_logs.whatsapp_id`, `whatsapp_status`, `whatsapp_at`: what became of a WhatsApp message.
    - `leave_requests.remarks`.
    - `attendance_qr_credentials.expires_on`, `blocked_at`, `barcode`.

Run them together with the new code. Rolling back removes these columns and the table with what is in them, and nothing else.
