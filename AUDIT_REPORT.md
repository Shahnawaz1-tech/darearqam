# Dar-e-Arqam Madrasa Management SaaS — Technical Audit

**Audit date:** 10 December 2026  
**Scope:** Read-only source review of the checked-out repository at `D:\darearqam`.  
**Method:** Folder inventory, static inspection of routes/middleware/controllers/models/requests/policies/migrations/React pages and tests, plus attempted Laravel route inspection. No source was changed and no test suite was run.

## Executive assessment

This is a substantial Laravel 13 + React 19 + TypeScript + Inertia application, not a blank starter. It already implements core student administration, staff and role access, attendance, fees, academic sessions, subjects/classes/sections, Hifz, student and parent portals, notices, authentication, tenant switching, offline attendance, QR cards, and localization.

The main concern is release confidence and feature completeness at the edges: the installed CLI is PHP 8.3.33 while the app declares PHP ^8.4; route enumeration could not run and emitted a parser error attributed to `Request.php:119`, so runtime validation is blocked. The newer admission application/document schema is currently disconnected from any application workflow; the public contact form only logs submissions. Tenant isolation is intentionally enforced in many critical paths, but branch-level protection is implemented inconsistently and deserves explicit tests.

**Overall status:** Broadly implemented, but not release-verified; several advertised workflows remain partial.  
**Confidence:** High for cited static findings; limited for runtime, visual responsive behavior, and integrations that depend on deployment configuration.

## A. Complete module inventory

| Module | Main implementation | Source-level status |
|---|---|---|
| Public site, notices, gallery, public statistics | `WelcomeController`, `resources/js/pages/welcome.tsx`, public content models | Functional read-only content when a public tenant is configured |
| Contact/demo request | `ContactController`, welcome contact section | Partial: validation and success response work; submission is only logged |
| Public result lookup | `ResultController`, welcome results section | Functional read-only lookup for published latest results |
| Authentication and account lifecycle | Fortify, auth controllers/pages, approval controllers | Functional, with email/queue delivery dependent on deployment |
| Tenant/workspace management | `TenantController`, `TenantContext`, workspace dashboard | Functional create/switch/member flows, subject to tenant-role constraints |
| Admin dashboard and search | `DashboardStatsController`, `GlobalSearchController`, notifications | Functional aggregate and search surfaces; dependent on query data and tenant scope |
| Students/admissions (student-record workflow) | Student controllers, requests, models, policies, enrollment and profile pages | Functional for staff-entered student admission, CRUD, documents, promotion/transfer, and accounts |
| Admissions (application intake workflow) | `AdmissionApplication`, `AdmissionDocument`, catalogs/settings | Non-functional as an applicant workflow: application persistence models exist, but no submission/review controller or public application form is wired |
| Classes, sections, academic sessions, subjects | Admin controllers/pages, pivots, policies | Functional CRUD and assignment flows at source level |
| Student attendance and reporting | `AttendanceController`, `AttendanceService`, reports, React admin attendance | Functional with bulk entry, history/export, branch/student access checks |
| QR attendance and ID cards | `AttendanceQrController`, credential service, scanner and ID-card pages | Functional at source level; camera and printer experience require device/browser verification |
| Offline attendance | `OfflineAccessController`, sync controller, PWA service worker, IndexedDB store | Implemented with enrollment, token sync, date window and idempotency; browser/device verification not performed |
| Staff attendance | Staff attendance controller/service/policies | Functional for recorded attendance and exports |
| Fees and financial ledger | Fee controller, invoice/payment/discount/reversal models and pages | Functional for creating fees, collecting/reversing payments, discounts, and exports; not a full accounting/general-ledger module |
| Exams/results/report cards | Exam controller, models, public result lookup and student portal | Functional create/marks/publish/read; downloadable report cards are CSV, not designed PDF documents |
| Hifz tracking | Admin/teacher controllers, log/enrollment/summary models and pages | Functional at source level, including daily logs and exports |
| Teacher workspace | Teacher dashboard, actions, subject/Hifz pages | Partially functional: key operational flows exist; static `role-dashboard` is an orphan page with “coming soon” content |
| Student portal | Student dashboard/controllers/pages, downloads, submissions, leave/messages | Functional read and several submission actions; confirm all dashboard widget forms and data are reachable through role navigation |
| Parent portal | Parent dashboard and child pages, authorization tests | Functional read-only child summary; no parent-facing actions beyond viewing are apparent |
| Notices, notifications, localization | Admin CRUD, notification controller, locale middleware and frontend dictionaries | Functional at source level; realtime broadcast requires configured Reverb/Pusher and worker |
| Profile/security/settings | Settings controllers and pages | Functional profile, password, 2FA/security UI at source level |
| PWA/offline shell | service worker, offline setup and runtime components | Implemented, but production cache/update behavior requires installed-device validation |
| Mobile UI | Responsive layouts and dedicated mobile screens for admin dashboard, students, attendance, fees, profile | Implemented in targeted modules; actual cross-device visual audit was not possible |

