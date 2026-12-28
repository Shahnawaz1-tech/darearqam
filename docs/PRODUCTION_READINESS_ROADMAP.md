# Production Readiness Roadmap

Date: 22 December 2026. Status: **phases 1a and 1b approved and implemented, not deployed. See [progress](IMPLEMENTATION_PROGRESS.md). Later phases await approval.**

Finding ids refer to the [master audit](MASTER_PROJECT_AUDIT.md), [security audit](SECURITY_AND_TENANCY_AUDIT.md) and [UI audit](UI_UX_AUDIT.md).

## Rules for every phase

- Each phase is separate, reviewable and reversible.
- Database changes are tested on a disposable copy, on fresh and upgraded MySQL databases.
- Every fix includes a test that fails before the fix.
- Security phases include tests for the wrong role, wrong madrasa, wrong branch and no branch.
- Screen changes are checked on phone and desktop, in English and Urdu.
- No change to live data without a backup and separate approval.

## Overview

| Phase | Name | Priority | Current status | Depends on |
|---|---|---|---|---|
| 1 | Account and role safety | **Critical** | Vulnerable, reproduced | None |
| 2 | Reliable test baseline | **Critical** | Built 26 December 2026; first run on GitHub open | None; can follow phase 1 |
| 3 | Repair broken daily features | **High** | Broken, mostly reproduced | 2 |
| 4 | Branches and accountant access | **High** | Not manageable | 1, decisions 3 and 4 |
| 5 | Result protection | **High** | Lock can be bypassed | 2 |
| 6 | Database consistency | **High** | Fresh install lacks key rules | 2 |
| 7 | Exams and marks screens | **High** | Built, awaiting staff trial | 5, 6 |
| 8 | Teacher daily work | **High** | Partial | 3 |
| 9 | Academic and student record integrity | Medium | Partial | 6 |
| 10 | Admission lifecycle | Medium | Built 24 December 2026; migrations applied to `darearqam_db` | 4, 9 |
| 11 | Fee operations | Medium | Core works | 4, 6 |
| 12 | Hifz and Nazra | Medium | Partial | 6, decision 6 |
| 13 | Full Urdu and interface quality | Medium | Partial | 3; continues alongside later phases |
| 14 | Notifications and offline delivery | Medium | Unverified | 3 |
| 15 | Performance | Medium | Known hot spots | 6 |
| 16 | Production operations | **High**, before release | Parts 1 and 2 (backups) built 26 December 2026; alerts and rehearsal open | 1 to 6 |
| 17 | SaaS platform | Medium | Partly in use; own addresses and own databases built, switched off | 16, decisions 2 and 7 |
| 18 | Dars-e-Nizami and accounting | Low | Not built | Approved rules |

Phases 1 to 6 and 16 are the minimum before real madrasa data is used on a public server. Phase 7 is also needed if exams are in use.

## Decisions needed

| No. | Question | Suggested default |
|---|---|---|
| 1 | Should teachers create or edit student and parent accounts? | No |
| 2 | Who may create a madrasa? | Platform admin approval |
| 3 | What does "no branch" mean? | Unassigned, visible to owner and admin only |
| 4 | Is an accountant madrasa-wide or limited to a branch? | Choose per accountant |
| 5 | May siblings share a guardian phone number? | Yes |
| 6 | What are the Nazra and Dars rules? | Needs a teacher's input |
| 7 | Isolation per madrasa or per branch? | Per madrasa |

## Phase 1: Account and role safety (Critical)

**Current status:** SEC-01, SEC-02, SEC-03 and SEC-08 reproduced.

**Required improvements**
1. Replace direct adding of existing users with an invitation they accept.
2. Stop madrasa admins and teachers from changing another person's login email. Account holders confirm email changes themselves.
3. Use one shared guard for owners, platform admins, self and users of other madrasas, in all user and staff routes.
4. Limit teacher account management according to decision 1.
5. Require approval for new madrasas, or switch self-service creation off until it is ready.
6. Move suspension from the global account to the membership (SEC-07).

**Dependencies:** decisions 1 and 2. Steps 1 to 3 can start without them.

