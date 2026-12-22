# Implementation Progress

## Phase 1a: login email and owner protection (2026-12-22)

Status: implemented and tested on SQLite. Not deployed.

**Problem.** A madrasa admin could add any existing account, change its login email and reset its password (SEC-01). An admin could also demote or remove the owner (SEC-02).

**Changes**
- New `app/Support/AccountProtection.php`; rules in [technical decisions](TECHNICAL_DECISIONS.md).
- Guard applied in `UserManagementController`, `StaffController` and `UserApprovalController`.
- Users and Teachers screens show protected accounts and read-only fields, with English, Urdu and Arabic text.
- Database changes: none.

**Tests**
- New `tests/Feature/Admin/AccountProtectionTest.php`, 9 tests. All 9 failed before the fix and pass after it.
- One assertion changed in `UserManagementTest`: an account used by two madrasas keeps its name and phone.
- Full suite: 388 tests, 377 passed, 9 failed, 2 skipped. The same 9 failed in the earlier audit baseline.
- TypeScript check passed.
- Not run: browser check, Urdu layout check, MySQL, PHPStan, production build.
- Style: `UserManagementController.php` and `staff.tsx` already failed formatting checks before this change.

**Still open**
- An existing account can still be added without consent (phase 1b). If it has no other madrasa, the new admin can edit its name or remove and so deactivate it.
- Teachers can still edit and remove student and parent accounts; suspension is still global for accounts used by one madrasa (phase 1c).
- Existing data has not been checked for emails that were already changed this way.
- The fix protects a live site only after it is deployed.
