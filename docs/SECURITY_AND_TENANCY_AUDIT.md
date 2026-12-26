# Security and Tenancy Audit

Audit date: 22 December 2026. Branch: `shan_darearqam`, commit `1ca4bda`. No application code, migration or database record was changed.

## How to read this document

| Evidence label | Meaning |
|---|---|
| **Reproduced** | A throwaway test, kept outside the project and run on an in-memory SQLite database, showed the behaviour through real HTTP routes. |
| **Code review** | Read in the source, not executed. |
| **Unverified** | Could not be checked. The reason is given. |

`.env` was not opened. Laravel does load it at boot, so every database, mail, cache and messaging setting was overridden for the runs. The live database, production server, MySQL behaviour and dependency advisories were not checked.

## Summary

Basic isolation between madrasas is good. Ten direct attempts by one madrasa's owner to open or change another madrasa's records were all refused (nine 404, one 403). The serious weakness is that **user accounts are global while each madrasa's admins can edit them**. That turns ordinary admin screens into a way to take over accounts belonging to other madrasas.

| ID | Severity | Finding | Evidence |
|---|---|---|---|
| SEC-01 | **Critical** | Any verified user can take over another madrasa's account, including an owner or platform admin | Reproduced |
| SEC-02 | **High** | A madrasa admin can demote and remove the owner | Reproduced |
| SEC-03 | **High** | Any teacher can change the login email of, or remove, any student or parent in the madrasa | Reproduced |
| SEC-04 | **High** | A teacher can change published marks with no audit record, and can publish exams | Reproduced |
| SEC-05 | **High** | A branch admin without a branch sees every person, with usable QR codes, on the ID card page | Reproduced |
| SEC-06 | Medium | Branch admins see other branches' class names in classes, sections and result-card filters | Reproduced |
| SEC-07 | Medium | Suspending a user in one madrasa disables the account everywhere | Code review |
| SEC-08 | Medium | Anyone who registers can create a madrasa, with no approval or subscription | Reproduced |
| SEC-09 | Medium | Account and madrasa enumeration | Code review |
| SEC-10 | Medium | Temporary passwords are emailed in plain text | Code review |
| SEC-11 | Medium | Contact inquiries, notices and some report figures are not limited by branch | Code review |
| SEC-12 | Medium | No browser security headers on normal pages; proxy and host trust not configured | Code review |
| SEC-13 | Low | Classes with no branch are open to every branch admin | Code review, rule to confirm |
| SEC-14 | Low | Legacy `users.role` is still read by a policy path | Code review |
| SEC-15 | Low | Two-factor authentication is not enabled | Code review |

**Update, phase 1a:** the email change step of SEC-01, and SEC-02, are fixed in the working tree (see [progress](IMPLEMENTATION_PROGRESS.md)). Phase 1b then added invitations, so adding an account now needs its owner's consent. The text below describes commit `1ca4bda`.

**Update, phase 1c (part):** SEC-03 and SEC-04 are fixed in the working tree. Teachers can no longer edit, remove, suspend or reactivate accounts, or change published marks. They can still add student and parent accounts and review new sign-ups; the project owner decided to keep this.

**Update, 26 December 2026:** SEC-12 is fixed in the working tree. While checking it, a worse gap was confirmed and closed: the site answered to any host name, so a password-reset email asked for under a foreign name carried a link to that name, which would have handed over the reset code. In production only the address in `APP_URL` and the madrasas' own addresses are answered now, a forwarded host name is never believed, and visitors' addresses are taken only from the proxies in `TRUSTED_PROXIES`. Every page carries a content security policy, so a script that gets into a page as text does not run. Settings are in `config/security.php`; tests in `SecurityHeadersTest`.

## Findings

### SEC-01 Critical: cross-madrasa account takeover

Reproduced sequence:

1. An ordinary verified user posts to `/tenants` and becomes owner of a new madrasa.
2. They add the victim by email as a "student". Only `exists:users,email` is checked (`app/Http/Controllers/TenantController.php:71`). The victim is not asked.
3. They change the victim's email to an address they control (`app/Http/Controllers/Admin/UserManagementController.php:140`).
4. They request a password reset to that address and set a new password.

In the test the victim was the owner of another madrasa and a platform admin. The password changed, both roles stayed in place, and the new email was still marked verified. `StaffController::update` can also change a member's email.

**Required fix**
- Adding an existing user must create an invitation that the user accepts.
- A madrasa admin may edit madrasa-specific details only. Email and password belong to the account holder.
- Any email change must clear `email_verified_at`, require confirmation from the new address, and notify the old one.
- Accounts that belong to another madrasa, or are platform admins, must never be editable by a madrasa admin.

**Before release:** check for users who belong to more than one madrasa, or whose email changed unexpectedly. This needs access to the real data and was not done.

