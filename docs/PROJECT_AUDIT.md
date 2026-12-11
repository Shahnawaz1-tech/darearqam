# Project Audit

**Audit date:** 2026-12-11  
**Scope:** Source review of the Laravel/React repository and runtime baseline. This is not a production-readiness certification.

## Summary

Dar-e-Arqam is an existing Laravel 13 / PHP 8.4 application with React 19, TypeScript, Inertia 3, Tailwind 4, Fortify, Reverb, SQLite defaults and MySQL support. The repository contains 54 migrations and substantial connected student, attendance, fees, exams, Hifz, staff, parent/student portals, offline attendance, QR, document and tenant features. The main operational workflows should be retained and extended rather than replaced.

The shell currently resolves PHP 8.3.33, below the Composer requirement. Laragon also contains PHP 8.4.27. Under PHP 8.3, route listing, migration status and Pest fail during framework parsing (`Illuminate\\Http\\Request.php`, line 119). Under PHP 8.4, route discovery succeeds and reports 169 routes. Migration status fails because the configured local MySQL server is unreachable. PHPUnit cannot start test discovery because this environment reports workspace files unreadable to PHP's `is_readable()` check. Frontend build did not complete within the observation window; see `TEST_REPORT.md`.

## Working or substantially implemented

- Tenant and membership model, tenant context middleware and tenant-owned model guards/scopes.
- Student CRUD, enrollment history, promotion/transfer/re-admission, guardian links, private documents and portal account provisioning.
- Academic sessions, classes, sections, subjects, teacher allocations and timetable foundations.
- General attendance, staff attendance, QR credentials and offline synchronization.
- Fee invoices, payments, discounts and immutable payment reversals.
- Exams, results and publication actions; printable result and fee documents are represented in the document module.
- Hifz enrollment/logging, reporting, exports and monthly summaries.
- Admin dashboard aggregations for students, attendance, fees, branches, classes and staff, with a recently added Hifz/Nazra enrollment summary and branch filter.
- Admission catalog/settings and application/document/audit models exist; the public applicant intake and end-to-end review/conversion workflow is not connected.
- Parent/teacher/student portal pages, notifications, notices, homework, leave requests and localization foundations.

## Confirmed gaps and risks

1. **Runtime selection:** PHP 8.3 is first on PATH although PHP 8.4.27 is available. Composer declares PHP `^8.4`; do not lower it.
2. **Contact inquiries:** `ContactController` validates, logs the submitted data and flashes success. It has no durable inquiry record or staff inbox. The user selected tenant-specific domains for routing, but `Tenant` has no domain field and unauthenticated requests do not establish a tenant. A domain-to-tenant mapping and controlled configuration/verification path are prerequisites; no hostname assumption was made.
3. **Branch scope:** `BranchScope` currently includes rows whose `branch_id` is null for branch users, and repository search found no model registering the scope. `StudentAccess` separately enforces branch equality for students. The intended policy for unassigned rows must be centralized and tested.
4. **Academic pivots:** current academic pivots duplicate `tenant_id` but use independent foreign keys; tenant-composite reference integrity is not enforced in the database. Validate writes and plan safe constraints after checking legacy data.
5. **Admission lifecycle:** admission models and settings are present, but no public application route/form and administrative review/conversion route set was found. The current admission navigation is staff-entered student admission.
6. **Distinct Quran programs:** Hifz is represented. A separate Nazra lesson/progress workflow and a configurable Dars-e-Nizami curriculum/lesson diary are not present in the reviewed route/model inventory.
7. **Accounting breadth:** fees form a subledger, not double-entry accounting. There is no verified general ledger, chart of accounts, trial balance, reconciliation, restricted Islamic fund ledger or period close.
8. **Branch coverage:** branch fields exist on key records, but audit coverage is incomplete for every export, nested ID, download and background job. Negative isolation tests need expansion.
9. **Testing breadth:** there is a broad Laravel feature-test suite for core workflows, tenant and authorization behavior; there is no systematic React interaction/viewport test suite configured.
10. **Migrations:** 54 files include 2027-dated filenames and duplicate 2026_12_02 timestamps. Never rename a migration until deployed application is known; use additive migrations for future changes.

## Review coverage and limitations

The review inspected application models/controllers/middleware/requests/policies/services, migration inventory, routes, frontend page inventory and existing Pest tests; it sampled key tenancy, admission, contact and academic-pivot implementations and ran baseline commands. The pre-existing root `AUDIT_REPORT.md` contains a longer static audit and issue inventory. This pass did not inspect every line of every React component, did not connect to a confirmed production MySQL instance, did not inspect private `.env` values, and did not certify deployment, backups, accessibility, mobile or Urdu RTL behavior.

## Priorities

1. Standardize supported PHP 8.4 in Laragon, CI and developer commands; rerun baseline.
2. Confirm database target and applied migration ledger; test fresh install and upgrade on disposable databases.
3. Close branch/tenant relationship gaps and add negative security regression tests.
4. Persist contact inquiries with authorized administration and clear delivery states.
5. Implement applicant intake/review/conversion using existing admission entities and transactions.
6. Build dedicated Nazra and configurable Dars modules only after domain/configuration decisions are documented.
7. Treat accounting, Zakat and other restricted funds as a distinct compliant ledger design requiring explicit approval before posting rules are chosen.

See `ARCHITECTURE.md`, `MADRASA_WORKFLOWS.md`, `IMPLEMENTATION_ROADMAP.md`, `DATABASE_CHANGES.md`, `SECURITY_AUDIT.md`, `TEST_REPORT.md` and `DEPLOYMENT_GUIDE.md` for details.