**Acceptance criteria**
- The full takeover sequence is refused at the add step and at the email step.
- No route lets an admin change or remove an owner.
- A teacher cannot change or remove an account.
- Suspending a user in madrasa A leaves madrasa B working.
- Existing members keep access.

**Testing:** takeover regression test; role by action matrix for all user, staff and member routes; invitation expiry and reuse; email change tests.

**Suggested split:** 1a covers steps 2 and 3, 1b covers step 1, 1c covers steps 4 to 6.

## Phase 2: Reliable test baseline (Critical)

**Current status, 26 December 2026:** all five points are done on this computer. GitHub had never run a single test: every run stopped after two seconds at the format check, because 85 older files were not formatted. Those files are now listed in `format-later.ts` and `pint.json`, so only new and changed files must be formatted; the older static analysis messages are in `phpstan-baseline.neon`, so a new one fails. The workflow runs every test on SQLite and on MySQL 8.0. **Open:** its first run on GitHub, which needs a push. The text below is the plan as it was written.

**Required improvements**
1. Fix the nine failing tests, deciding for each whether the test or the code is wrong.
2. Add a MySQL test job and use PHP 8.4 in CI.
3. Run one test group with a serialising cache.
4. Record the current static analysis errors as a baseline, so new ones fail.
5. Apply formatting in one separate change.

**Dependencies:** none.

**Acceptance criteria:** CI is green on SQLite and MySQL; a new type error fails CI; the skipped tests are explained.

**Testing:** run the complete suite twice on each database.

## Phase 3: Repair broken daily features (High)

**Current status:** BUG-01 to BUG-04 and BUG-06 to BUG-08.

**Required improvements**
1. Cache plain arrays on the teacher dashboard, and add an error screen (UX-01).
2. Make QR creation and scanning use the same code format. Existing printed cards must be considered.
3. Set the madrasa from the device record in offline sync, and always clear it afterwards.
4. Fix the offline setup page and limit it to roles that record attendance.
5. Fix ID card verification with minimal public information.
6. Fix the archived student filter and restore action.
7. Correct the exam title on the parent page.

**Dependencies:** phase 2.

**Acceptance criteria**
- The teacher dashboard opens repeatedly with the production cache type.
- An issued card scans once, and a repeat scan does not duplicate attendance.
- A record made offline is saved after reconnecting, and a device cannot write to another madrasa.
- An archived student can be found and restored.

**Testing:** end-to-end tests using a real issued card and the real API without setting the madrasa in the test; parent page on MySQL; one phone camera check.

**Attendance (28 December 2026):** the module was extended, see [ATTENDANCE.md](ATTENDANCE.md): sessions for some classes or sections, reminders for missing registers, leave with news to everyone concerned, class and family reports with PDF, a notification page, a WhatsApp number of the madrasa's own, cards that can be blocked or end. Tested automatically and in a browser on a throwaway MySQL copy as office, teacher, parent and student. **Still open:** a real phone camera and USB scanner, and WhatsApp with a real Meta account.

## Phase 4: Branches and accountant access (High)

**Current status:** no branch or branch assignment screen; accountants get 403; SEC-05, SEC-06, SEC-11 and SEC-13 open.

**Required improvements**
1. Settle how `madrasas`, `tenants` and `branches` relate, without destructive renaming.
2. Add branch management and assign branches to users, classes and students.
3. Add safe branch admin and accountant assignment.
4. Use one branch filter that shows nothing when a required branch is missing.
5. Apply it to lists, search, exports, printing, documents, QR, reports and notices.

**Dependencies:** phase 1, decisions 3 and 4.

**Acceptance criteria:** an accountant can collect a fee within their allowed area; a branch admin never sees another branch; a user with no branch sees an explanation, not data.

**Testing:** two branches and two madrasas across every list, export and direct link.

## Phase 5: Result protection (High)

**Current status:** SEC-04 and BUG-09 reproduced. 2026-12-22: the teacher marks route now
refuses changes to published exams and refuses publishing by teachers, with tests. Still open:
the shared service, BUG-10, and tests for every role and for two users saving at once.

**Required improvements:** one service for saving, publishing and unlocking results; audit every change after publishing; always calculate summaries; decide who may publish; fix the subject link rule (BUG-10).