## B. Fully functional modules (source-level)

These have corresponding UI, routes/controllers, validation or authorization, and persistence/model support: authentication and settings; tenant switching; core student CRUD and account linking; class/section/session/subject management; attendance entry and export; fee payment ledger; notices; teacher/student/parent dashboards; QR/offline attendance; Hifz logging; published results lookup.

“Functional” here means there is a complete source path, not that I verified runtime behavior in a configured browser/database.

## C. Partially functional modules

- **Applicant admissions:** The ordinary admin-entered student admission flow works through `StudentController`; the separate `AdmissionApplication` and document intake workflow does not have end-user routes.
- **Contact requests:** Stored in application logs only; no durable lead record or guaranteed delivery.
- **Role landing page:** `role-dashboard.tsx` contains static “coming soon” cards and notice strip, but `DashboardController` routes active roles to real role dashboards. This page/controller pair appears stale and unregistered.
- **Public content management:** Public tables and seeders exist, while no dedicated editor pages/controller routes were identified in this route inventory. Confirm whether content is intentionally seeded/configured out-of-band.
- **Realtime alerts:** Backend queues and notifications exist; delivery depends on configured mail/SMS/WhatsApp providers, queue workers, and broadcast server.

## D. Non-functional modules

- **AdmissionApplication submission/review workflow:** model/schema only; no route/controller/frontend caller found for creating, reviewing, approving, rejecting, or uploading an application.
- No other module is conclusively wholly non-functional from source inspection. The stale role-dashboard is non-functional as an active feature page, but it is not routed by the current dashboard entry point.

## E. Verified missing features and issues

Each item states the observed behavior, impact, responsible files, implementation, expected result, and priority.

### 1. Runtime uses PHP below the declared application requirement — **Critical**

- **What is wrong:** `composer.json` requires PHP `^8.4`, but the available CLI reports PHP 8.3.33. Attempting `php artisan route:list --except-vendor` fails before listing routes with a parser error attributed to `Request.php:119`.
- **Why it matters:** The current environment cannot reliably boot the app or enumerate registered routes. A deployment using the same PHP version is outside the declared support range. The error’s exact underlying cause was not isolated because the CLI/dependency environment is inconsistent; the reported line itself is only a diagnostic location.
- **Files:** `composer.json`; runtime output from `php artisan route:list`.
- **Implement:** Run Composer install, route listing, migrations, static analysis, build and tests under the declared PHP 8.4+ runtime; diagnose the parser error there before release. Keep PHP version pinned consistently in developer/CI/deployment environments.
- **Expected result:** Reproducible app boot and route/test/build verification on the supported version.

### 2. Admission application schema has no workflow integration — **High**

- **What is wrong:** `AdmissionApplication`, `AdmissionDocument`, audit logs, catalogs and migrations define a separate applicant intake system, but repository references show only catalog settings/dependency checks. There is no application CRUD/review controller, route, or public form in `welcome.tsx`. The “Request an admission form” CTA links to `#contact`.
- **Why it matters:** Configured admission catalogs and application tables do not produce a usable online admission workflow; applicants can only reach the generic contact request and staff use the existing student-record form.
- **Files:** `app/Models/AdmissionApplication.php`, `app/Models/AdmissionDocument.php`, `database/migrations/2026_12_09_103630_create_admission_management_tables.php`, `app/Http/Controllers/Admin/AdmissionSettingsController.php`, `resources/js/pages/welcome.tsx:617-639`, `routes/web.php`.
- **Implement:** Add an explicit public application submission/upload flow, tenant-bound review queue and detail page, approve/reject transitions, audit logging, safe document storage/download, and conversion/linking to a Student record. Or remove/rename the unused schema if this workflow is intentionally deferred.
- **Expected result:** Applicants can submit; authorized staff can review and convert applications without confusing the process with manual student creation.

### 3. Contact form discards submissions after logging — **High**

