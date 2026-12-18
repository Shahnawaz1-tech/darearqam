# Madrasa Management System Deep Review

**Review date:** 18 December 2026  
**Scope:** Current Laravel/React checkout, routes, core models/controllers, authorization and selected workflow tests.  
**Limit:** Static review plus route discovery and TypeScript checking. A live database and browser were not available for a full operational or responsive audit.

## Current baseline

- Laravel 13, PHP `^8.4`, React 19, TypeScript, Inertia and Tailwind.
- PHP 8.4.27 route discovery completed and reported **192 routes**.
- `npm run types:check` passed.
- `app/Models/Scopes/BranchScope.php` passed PHP 8.4 syntax validation after tightening its branch predicate.
- No migration was run. Prior project notes record the configured local MySQL server as unreachable and PHPUnit bootstrap as blocked by workspace readability. Those conditions need a fresh check before release.
- The working tree contained pre-existing changes before this review. They were preserved.

## What is already connected

The project has a broad operational core: tenant membership and authorization; student records, enrollment history, transfer/promotion and guardian links; sessions, classes, sections, subjects and syllabus coverage; student and staff attendance, QR and offline sync; fee invoices, payments, discounts and reversals; exams, marks, publication and result access; Hifz logging; teacher, student and parent portals; notices, documents and contact inquiries.

The public contact form now writes tenant-scoped inquiries and authorized staff can triage them in an inbox. Earlier audit statements that contact submissions are log-only are stale.

## Findings and priorities

### High: applicant admission lifecycle is still disconnected

Admission catalogs, application/document/audit models and schema exist, while the public applicant submission, private document upload, staff review queue, decision history and approved-application-to-student conversion are not connected. Staff-entered admission works, but it does not consume applicant records. The public website's admission CTA still leads into the general contact experience.

**Next implementation:** add a tenant-resolved public application form with server-side catalog validation and private uploads; build a role-protected review queue/detail view; record every transition; and convert approved records to student, enrollment and guardian records in one retry-safe transaction. Keep manual admission available. Conversion should reuse the existing capacity, academic-window, roll/admission number and account-provisioning rules.

### High: branch isolation is explicit in some paths, not a universal model guarantee

`StudentAccess` correctly fails closed for invalid branch assignments and handles student visibility. Other controllers and exports still need a route-by-route audit. `BranchScope` is not registered on the models inspected, so it currently provides no general protection. Its predicate was changed to exclude unassigned records if it is later applied; null branch assignment must not grant access.

**Next implementation:** inventory every branch-admin read, nested-resource, mutation and export; enforce branch checks at those boundaries; add negative tests for other-branch and unassigned IDs. Register a global scope only after confirming it will not break admin-wide queries and trusted jobs.

### High: distinct Quran learning workflows are incomplete

Hifz tracking is implemented. A separate Nazra lesson/progression workflow with teacher verification, Tajweed assessment and Para completion is absent. There is no equivalent configurable Dars-e-Nizami book/chapter/lesson diary path; current academic and syllabus tools provide foundations only.

**Next implementation:** model these programs separately from Hifz and general attendance, and confirm institution-specific completion and grading rules before adding transitions or certificates.

### Medium: finance is a fee subledger, not institutional accounting

The fee module supports invoices, collections, discounts and reversals. It does not provide a general ledger, cashbook reconciliation, period close or restricted Zakat/donation fund accounting. Do not present fee balances as full accounting statements.

**Next implementation:** obtain the institution's approved chart of accounts and posting rules before creating accounting tables or posting automation.

### Medium: release and responsive confidence are incomplete

Route discovery and TypeScript checking passed, but they do not establish database migration compatibility, full Pest results, or phone/tablet/RTL usability. The earlier test report records MySQL connection and PHPUnit bootstrap blockers. A new supported-runtime release pass remains necessary.

**Next verification:** bring up the intended disposable database, run fresh-install and upgrade migrations, execute the existing PHP suite, build the frontend, and inspect critical workflows at phone/tablet/desktop widths in English and Urdu. Include attendance scanning, fees, admission, printing and RTL forms.

## Change made in this review

`BranchScope` no longer includes rows with `branch_id = null` for branch-scoped users. This closes an unsafe predicate if the scope is applied. Since the scope is dormant, this is a defensive correction and not a claim that branch-wide isolation is complete.