**Dependencies:** phase 2.

**Acceptance criteria:** no route changes a published mark without an unlock and an audit record; publishing always produces a report card.

**Testing:** lock, unlock and audit tests for every role and route; two users saving at once.

## Phase 6: Database consistency (High)

**Current status:** unique rules and indexes missing on fresh installs.

**Required improvements**
1. Compare the structure of a fresh and an upgraded MySQL database.
2. Write a read-only duplicate check for admission, invoice and receipt numbers, sections, guardians and summaries.
3. Add missing rules and indexes with new migrations only.
4. Protect financial records from cascading deletion.
5. Choose one source for subject, class and teacher links.

**Dependencies:** phase 2. Running the check on live data needs separate approval.

**Acceptance criteria:** fresh and upgraded databases match; duplicates are reported before any rule is added; a rollback is rehearsed.

**Testing:** migration tests on empty and populated copies, with row counts before and after.

## Phase 7: Exams and marks screens (High)

**Current status (2026-12-26):** screens built for the exam list, date sheet, marks, results and history, with A4 prints; steps are in `MADRASA_WORKFLOWS.md`. Checked in a browser on a sample database in English and Urdu, on phone, tablet and desktop widths. Not yet checked by madrasa staff on real data.

**Update, 27 December 2026:** an examination timetable for all classes in Settings, with hours, hall and supervisor and without overlaps. A subject taught in some sections only is asked of, counted for and printed for those sections alone. Tests: `ExamTimetableTest`, `ExamSectionPapersTest`.

**Update, 28 December 2026 (attempts, rechecks and Wifaq):** a teacher submits the marks of a paper twice at most, then they are locked; both submissions are kept. A recheck with a reason goes to the office, and an approved one opens that student's one subject for a single correction. The office may change any mark with a reason, and every change is recorded. An exam can be for some sections only. An exam with missing marks is published only when the office says so with a reason, and an unfinished result then has no percentage, grade or position. Wifaq results can be entered by subject or imported from a spreadsheet; no official Wifaq API was found, so nothing is fetched from Wifaq. Students and parents see the madrasa's and Wifaq's results apart on one page. Tests: `Exams/MarksAttemptsTest`, `Exams/RecheckTest`, `Exams/SectionsAndIncompleteResultsTest`, `Exams/FamilyResultsTest`, `Wifaq/WifaqTest`. Checked in a browser on a throwaway MySQL database. The migration `2028_01_14_000001` was run on `darearqam_db` the same day, after a backup that was restored and compared elsewhere. Not yet tried by madrasa staff.

**Required improvements:** exam list, create and edit; marks entry by class and subject; review, publish and unlock; report cards with Urdu names.

**Dependencies:** phases 5 and 6.

**Acceptance criteria:** an admin runs one exam from creation to report card using only the interface; a teacher enters marks only for assigned classes.

**Testing:** full browser test, invalid marks, absent students, phone and Urdu checks.

## Phase 8: Teacher daily work (High)

**Current status:** attendance and Hifz work; many buttons do nothing.

**Update, 27 December 2026:** the teacher, parent and student home pages, the daily Hifz page and the teacher's subjects were rebuilt on the shared components. Parents now follow homework. Tests: `TeacherPortalTest`, `ParentChildPageTest`, `Student/StudentPortalTest`. Not yet tried by staff or families.

**Update, 27 December 2026 (academic settings):** teacher assignments, class and examination timetables are managed in Settings; the class diary has a section, a subject and the classwork; a teacher sees only the assigned sections and subjects and changes only the own entries; student and parent see the same work. Test: `SectionWorkTest`. The migration `2028_01_13_000001` was run on `darearqam_db` the same day.

**Required improvements:** first hide unconnected controls; then add homework creation and grading, leave decisions, remarks, class diary and message replies, one workflow at a time; add timetable management.

**Dependencies:** phase 3.

**Acceptance criteria:** every visible control works or is explained; homework set by a teacher reaches the student, is submitted and is graded.

**Testing:** assigned and unassigned teacher tests; one browser test per workflow.

## Phase 9: Academic and student record integrity (Medium)

**Current status:** partial.