- **What is wrong:** The action validates input, writes a log entry, and flashes success. It does not persist a contact lead or send a notification.
- **Why it matters:** A successful UI response implies the madrasa received a request, but log retention/monitoring is not a reliable business inbox; leads can be missed.
- **Files:** `app/Http/Controllers/ContactController.php`; contact form in `resources/js/pages/welcome.tsx`.
- **Implement:** Persist a tenant-associated contact request or dispatch a queued mail/CRM notification; show success only after durable acceptance and add spam/rate controls appropriate for the endpoint.
- **Expected result:** Every confirmed request is retrievable and routed to a responsible team.

### 4. Branch scoping helper is not applied as a model scope — **High (isolation assurance)**

- **What is wrong:** `BranchScope` contains filtering behavior but repository usage shows it is never registered on a model. It also includes `orWhereNull('branch_id')`, which intentionally exposes unassigned records to branch users if later applied. Current explicit student checks use `StudentAccess`, but other model queries must each implement their own branch restriction.
- **Why it matters:** Tenant scope alone prevents cross-school reads, but branch users can see cross-branch records if any controller forgets its explicit branch predicate. A dormant helper can falsely suggest global protection exists.
- **Files:** `app/Models/Scopes/BranchScope.php`; compare `app/Support/StudentAccess.php`, `app/Http/Controllers/Admin/StudentSectionController.php`, `app/Http/Controllers/Admin/AttendanceController.php`.
- **Implement:** Decide and document null-branch semantics, centralize branch scoping for all branch-owned models/queries, and add cross-branch tests for every read/export/write path. Do not rely on an unused scope.
- **Expected result:** Branch users can neither view nor mutate another branch’s records, with explicit and tested treatment of unassigned rows.

### 5. New multi-tenant foreign keys do not enforce same-tenant ownership — **High (data integrity)**

- **What is wrong:** New pivot tables such as `class_academic_session`, `class_subject`, and `teacher_subject` carry `tenant_id` and have single-column foreign keys to parent rows. Those FKs ensure referenced IDs exist but do not ensure the class/session/subject/teacher referenced belongs to that same tenant.
- **Why it matters:** A future buggy write or manual import can create cross-tenant associations that bypass normal scoped reads and contaminate reports.
- **Files:** `database/migrations/2027_12_02_000001_create_academic_management_pivots.php`; related models/controllers such as `app/Http/Controllers/Admin/ClassController.php`.
- **Implement:** Add tenant-composite uniqueness and composite foreign-key constraints where supported, and validate tenant ownership at write boundaries/imports.
- **Expected result:** The database rejects cross-tenant pivots even if application validation regresses.

### 6. Future-dated schema migrations are already in the active migration set — **Medium**

- **What is wrong:** As of 10 Dec 2026, migrations dated 2027-01 and 2027-12 are present. Laravel runs migrations by filename order rather than waiting until the date, but these filenames are misleading and place important schema changes far beyond the surrounding migration chronology.
- **Why it matters:** Operators and reviewers may assume those changes are future releases; release sequencing and rollback expectations become harder to understand.
- **Files:** `database/migrations/2027_01_01_000001_extend_attendance_tables.php`, `database/migrations/2027_01_02_000001_extend_subjects_table.php`, `database/migrations/2027_12_02_000001_create_academic_management_pivots.php`, `database/migrations/2027_12_03_000001_backfill_academic_session_foreign_keys.php`, `database/migrations/2027_12_04_000001_create_student_roll_sequences_table.php`.
- **Implement:** Before a production migration has shipped, align filenames/order with the actual intended deployment sequence and verify fresh-install plus upgrade paths. After migrations ship, preserve migration history and use follow-up migrations rather than renaming applied files.
- **Expected result:** Fresh and upgraded databases reach the same schema in an understandable order.

### 7. Public result lookup accepts multiple identifiers with ambiguous matching — **Medium (privacy/accuracy)**

- **What is wrong:** `ResultController` matches each supplied value against either roll/admission number and returns data only if exactly one student matches. It does avoid returning ambiguous matches and throttles the endpoints, which are good safeguards.
- **Why it matters:** Reusing admission number as both accepted fields can make the two-factor lookup less independent than a distinct roll + registration pair, and published result data includes student name, father name, class and marks.
- **Files:** `app/Http/Controllers/ResultController.php`; routes in `routes/web.php`; UI in `resources/js/pages/welcome.tsx`.
- **Implement:** Require distinct identifiers drawn from genuinely distinct fields (e.g., roll plus registration number), avoid substituting admission number for both, review minimum disclosure, and add tests for duplicate/ambiguous identifiers.
- **Expected result:** Public lookups are harder to enumerate and cannot accidentally identify the same student using one credential twice.

