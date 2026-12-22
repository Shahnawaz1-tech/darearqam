# Advanced Features Audit

Date: 22 December 2026. Branch `shan_darearqam`, commit `9277967`.

Maps the advanced-features request to what the code already does. Related: [roadmap](ADVANCED_FEATURES_ROADMAP.md), [integrations](INTEGRATION_ARCHITECTURE.md), [security audit](SECURITY_AND_TENANCY_AUDIT.md), [feature matrix](FEATURE_COMPLETENESS_MATRIX.md) (both older: commit `1ca4bda`).

## How this was checked

Source reading of routes, controllers, services, jobs, migrations and pages for QR, attendance, alerts, ID cards, parent portal, reports and fees. Areas listed as "not re-checked" rely on the earlier audit.

Baseline before any change (SQLite in memory, messaging credentials blanked): 413 tests, 402 passed, 9 failed, 2 skipped. TypeScript check passed. Not checked: MySQL, a browser, devices, the live database, any external provider.

## Status words

**Works**: traced end to end. **Partial**: core exists, important parts missing. **Broken**: present but its main purpose fails. **Missing**: no usable workflow.

## 1. QR attendance

| Capability | Status | Evidence |
|---|---|---|
| Opaque random token, stored hashed and encrypted | Works | `AttendanceQrCredentialService` |
| One credential per person, rotate on reissue | Works | `attendance_qr_credentials` |
| Scanning an issued card | **Broken** at `9277967`, fixed in A1 | Scanner accepts only hexadecimal and lowercases it; tokens are mixed letters and digits. Staff cards also failed with a server error |
| Duplicate scan | Works since A2 | No second row; an absent or leave record is reported as unchanged |
| Late and approved leave on scan | Missing | Every scan records "present" |
| Attendance rules (times, grace, cut-off) | Missing | Session is "morning" before 12:00, otherwise "evening" |
| Student details after scan | Works since A2 | Name, number, class, photo, time and operator |
| Operator and history | Partial | `marked_by` and student history; staff changes have no history |
| Staff check-in | Partial | Check-in and check-out columns exist; QR scan fills neither |
| Check-out, working hours, early departure | Missing | |
| Correction and approval workflow | Missing | Direct edit and delete only |
| Camera scanning | Partial | A2 added camera choice and a jsQR fallback; not tried on a real phone |
| Manual search fallback | Works since A2 | Same permission rules as card scans |
| Offline queue | **Broken** | API route sets no madrasa, so valid records are rejected (BUG-03) |
| Offline setup page | **Broken** | `$tenant->pivot` in `OfflineAccessController` (BUG-04) |

### New finding: remote self check-in (QR-01, High)

`student/attendance/check-in` and `attendance/qr/scan` accept a person's **own** code from any location. Students see their QR on their profile; teachers see theirs on `staff/id-card`. The scanning defect currently hides this. Fixing the scanner alone would let people mark themselves present from home.

## 2. ID cards

| Capability | Status | Evidence |
|---|---|---|
| Student and staff cards with QR, photo, front and back | Partial | `admin/attendance/id-cards.tsx`, PNG download per person |
| Student PDF card | Partial | Hand-built PDF; converts text to ASCII, so **Urdu is lost** |
| Staff self card with browser print | Partial | `staff/id-card.tsx` |
| Public verification | **Broken** at `9277967`, fixed in A1 | Guests get 404, signed-in users 500 (BUG-06) |
| Reissue and old QR revocation | Works | |
| Bulk generation, print sheets, templates | Missing | |
| Card number, validity, history, lost card record | Missing | `student_id_cards` table and model exist, unused |
| Barcode | Missing | Needed only if the madrasa has barcode scanners |
| Branch filter | **Fails open** (SEC-05) | A branch admin with no branch sees everyone |

Card data includes date of birth, blood group, phone and home address. Confirm which fields should be printed. Opening the page (a GET) creates credentials. The QR library `bacon/bacon-qr-code` is used directly but installed only as a dependency of another package; add it to `composer.json`.

## 3. WhatsApp and parent messaging

| Capability | Status | Evidence |
|---|---|---|
| Cloud API template send | Partial | `AttendanceAlertMessenger`, one template, attendance thresholds only |
| Queue job and daily duplicate guard | Partial | `DeliverAttendanceAlert`; a provider error is not retried |
| Settings screen and delivery log | Partial | Per madrasa thresholds and channels; credentials are one set for the whole server |
| Consent | Partial | Checkbox on admission (`can_receive_attendance_alerts`); no date, source or withdrawal record |
| Absent and late alerts | Partial | Only after a repeat threshold (minimum 2), not on each event |
| Delivery status webhooks, template management, preferences, test connection | Missing | |
| Other 12 message types | Missing | |
| Real delivery | **Unverified** | No provider contacted |

Status "sent" means only that the API accepted the request.

## 4. Fees

| Capability | Status |
|---|---|
| Create fee with invoice, partial payment, discount, reversal | Works |
| Receipts, vouchers, export | Partial |
| Overdue marking job | Works, marks invoices only |
| Class fee plans, recurring and monthly generation, scholarships, late fees | Missing |
| Reminders, statements, defaulter report | Missing |
| Online payment | Missing |
| Double-submission protection | Missing |
| Accountant access | Broken without a branch (BUG-05, not re-checked) |

`fees` and `student_fee_invoices` both hold balances. Settle one source before automation.

## 5. Parent portal

| Capability | Status |
|---|---|
| Linked children, attendance, fees, invoices, results, Hifz, remarks, notices | Partial, read only |
| Guardian-child check | Works |
| Receipt and report card download, documents | Missing |
| Leave application, inquiries, notification list, preferences | Missing |

The child page queries `exams.name`, which does not exist (BUG-08, expected to fail on MySQL).

## 6. Other modules

| Module | Status | What exists |
|---|---|---|
| Analytics | Partial | Today figures and a 7-day attendance trend. No filters, growth, conversion or comparisons |
| Timetable | Missing | `timetable_slots` with display only; no editing, conflicts or history |
| Certificates | Partial | Issue, print, public check; no revocation |
| Calendar and events | Missing | Exam dates and notices only |
| Library | Missing | |
| Inventory and assets | Missing | |
| HR and payroll | Missing | Staff attendance only |
| Audit and backup | Partial | Separate logs for some areas; no central admin audit; no backup tooling |
| Automation engine | Missing | Fixed jobs only |
| Platform administration | Missing | Demo requests and site settings only |
| Subscriptions and plans | Missing | |
| Exams and marks screens | Missing | Endpoints only; this blocks "result published" messages |

## 7. Reuse, do not rebuild

`TenantContext`, `StudentAccess`, `AttendanceService`, `AttendanceQrCredentialService`, `AttendanceAlertMessenger` (to become a provider), the invoice and payment models, `TenantInvitations`, private file controllers, `components/ui`, `QrScanner`.

## 8. Blockers that come before new features

| Blocker | Affects |
|---|---|
| Offline sync sets no madrasa | Offline attendance |
| Branch assignment has no screen; SEC-05, SEC-06 | ID cards, reports, scanner |
| Teachers can edit student and parent accounts (SEC-03) | Parent messaging trust |
| Published result lock bypass (SEC-04) | Result messages |
| Fresh installs lack unique rules on invoice and receipt numbers | Fee automation |
| No Urdu-capable PDF renderer | ID cards, certificates, receipts |
