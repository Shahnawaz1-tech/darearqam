# Advanced Features Roadmap

Date: 22 December 2026. Based on the [audit](ADVANCED_FEATURES_AUDIT.md). The [production readiness roadmap](PRODUCTION_READINESS_ROADMAP.md) still applies; "PR n" below means its phase n.

Each phase is separately testable and needs its own approval unless marked small and internal. Database changes use new migrations, tested on disposable SQLite and MySQL.

## Order

The requested priority order is kept, with repairs and prerequisites moved to the front.

| Phase | Scope | Depends on | Approval |
|---|---|---|---|
| **A1** | Issued QR cards scan; ID card verification works; self check-in off | None | Small, internal. See [progress](IMPLEMENTATION_PROGRESS.md) |
| A2 | Scanner: student details, clear duplicate and error states, camera choice, support without `BarcodeDetector`, manual search. **Built**; phone check pending | A1 | Approved. See [progress](IMPLEMENTATION_PROGRESS.md) |
| A3 | Attendance rules (times, grace, late, leave), staff check-in and check-out, hours, correction with history | A1, decisions 1 to 3 | Needed |
| A4 | Offline setup and sync repair (PR 3) | A1 | Small, internal |
| B1 | Branch assignment and fail-closed filtering (PR 4, SEC-05, SEC-06) | Decision 4 | Needed |
| B2 | ID card records, numbers, validity, bulk print sheets, lost card, history, Urdu | A1, decision 5 | Needed (PDF approach) |
| C1 | Attendance reports with date, class, section and branch filters | A3, B1 | Needed |
| D1 | Consent records, preferences, message outbox, mock provider, retry, log | SEC-03 decision | Needed |
| D2 | WhatsApp Cloud API provider and webhooks | D1, business account, approved templates | **Explicit: external, paid** |
| E1 | Exams and marks screens, result protection (PR 5, 7) | Test baseline | Needed |
| E2 | Fee plans, monthly invoices, duplicate and double-payment protection, reminders, statements, defaulters | PR 6, decision 6, D1 for messages | Needed |
| E3 | Online payment provider | E2, merchant account | **Explicit: external, paid** |
| E4 | Parent portal: downloads, leave, inquiries, notifications | D1, E2 | Needed |
| E5 | Analytics; certificate revocation; calendar and events | C1, E2 | Needed |
| F1 | Timetable with conflict detection and history | B1 | Needed |
| F2, F3 | Library; inventory and assets | B1 | Needed |
| F4 | HR and payroll | A3, approved salary rules | Needed |
| G1 | Automation rules over the D1 outbox | D1, E2 | Needed |
| G2 | Platform administration, plans, subscriptions, monitoring (PR 17) | PR 16, tenancy design | **Explicit: architecture** |

Backups and restore rehearsal (PR 16) are required before real data goes on a public server, whatever else is finished.

## Acceptance criteria for the priority 1 phases

| Phase | Accepted when |
|---|---|
| A1 | An issued card scans once; a repeat adds no row; revoked, other madrasa, inactive and unassigned cases are refused; a guest can verify an active student card |
| A2 | Scanning works on one Android phone and one iPhone or has a clear fallback; every result state is visible in English and Urdu |
| A3 | Late is decided by configured time; approved leave is not overwritten; check-out gives hours; every correction shows who, when, old value and reason |
| B2 | 50 cards print at 86 × 54 mm with correct identity and branch; Urdu names are readable; reissue disables the old card and keeps history |
| C1 | Totals match the attendance records; a branch user never sees another branch |
| D1 | No consent means no message; a repeated event creates one message; failures retry and are logged |
| D2 | One approved real message is delivered and confirmed by webhook |

## Testing for every phase

Wrong role, wrong madrasa, wrong branch, no branch, invalid input and repeated submission. Screen changes are also checked on phone and desktop, in English and Urdu.

## Decisions needed

| No. | Question | Suggested default |
|---|---|---|
| 1 | May students or teachers check themselves in? | No. Only an operator or a fixed school scanner |
| 2 | What times make a scan present, late or too late? | Set per session by each madrasa |
| 3 | May a scan overwrite "absent" or "leave"? | No; an authorised correction with a reason |
| 4 | Is a record with no branch shared or unassigned? | Unassigned, owner and admin only |
| 5 | Which fields go on a printed card? | Name, photo, numbers, class, session, validity, madrasa contact. No home address, birth date or personal phone |
| 6 | Are late fees charged, and what is the rule? | None until written approval |
| 7 | One WhatsApp number for the platform, or one per madrasa? | One per madrasa |

## Optional modules

| Module | Recommendation |
|---|---|
| Certificates | Extend what exists; good value |
| Calendar and events | Small and useful; do with E5 |
| Library, inventory | Only if the madrasa runs them today on paper |
| Payroll | Last; needs approved rules and an accountant |
| Backup and audit | Do not treat as optional; needed for release |