### 8. Financial/reporting terminology and output are narrower than the UI suggests — **Medium**

- **What is wrong:** Exam report-card endpoints produce CSV downloads, while the UI labels the action as report card/print. The fee module implements invoice/payment/reversal/discount but no general ledger, reconciliation or accounting-period close was found.
- **Why it matters:** Users may expect a printable report card or complete accounting output; CSV is not a polished student-facing document and fee balances alone are not a full accounting record.
- **Files:** `app/Http/Controllers/Admin/ExamController.php:106-154`, `app/Http/Controllers/Admin/ExamController.php:155-197`, `app/Http/Controllers/Admin/FeeController.php`, `resources/js/pages/admin/student-profile.tsx` and student results pages.
- **Implement:** Align labels with delivered formats or add designed PDF report cards; if financial accounting is in scope, add reconciliation, cashbook/ledger and period close as separate capabilities.
- **Expected result:** Output and accounting scope match user expectations.

### 9. Stale role dashboard advertises unavailable features — **Low**

- **What is wrong:** `role-dashboard.tsx` renders “coming soon” cards and a notice; the controller is not referenced by `routes/web.php`, and the active `DashboardController` redirects to operational dashboards.
- **Why it matters:** The file can be accidentally reconnected and send users to a dead-end or create confusion for future developers.
- **Files:** `app/Http/Controllers/RoleDashboardController.php`, `resources/js/pages/role-dashboard.tsx`, `app/Http/Controllers/DashboardController.php`.
- **Implement:** Remove only after confirming no external route uses it, or connect it to real role-specific actions and remove obsolete placeholder copy.
- **Expected result:** No shipped dashboard presents stale “coming soon” UI.

### 10. Responsive verification is incomplete — **Medium (verification gap)**

- **What is wrong:** Code contains targeted mobile screens for dashboard, students, attendance, fees and student profile, while other pages rely on responsive Tailwind classes. Source inspection cannot establish viewport clipping, RTL behavior, camera/print usability, keyboard focus, or tablet breakpoints.
- **Why it matters:** This is a user-facing SaaS with dense tables, dialogs, filters and forms; code-level breakpoints alone cannot validate touch usability or real layout behavior.
- **Files:** `resources/js/layouts/mobile/MobileAppLayout.tsx`, `resources/js/components/mobile/screens/*`, `resources/js/pages/admin/*.tsx`, `resources/js/pages/welcome.tsx`, `resources/css/app.css`.
- **Implement:** After PHP/build verification is restored, run browser checks at phone/tablet/desktop widths in English and Urdu/Arabic, with long labels, large tables, dialogs, forms, scanner and print flows. No concrete visual defect is asserted by this static audit.
- **Expected result:** Evidence-based responsive sign-off rather than inferred responsiveness.

## F. Backend and API review

- Routes live in `routes/web.php`, `routes/settings.php`, and `routes/api.php`. Most admin paths are grouped by `RequireTenantRole`; several controller actions also call policies/Gates and tenant-specific validation.
- Global web middleware in `bootstrap/app.php` applies appearance, tenant context, locale, Inertia sharing, and asset preloading. The API offline sync endpoint uses a device token rather than session auth by design; its operation validation and date/role checks are in `OfflineAttendanceSyncController`.
- Only a small subset of validation uses dedicated Form Requests; most admin writes validate inline. This is not automatically insecure, but makes the request contract harder to reuse and test consistently.
- Public result endpoints are throttled; contact is throttled. Account/profile/security routes use auth and appropriate active/verified middleware as configured.
- Audit did not find a universal policy/branch check on every route by static scan. Confirm exported and nested-resource endpoints with automated isolation tests before release.

## G. Frontend wiring review

- Core routes generally have matching page and controller integrations: students, classes, sections, sessions, subjects, attendance, fees, notices, Hifz, settings, portals and offline setup.
- `welcome.tsx` admission CTA points to the contact section; no online application form submit path is present.
- Contact form wiring is real but the backend behavior is log-only.
- Mobile layouts are real for five admin screens and attendance. There are reusable mobile components; do not assume every screen has a dedicated mobile implementation.
- No systematic automated test suite for React interactions, accessibility or viewport layouts was found in `package.json` scripts/dependencies.

## H. Database and migrations review

