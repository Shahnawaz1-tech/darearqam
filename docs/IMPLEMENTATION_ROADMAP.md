# Implementation Roadmap

This roadmap reflects the inspected repository and baseline on 2026-12-11. It does not imply that a listed phase is complete.

## Phase 0 — Runtime and baseline

- Select Laragon PHP 8.4.27 for CLI/Composer and make CI consistent; keep `composer.json` at `^8.4`.
- Recheck `composer check-platform-reqs`, Laravel boot/routes, database connection/migration ledger, frontend build, type/lint checks and Pest.
- Record failures and distinguish shell/runtime failures from source regressions.
- Confirm deployed migration history before any schema rollout.

## Phase 1 — Tenant/branch and integrity

- Define branch visibility for unassigned records and enforce it consistently in queries, writes, nested resources, exports, downloads and jobs.
- Add cross-branch/tenant negative tests for student, attendance, fees, exams, reports and documents.
- Validate tenant ownership on academic pivot writes; examine existing records before adding composite constraints.
- Audit payment reversal immutability, upload/download authorization and offline device ownership.

## Phase 2 — Admissions and inquiry inbox

- Add durable contact inquiry storage and role-protected review/assignment/status/follow-up.
- Connect applicant application, private uploads, application number, assessment, review/audit and decision flows.
- Convert approved applications transactionally and idempotently to student, enrollment and guardian links.
- Retain staff-entered admission; add workflow regression tests.

## Phase 3 — Academic foundation and distinct programs

- Confirm shared session/class/section/subject allocation contracts.
- Hifz: audit current fields, strengthen summaries and completion verification without automatic completion.
- Nazra: dedicated lessons, assessment, weak-area tracking, Para verification and certificates.
- Dars: configurable curriculum/book/chapter/lesson, diary, syllabus, homework and assessment workflows.

## Phase 4 — Operations, finance and portals

- Separate general, lesson and hostel attendance; build correction approval and reliable alert delivery states.
- Extend fees only as needed; design double-entry accounting and restricted fund handling separately, with institution-approved rules before use.
- Add parent reports/notifications only with per-child authorization and honest delivery status.
- Evaluate hostel, HR/payroll and library requirements against actual institution needs before creating schema.

## Phase 5 — Documents, analytics and readiness

- Verify printable result cards, transcripts, receipts, vouchers, certificates, admission papers and ID cards.
- Build analytics from scoped database records and label estimates clearly.
- Add frontend interaction and responsive/RTL checks for priority workflows.
- Test fresh install and upgrade in disposable SQLite/MySQL-compatible environments, then document deployment, backup and restore procedures.

## Current status

The admin dashboard/sidebar UI phase is implemented for existing routes and data: searchable/collapsible permission-filtered navigation, Hifz links, branch filtering across dashboard aggregates, real Hifz/Nazra enrollment counts, mixed recent activity events, responsive branch selection, and navy/green styling. No fake Nazra lesson or Dars curriculum pages were added because those backend workflows do not exist yet. TypeScript and PHP syntax checks pass; Pest and the production frontend bundle remain blocked/incomplete as recorded in `TEST_REPORT.md`.

Phase 0 remains partially established: PHP 8.4.27 exists and routes list successfully under it; the default PATH remains on 8.3.33. The configured local MySQL database is unreachable, and PHPUnit is blocked before test discovery because this environment reports project files unreadable to PHP's `is_readable()` check. Contact intake implementation depends on a tenant-domain mapping; the user selected tenant-specific domains, but the repository has no domain field or resolution path. No migration was run.
