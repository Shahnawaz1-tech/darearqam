# Architecture

## Current stack

- Laravel 13.17, PHP `^8.4`, Eloquent, Fortify and Inertia Laravel 3.
- React 19, TypeScript, Tailwind CSS 4, Radix UI and Vite Plus.
- SQLite as the default development/test configuration; MySQL-compatible production configuration.
- Laravel Reverb/Echo for realtime capability; queue and notification primitives are present.

## Request flow

Browser requests enter `routes/web.php` or `routes/api.php`, then Laravel middleware establishes appearance, tenant context, locale, Inertia shared props and authentication/role gates. Controllers under `app/Http/Controllers` validate requests, apply policies and use Eloquent models/services. Inertia pages in `resources/js/pages` render the response; generated Wayfinder actions provide typed route helpers. `TenantContext` is the shared tenant boundary. `BelongsToTenant` adds a query scope and prevents cross-tenant model create/update/delete operations.

## Domain areas in the repository

- Identity and tenancy: `Tenant`, `Madrasa`, `Branch`, `TenantMembership`, `User`, middleware and scopes.
- Student lifecycle: `Student`, `StudentGuardian`, `StudentEnrollment`, status history, admission/account services and private documents.
- Academics: sessions, classes, sections, subjects, exams/results, timetable, courses/homework.
- Quran education: Hifz enrollment, daily logs and monthly summaries.
- Operations: student/staff attendance, QR credentials, offline sync and attendance alerts.
- Finance: fees, invoices, payments, discounts and reversals.
- Documents and communication: certificates, notices, threads, contact form and notifications.
- Portals: admin, teacher/staff, student and linked-parent views.

## Data ownership and access

Tenant-scoped models should be accessed inside `TenantContext`; tenant ownership is enforced by global scopes and model lifecycle guards. Policies and tenant-role middleware provide action checks. Student visibility is additionally centralized in `StudentAccess`, which checks tenant context and branch or teacher assignment. Do not treat the unused `BranchScope` as effective protection. Any future branch-scoped model must add explicit scope/policy coverage and tests. Parent endpoints must prove a guardian-to-child link.

## Frontend organization

Pages are grouped by operational role/module under `resources/js/pages`; reusable elements live in `resources/js/components` and layouts. Existing mobile-specific admin screens cover selected flows. Locale and direction support exist but require visual verification for each page. Permission checks in React improve usability only; server policies remain authoritative.

## Data and migration conventions

Schema evolves through timestamped Laravel migrations. The current history has 54 migration files, older and newer student/session structures, duplicate timestamps and 2027-dated files. Preserve applied migration names. Add follow-up migrations, inspect deployed migration ledgers first, and test both clean install and upgrade on disposable databases. New tenant relationships should include application validation and database constraints where a safe composite-key design is feasible.

## Current architectural boundaries

Fees are not general accounting; Hifz is not a generic Quran-lesson model; admission catalogs/settings do not constitute applicant intake; parent access is linked-child access, not general student search. No separate verified Nazra domain or Dars curriculum hierarchy is established yet. Keep future modules distinct and configurable rather than assuming one institution's curriculum or religious/financial rules.