- Migrations define tenant ownership on most major record tables and frequently add indexes, unique constraints and foreign keys.
- There is a mixture of legacy and current schema architecture (legacy student admission fields alongside new application records, legacy class/session strings alongside academic-session IDs).
- New academic pivot tables duplicate `tenant_id` but lack composite tenant ownership constraints (finding 5).
- Future-dated migration filenames complicate rollout visibility (finding 6).
- Verify MySQL-specific behavior for migration alterations, index names, generated foreign-key constraints, and rollback on the production MySQL version. The local test config declares SQLite, but no migrations were executed in this audit.
- No schema dump or live schema inspection was used; findings are from migration sources only.

## I. Security review

Positive controls observed: tenant global scopes and tenant-owned create/update/delete guards; signed verification links and throttling; password hashing/Fortify; encrypted admission identifiers with hidden fields; private student file serving with tenant path checks; hashed device tokens; offline sync date window and deduplication; explicit parent-child authorization tests; safe CSV helpers.

Residual risks/verification items: branch-level data isolation is not globally enforced (finding 4); cross-tenant relationships are not DB-enforced for new pivots (finding 5); public result lookup uses student identity data and should use independent identifiers (finding 7). No credentials or secret values were copied into this report.

## K. Advanced feature recommendations

1. Complete applicant lifecycle: application intake, document validation, review queues, audit trail, approval-to-student conversion and guardian portal credentials.
2. Build reports as first-class artifacts: attendance/fee collections by branch/session, PDF report cards, export jobs for large tenants, and reconciliation.
3. Add tenant/branch security regression matrix covering direct URLs, exports, nested IDs, offline sync, and membership removal.
4. Add operational readiness: queue/reverb health checks, failed-job alerts, scheduled backups/restore exercises, structured audit retention, and tenant onboarding health.
5. Add academic analytics: progression/retention, attendance risk, Hifz progress cohort summaries and parent notifications, with explicit privacy controls.
6. Add frontend end-to-end coverage for critical admission, attendance, fee payment and role workflows plus RTL/mobile accessibility checks.

## L. Priority classification and phased roadmap

### Critical
- Align runtime/CI/deployment on PHP 8.4+ and make route discovery succeed (finding 1).

### High
- Complete or explicitly defer the admission application workflow (finding 2).
- Give contact submissions durable handling (finding 3).
- Close branch-isolation assurance and add cross-branch tests (finding 4).
- Enforce tenant-consistent database relationships (finding 5).

### Medium
- Clarify migration release ordering before production rollout (finding 6).
- Strengthen public result identity checks (finding 7).
- Align report formats and accounting scope (finding 8).
- Perform real responsive checks (finding 10).

### Low
- Retire/reconnect the stale role dashboard (finding 9).

### Phased development roadmap

**Phase 0 — Environment and release baseline**
- Provision PHP 8.4+, reinstall dependencies from lockfiles, explain/fix route discovery failure.
- Run route list, migrations on a fresh MySQL database, build, static analysis, and the existing test suite in CI.
- Record baseline results before feature work.

**Phase 1 — Isolation and data integrity**
- Create tenant/branch access matrix for admin, branch admin, accountant, teacher/staff, student and parent.
- Add negative tests for cross-tenant and cross-branch reads, writes, exports, nested IDs and offline sync.
- Add composite tenant relationship constraints using safe migrations and validate existing records.

**Phase 2 — Close the advertised workflow gaps**
- Implement applicant admission lifecycle and secure document handling, or remove/defer the application schema and CTA.
- Persist/dispatch contact inquiries and add observable delivery outcomes.
- Define public result lookup requirements and tighten identity matching.

**Phase 3 — User-facing output and responsive quality**
- Deliver designed report cards/print styles and clarify financial reporting scope.
- Verify phone/tablet/desktop and RTL/LTR flows with camera, dialogs, large tables and keyboard access.
- Remove or complete the stale placeholder role dashboard.

**Phase 4 — SaaS operations and advanced features**
- Add queue/realtime/backup/restore monitoring, export jobs, operational audit retention, and onboarding checks.
- Add analytics and parent alerts only after permissions, data retention and delivery behavior are specified.

## Final summary

The codebase has a strong and unusually broad functional base for a madrasa management product. The core operational modules are connected across Laravel, Inertia and React, and the code contains meaningful tenant protections, business workflows and targeted tests. The biggest present risk is that the project cannot be verified in the current runtime because the environment does not meet its PHP requirement. The most obvious product gap is that the new admission application tables/settings are not connected to an applicant intake and staff review workflow; contact requests also do not reach a durable inbox.

**Recommended next development phase:** Phase 0 first—establish a clean PHP 8.4 CI/runtime baseline and get route listing, fresh MySQL migrations, build, static analysis and tests passing. Then proceed directly to Phase 1 isolation testing.