### SEC-02 High: admin can demote and remove the owner

`PATCH` and `DELETE /admin/staff/{staff}` check only that the target is a member. In the test an admin changed the owner to `member`, changed the owner's email, and then removed the owner. `TenantController` already has the right guards, and they should be shared.

### SEC-03 High: teachers can edit and remove student and parent accounts

A teacher with **no assigned class** changed a student's login email and removed a parent from the madrasa. Teachers can also approve or reject registrations. Combined with password reset, a teacher can take over any student or parent account. Confirm with the madrasa whether teachers should manage accounts at all; the safe default is no.

### SEC-04 High: published results can be changed silently

`POST /teacher/marks` (`app/Http/Controllers/Teacher/ActionController.php:85`) changed a published mark from 20 to 99 with zero audit rows. The same endpoint published another exam without creating result summaries, which report cards need. The admin path has a lock and an audit table, and this route bypasses both. The three tests for that lock currently fail during setup, so **the lock has no working automated protection**.

### SEC-05 High: ID card page fails open

`app/Http/Controllers/AttendanceQrController.php:41,47,78` applies the branch filter only when a branch exists. A branch admin with no branch therefore sees everyone. The students page handled the same user correctly and showed nothing. Opening the page also writes new QR credentials, although it is a GET request.

Current exposure is limited, because no screen assigns the branch admin role or a branch (see BUG-05 in the master audit). It becomes active as soon as branches are switched on.

### SEC-06 Medium: class lists cross branches

A branch admin saw another branch's class on `/admin/classes`, `/admin/sections` and `/admin/documents/result-cards`. Reports and contact inquiries did not show that class name.

### SEC-07 Medium: global suspension

Suspension and approval set `users.is_active`, a global column. One madrasa can lock a person out of another. Suspension should be stored on the membership.

### SEC-08 and SEC-09 Medium: open creation and enumeration

- There is no approval, limit or plan check when a madrasa is created. This also enables SEC-01.
- Adding a member reveals whether an email is registered.
- The registration page sends every madrasa's id and name to guests (`app/Providers/FortifyServiceProvider.php:115`).

### SEC-10 to SEC-15

- **SEC-10:** Admission emails contain the temporary password. Use the password setup link already used for teachers.
- **SEC-11:** Decide which notices, inquiries and report totals are madrasa-wide, then enforce it on the server.
- **SEC-12:** Private file downloads send good headers. Normal pages have no frame protection, content security policy or HSTS set by the application, and pages did load inside frames in the local copy. No trusted proxy or host configuration was found. A production web server could add some of this; that is unverified.
- **SEC-13:** Confirm whether "no branch" means shared or unassigned. `CLAUDE.md` requires that unassigned records are not exposed without an approved policy.
- **SEC-14:** Nothing found in `app` or `database` sets `users.role` to a branch staff value. Remove the path after checking real data.
- **SEC-15:** Only registration, password reset and email verification are enabled in `config/fortify.php`. Recommend two-factor for owners, admins and platform admins.

## Tenant isolation

| Control | Result |
|---|---|
| Tenant-owned models return nothing without a tenant | Good, code review |
| Writing without a tenant fails | Good, seen in tests |
| Cross-madrasa student, class, subject, exam, user, staff, attendance and photo routes | Refused, reproduced |
| Scheduled jobs restore the previous tenant | Good, code review and existing tests |
| Offline sync API establishes a tenant | **Missing**. It fails closed: valid attendance is rejected (BUG-03) |
| Global user table | **Weak**, the cause of SEC-01 and SEC-07 |
| Separate database per madrasa | Not implemented. The application uses one database |

## Role checks observed

| Role | Refused as expected | Problem |
|---|---|---|
| Teacher | Admin dashboard, fees, admin exam results | User management is open (SEC-03) |
| Student | Admin students, staff dashboard | None seen |
| Parent | Admin students, student dashboard | None seen |
| Accountant | | Refused from fees, their main job (BUG-05) |
| Branch admin | User editing | SEC-05, SEC-06 |

## Good controls to keep

- Private storage for student files, safe path checks, `nosniff` and sandbox headers.
- Spreadsheet formula protection through `SafeCsv`.
- Hashed QR and device tokens, login throttling and rate-limited public result lookup.
- Payment reversal instead of deletion, with row locks.
- Parent-to-child checks, covered by tests.
- Destructive database commands blocked in production.

## Missing security tests

1. Adding an existing user requires consent.
2. An admin cannot change an email, role or membership of an owner, a platform admin or a user of another madrasa.
3. Teachers cannot manage accounts.
4. Published results cannot be changed from any route.
5. A two-branch test for every list, export, print view and document filter, including a user with no branch.
6. Offline sync over the real API, without setting the tenant inside the test.
7. QR scanning with a real issued card.
8. ID card and certificate verification as a guest.
