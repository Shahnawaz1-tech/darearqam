# Feature Completeness Matrix

Audit date: 22 December 2026. Finding ids refer to the [master audit](MASTER_PROJECT_AUDIT.md) and [security audit](SECURITY_AND_TENANCY_AUDIT.md).

## Status meaning

| Status | Meaning |
|---|---|
| **Functional** | The path from screen to database was traced, related tests pass or the page loaded in the disposable copy, and no blocking defect was found. This does not mean production-certified. |
| **Partial** | The core works, but a significant part is missing or wrong. |
| **Broken** | The feature is present, but its main purpose fails. |
| **Missing** | There is no usable workflow. Tables or endpoints alone count as missing. |
| **Unverified** | Code exists, but the result depends on something that could not be tested. |

## 1. Fully functional

| Feature | Roles | Note |
|---|---|---|
| Sign in, sign out, password reset, email verification | All | Real mail delivery unverified |
| Madrasa switching | Members | |
| Student list, search, profile, create and edit | Admin | Archive restore is separate, see Broken |
| Manual admission | Admin | Needs a current session with open admissions |
| Academic sessions | Admin | |
| Sections | Admin | Branch visibility issue SEC-06 |
| Term targets (was: syllabus targets and coverage) | Admin, teacher, operator | |
| Miqdar-e-Khawandagi: syllabus builder, daily teaching, planner, reports, alerts | Admin, branch admin, teacher; operator reads if allowed | Built 24 December 2026. Migration run on `darearqam_db`; saving not yet tried on MySQL. See [the test report](../MIQDAR_KHAWANDAGI_TEST_REPORT.md) |
| Manual student attendance, history and export | Admin, teacher | Future dates accepted |
| Staff attendance | Admin | No change history |
| Fee creation, payment, discount and reversal | Owner, admin | Accountant is blocked, BUG-05 |
| Notices | Admin | |
| Contact inquiries | Admin | |
| Private student documents | Admin, student | |
| Parent-to-child access check | Parent | Covered by tests |
| Branding and admission settings | Admin | |

## 2. Partially functional

| Feature | Works | Gap |
|---|---|---|
| Classes and subjects | Create and edit | Two sources for links; edits can drop links |
| Promotion and transfer | Same-branch enrolment changes | Ignores current status; no branch transfer |
| User management | Create, edit, approve, suspend | SEC-01, SEC-03, SEC-07 |
| Staff management | Add and assign teachers | SEC-02 |
| Admin dashboard | Real figures | Heavy queries; mixed languages |
| Teacher portal | Attendance, Hifz, subjects, syllabus | Dashboard crash BUG-01; inactive buttons |
| Student portal | View attendance, fees, results; submit work and leave | Several sections have data only from seeders |
| Parent portal | Read-only child summary | BUG-08 on MySQL; no actions |
| Hifz | Logs, summaries, export | Duplicate logic; repeat counting |
| Nazra | Flag and basic lesson log | No assessment or level workflow |
| Certificates | Issue, print, public check | Cannot be revoked |
| Report cards | CSV and printable versions | Depends on summaries, BUG-09 |
| Student ID and result PDFs | English text | Urdu text lost |
| Reports | Attendance and main totals | Branch rules incomplete |
| Notification centre | Admin roles | No teacher access; BUG-11 |
| Urdu | Navigation and dashboard | Most admin page content is English |
| Arabic | Some screens | 81 English keys missing |

## 3. Broken

| Feature | Result | Finding |
|---|---|---|
| Teacher dashboard on quick reload | Blank page | BUG-01 |
| QR attendance scanning | Valid cards rejected | BUG-02 |
| Offline attendance sync | Valid records rejected | BUG-03 |
| Offline device setup | Server error | BUG-04 |
| Accountant role | Refused from fees | BUG-05 |
| ID card verification | 404 or server error | BUG-06 |
| Archived student filter and restore | Archived students not shown | BUG-07 |
| Published result lock | Bypassed by teacher route | SEC-04 |

## 4. Missing

| Feature | What exists today |
|---|---|
| Exam and marks screens | Server endpoints only |
| Branch creation and assignment | Table, policy and filters only |
| Branch admin assignment | Role checks only |
| Public admission application, review and approval | Tables, and pages that no route opens |
| Homework creation | Submission and grading endpoints; data from seeders |
| Homework grading screen | "Grade now" button does nothing |
| Timetable and course management | Display only |
| Teacher leave approval screen | Endpoint exists; buttons do nothing |
| Teacher remarks, class diary and message reply screens | Endpoints only |
| Madrasa rules | Service and page with no route |
| Public gallery and position holder management | Seeders only |
| Dars-e-Nizami workflow | None |
| Class fee plans and bulk monthly invoices | None |
| Full accounting | None |
| Plans, subscriptions, billing and limits | None |
| Platform administration and madrasa approval | A platform admin flag only |
| Domains and separate databases | None |
| Two-factor authentication | Not enabled |

## 5. Unverified

| Feature | Why |
|---|---|
| WhatsApp, SMS and email delivery | External services were not contacted |
| Realtime updates | No realtime server was run |
| Camera scanning and card printing | Needs devices |
| Installed app and offline cache | The service worker script failed to load in the test browser; cause not established |
| Behaviour on MySQL or MariaDB | No such database was used |
| State of the live database | Not accessed |
| Backup, restore and rollback | Not rehearsed |
| Large data volume | Demo data had 58 students |

## 6. Test coverage gaps

| Area | Current state |
|---|---|
| QR scan, offline setup, ID card verification | No tests found |
| Offline sync | Tested with the madrasa set by hand, which hides BUG-03 |
| Teacher dashboard cache | Tested with a cache that hides BUG-01 |
| Exam lock | Three tests fail during setup |
| Teacher marks | No test for changing published results |
| Accountant journey | No end-to-end test found |
| Two-branch checks | Present for some modules only |
| Frontend | No component or browser tests |
