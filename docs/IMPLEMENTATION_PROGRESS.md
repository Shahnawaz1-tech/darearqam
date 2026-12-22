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

## Phase 1b: invitations for existing accounts (2026-12-22)

Status: implemented and tested on SQLite. Not committed, not deployed.

**Deployment step:** run `php artisan migrate` before serving this code. It adds `tenant_invitations`; every signed-in page queries that table.

**Changes**
- Adding an existing account, by an owner or during admission, now sends an invitation. The account joins only when its owner accepts.
- Invitations last 7 days, work once, and can be declined or cancelled from the Users screen.
- New invitations page, a notice for signed-in users, and a redirect to the page after sign-in.
- A parent invited during admission sees the child only after accepting.
- Existing members are unchanged.

**Tests**
- New `TenantInvitationTest`, 7 tests, all failing before the change.
- `TenantManagementTest` and `AccountProtectionTest` updated for the invitation step.
- Full suite: 395 tests, 384 passed, 9 failed (the same baseline 9), 2 skipped.
- TypeScript check passed.
- Not run: browser and Urdu layout checks, MySQL, the migration on a real database, email delivery, PHPStan, production build.

**Still open**
- The invitation email is queued, so it needs a queue worker.
- A deactivated account cannot sign in, so it cannot accept. Reactivation belongs with per-madrasa suspension (phase 1c).
- There is still no screen for an owner to add a member; only admission and the existing endpoint send invitations.

## Advanced features phase A1: QR scanning and card verification (2026-12-22)

Status: implemented and tested on SQLite. Not deployed. Plan: [roadmap](ADVANCED_FEATURES_ROADMAP.md).

**Problems**
- Every issued QR card was rejected (BUG-02).
- Scanning a staff card failed with a server error, `ambiguous column name: role` (found now; hidden by BUG-02).
- ID card verification gave guests 404 and signed-in users 500 (BUG-06).

**Changes**
- The scanner accepts issued codes as they are. Printed cards keep working; no reissue needed.
- Verification reads the card's own madrasa, class and session without a signed-in madrasa.
- **Self check-in is off** (QR-01): students cannot check in, and teachers cannot scan their own card. Fixing the scanner alone would have allowed check-in from anywhere. The student profile explains this. Turning it on again needs decision 1.
- The scanner shows the server's reason when it refuses a code.
- Database changes: none.

**Tests**
- New `tests/Feature/AttendanceQrScanTest.php`, 10 tests. Before the fix, 9 failed.
- Full suite: 423 tests, 412 passed, 9 failed (the same baseline 9), 2 skipped.
- TypeScript check passed.
- PHP and most front-end files touched already failed the format checks before this change; they were not reformatted.
- Not run: browser, camera, printed card, Urdu layout, MySQL, PHPStan, production build. `public/build` needs rebuilding before the screen changes appear outside the dev server.

**Still open**
- A scan of someone marked absent still says "already checked in" (phase A2).
- A branch admin with no branch still sees every card (SEC-05, phase B1).
- Every scan records "present"; there are no late rules (phase A3).

## Advanced features phase A2: scanner (2026-12-22)

Status: implemented. Not deployed.

**Changes**
- Result panel with name, number, class, photo, time and operator, and separate states for recorded, already recorded, not changed (absent or leave) and refused.
- Refused cards show a reason on the page instead of an error window. Permission is checked before anything about the person is said.
- Camera start and stop, camera choice, a message for each camera problem, and a 4 second pause so a held card is read once.
- Fixed: the camera stopped reading after the first scan.
- Manual search by name or number, with the same rules as card scans.
- Scan limit raised from 30 to 60 a minute.
- English, Urdu and Arabic text.
- New package `jsqr` 1.4.0 (approved), loaded only when the browser has no QR reader.
- Check-in rules moved to `app/Services/QrCheckInService.php`.
- Database changes: none.

**Tests**
- `AttendanceQrScanTest` has 17 tests. Full suite: 430 tests, 419 passed, 9 failed (the same baseline 9), 2 skipped.
- TypeScript check, lint of the two new front-end files and the production build passed.
- Local copy on a throwaway SQLite database: a card read by jsQR from a simulated camera, a held card read once, manual record, repeat, invalid code, and Urdu at phone width.

**Not checked**
- A real camera, Android, iPhone, printed card, USB scanner, the Arabic layout, MySQL.

**Still open**
- A staff record marked for the whole day does not block a morning or evening scan (phase A3).
- `npm audit` reports a critical advisory in the existing `vite-plus` package. It affects the build tool and development server, and needs its own upgrade.

## Phase 1c (part): teachers and accounts (2026-12-22)

Status: implemented and tested on SQLite. Not committed, not deployed.

**Changes**
- Teachers can no longer edit, remove, suspend or reactivate accounts, or cancel invitations (SEC-03). The Users and approval screens hide those actions.
- Fixed: the teacher's user list and the role filter on the Users screen queried columns that do not exist (`pivot_in`, `pivot`). SQLite returned nothing; MySQL would return an error.
- Decided by the project owner: teachers keep adding student and parent accounts and approving or rejecting new sign-ups.
- Database changes: none.

**Tests**
- New `tests/Feature/Admin/TeacherAccountRestrictionTest.php` and two tests in `UserManagementTest`.
- One assertion changed in `AccountProtectionTest`: a teacher changing a student's email is now refused outright.

**Still open**
- Teachers see every student and parent account in the madrasa, not only their classes.
- Suspension by an admin is still global for accounts used by one madrasa.