**Update, 27 December 2026:** places are counted for each section, and admission takes the first section with room under a lock, so two admissions at once cannot overfill it. Published results keep the sections that wrote each paper. Tests: `AdmissionSeatTest`, `ExamSectionPapersTest`.

**Required improvements:** keep subjects when they are not sent; update enrolment when a section changes; check status and capacity in promotion and transfer; add branch transfer; reject future attendance; keep attendance history.

**Dependencies:** phase 6, decision 5.

**Acceptance criteria:** current record and enrolment always agree; every correction shows who, when and the old value.

**Testing:** promotion, transfer, correction and repeated submission tests.

## Phase 10: Admission lifecycle (Medium)

**Current status:** built on 24 December 2026, not deployed. See [the implementation report](../ADMISSION_MODULE_IMPLEMENTATION_REPORT.md) and [the test report](../ADMISSION_MODULE_TEST_REPORT.md). Real message delivery is untested.

**Required improvements:** public form for the correct madrasa; private uploads; tracking number; review, assessment and decision; one-time conversion to a student; secure account setup links instead of emailed passwords (SEC-10, BUG-12).

**Dependencies:** phases 4 and 9.

**Acceptance criteria:** an approved application creates exactly one student; documents stay private; manual admission is unchanged.

**Testing:** duplicate approval, upload abuse, rate limits and the full applicant journey.

## Phase 11: Fee operations (Medium)

**Current status:** create, collect, discount and reverse work. The seven finance pages were rebuilt on 26 December 2026 with editing, correcting and removing; see "Finance, step by step" in [MADRASA_WORKFLOWS.md](MADRASA_WORKFLOWS.md).

**Required improvements:** protection against double submission; history of amount edits; class fee plans and monthly invoices; one fee balance source; reconciliation report; limited exports.

**Dependencies:** phases 4 and 6.

**Acceptance criteria:** a double click records one payment; running a month twice creates no duplicates; totals agree across dashboard, invoice, receipt and parent portal.

**Testing:** simultaneous payments, reversals, partial payments and reconciliation totals.

## Phase 12: Hifz and Nazra (Medium)

**Current status:** Hifz partial; Nazra basic.

**Required improvements:** one Hifz service for admin and teacher; safe resubmission; index-friendly date queries; Nazra levels and assessment after the rules are approved.

**Dependencies:** phase 6, decision 6.

**Acceptance criteria:** the same entry gives the same result from both screens; resubmitting does not increase the para count.

**Testing:** resubmission, para completion, monthly summary and branch tests.

## Phase 13: Full Urdu and interface quality (Medium)

**Current status:** menus and dashboard translated; about 630 likely fixed strings remain.

**Required improvements:** translate page by page in the UI audit's priority order; fix clipped Urdu text; mirror shared components; Urdu-capable PDFs; shared confirmation dialog; labels, text size and touch targets.

**Dependencies:** phase 3. Can run alongside later phases.

**Acceptance criteria:** chosen screens have no fixed English in Urdu mode; names are not cut off on screen or paper; no missing translation keys.

**Testing:** key comparison in CI, screenshots in both directions, keyboard and contrast checks, review by an Urdu reader.

## Phase 14: Notifications and offline delivery (Medium)

**Current status:** code exists; delivery unverified.

**Required improvements:** retry temporary failures; show true delivery status; Urdu messages; store the madrasa on reminders (BUG-11); teacher and parent notification lists; check the service worker on real devices.

**Dependencies:** phase 3, and test accounts from the message provider.

**Acceptance criteria:** a temporary failure is retried once per rule without duplicates; "sent" is shown only when the provider accepts the message.

**Testing:** simulated failures, queue restart and one approved real message.

## Phase 15: Performance (Medium)

**Current status:** hot spots known, not measured under load.

**Required improvements:** reduce dashboard queries and payload; paginate and generate ID cards on demand; fix repeated queries in Hifz and fees; background exports; host fonts locally.

**Dependencies:** phase 6.

**Acceptance criteria:** targets agreed and met with a realistic data set, suggested as 5,000 students.

**Testing:** query count tests and a repeatable load test on MySQL.

## Phase 16: Production operations (High, before release)

**Current status, 26 December 2026:** part 1 is built. The site trusts only its own address and named proxies, sends security headers with every page (SEC-12), says in the reader's language why something was refused, and checks its own server (`/platform/server`, `php artisan server:check`). [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md) is a full guide now. Part 2: the whole site is backed up every night, copied to a second place, and brought back as a test every week; see [BACKUPS.md](BACKUPS.md). 27 December 2026: PHP packages with known security problems are updated, and GitHub looks for new ones every week once the change is on `main`. Part 3: the owners get an email when something on the server breaks and when the software has errors, from `server:watch`. **Open:** a second place and an empty database on the real server, a service outside that opens `/up`, and a rehearsal of the guide with an update and a way back.

**Required improvements:** production settings and secrets; HTTPS, trusted proxy and security headers (SEC-12); two-factor for privileged roles (SEC-15; built 26 December 2026, required only of the platform's billing and support staff); queue, scheduler and realtime processes; fresh frontend build; backups and restore; monitoring; rollback guide; dependency audit.

**Dependencies:** phases 1 to 6, and a chosen host.

**Acceptance criteria:** a clean server is installed from the guide; a backup is restored and checked; a release is rolled back; alerts reach a person.

**Testing:** staging rehearsal and critical browser journeys on staging.

## Phase 17: SaaS platform (Medium)

**Current status (26 December 2026):** the platform area, plans, subscriptions, invoices and payments written down by hand work. Since 27 December 2026 madrasas are told by email before a trial or plan ends, when it has ended, and when an invoice is late; and a plan, a trial or one madrasa can have a limit for files, empty until a number is entered. Online payments (Safepay, JazzCash, Easypaisa) are built and switched off; no real gateway has been called yet, see [ONLINE_PAYMENTS.md](ONLINE_PAYMENTS.md). All madrasas are in one shared database. Own addresses and own databases are built and switched off.

**Required improvements**
- 17a: written design for data ownership, domains, isolation, migration and recovery. Approval is required before any code.
- 17b: platform admin area and madrasa approval.
- 17c: plans, subscription states, limits and grace periods.
- 17d: domain routing. **Built 26 December 2026, switched off** until `PLATFORM_DOMAIN` is set; see [DOMAINS.md](DOMAINS.md). Not tried with a real domain and certificate.
- 17e: separate databases. **Built 26 December 2026, switched off**, rehearsed on throwaway databases; no madrasa has moved. See [SEPARATE_DATABASES.md](SEPARATE_DATABASES.md).
- 17f: erasing a deleted madrasa for good after 90 days, with a checked last backup that can be brought back. **Built 26 December 2026**, rehearsed on throwaway databases; no madrasa was erased. See [ERASING_A_MADRASA.md](ERASING_A_MADRASA.md).

**Dependencies:** phase 16, decisions 2 and 7.

**Acceptance criteria:** an expired madrasa is limited according to the rules without data loss; two madrasas cannot reach each other's data, files, cache or jobs.

**Testing:** two-madrasa tests across every storage type; migration rehearsal with counts and checksums.

## Phase 18: Dars-e-Nizami and accounting (Low)

**Current status:** not built.

**Required improvements:** Dars books, chapters, lessons and diary; separately, a chart of accounts, posting rules, funds and period close.

**Dependencies:** written rules approved by the madrasa and, for accounting, a qualified accountant.

**Acceptance criteria and testing:** to be defined with the approved rules.

## Recommended first phase

**Start with phase 1, step 1a:** block login email changes by other people and protect owners and platform admins on every user and staff route. It is small, probably needs no database change, and breaks the most serious attack. Then finish 1b and 1c, followed by phase 2.

If the application is already reachable from the internet, treat step 1a as urgent and consider switching off public registration and madrasa creation until it is released.

## Release gate

The product should be called production-ready only when:

- [ ] Phases 1 to 6 and 16 are accepted.
- [ ] All tests pass on MySQL.
- [ ] No Critical or High security finding is open.
- [ ] Key journeys pass in a browser for every role, on phone and desktop, in English and Urdu.
- [ ] Backup, restore and rollback have been rehearsed.
- [ ] The owner has signed off the open decisions.
