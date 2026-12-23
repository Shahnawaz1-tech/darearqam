# Progress: madrasa SaaS plan

Start here in a new session. Last updated: 23 December 2026, branch `shan_darearqam`, after Phase 1 (committed locally, not pushed).

**Status: Phases 0 and 1 are done. Next is Phase 2, which needs decisions B, E and F.**

**Before using the exam screens on any existing database, run `php artisan migrate`.** Phase 1 adds columns that the dashboards and exam pages read, so those pages fail until it has run. The local MySQL database `darearqam_db` already has it (checked 23 December 2026).

Older files in `docs/` are history. Where they differ from this file, this file is newer.

## 1. Baseline (22 December 2026, before Phase 0, commit `103f133`)

Working tree was clean before this file was added.

| Check | Result |
|---|---|
| `php vendor/bin/pest` (in-memory SQLite) | **465 tests: 463 passed, 2 skipped**, 1 warning |
| `npm run types:check` | Passed |
| `vp build`, into a temporary folder | Passed. `public/build` was not rebuilt |
| `php vendor/bin/phpstan analyse` | Failed, 768 errors |
| `php vendor/bin/pint --test` | Failed, style only |
| `npm run check` | Failed, formatting in 84 files |
| Routes (`route:list --except-vendor`) | 220 |
| Fresh migration, in-memory SQLite | Passed, 93 tables |

Not checked: MySQL, the live database, a browser, phones, Urdu layout, printing, camera, email, SMS, WhatsApp.

The PHP on PATH is 8.3 and cannot boot the app. Put Laragon's 8.4 first:

```powershell
$env:PATH = "C:\laragon\bin\php\php-8.4.27-1-Win32-vs17-x64;$env:PATH"
```

## 2. Checked findings

"Reproduced" means a throwaway test showed it today on an in-memory database. "Code" means read in the source only.

### The gaps you listed

| Gap | Verdict | Detail | Evidence |
|---|---|---|---|
| Exams have POST routes only | Confirmed | No list page, edit or delete. No screen calls any exam route | Code |
| Teacher actions without UI | Confirmed | Marks, grading, remarks, leave, reply, diary and exports have no working screen. "Grade now", "Approve", "Reject", "Message parent" and the Hifz entry button on the teacher dashboard do nothing | Code |
| Timetable, homework, threads | Confirmed | Only seeders create them | Code |
| Courses, resources, points | Confirmed | Only seeders create them | Code |
| Branches | Confirmed, and worse | No screen. No code creates a branch or a `madrasas` row, and none sets a user's `branch_id` or the `branch_admin` role. A branch needs a `madrasa_id`, so branches cannot be used at all | Code |
| `admission-applications`, `madrasa-rules` | Confirmed | Pages and services exist, no routes | Code |
| Website, results, contact are single-tenant | Confirmed | All read `MADRASA_PUBLIC_TENANT_ID` | Code |
| `Tenant` and `Madrasa` | Confirmed | See section 5 | Code |

### Other problems found

| Problem | Evidence |
|---|---|
| Exam totals count only subjects with marks. A student with 1 of 5 subjects entered shows 100% and passed | Reproduced |
| Teacher dashboard data breaks on a second load within 15 seconds with the database cache (**fixed in Phase 0**) | Reproduced |
| Offline setup page returns a server error (**fixed in Phase 0**) | Reproduced (owner, teacher) |
| Offline attendance sync rejects a valid record (**fixed in Phase 0**) | Reproduced |
| Accountants get 403 on fees (**fixed in Phase 0**) | Reproduced |
| Parent's child page asks for `exams.name`, which does not exist. SQLite hides it; MySQL should fail (**fixed in Phase 0**) | Code |
| Archived students never appear in the list (**fixed in Phase 0**) | Code |
| Parents cannot send messages, so a teacher reply screen alone would have nothing to reply to | Code |
| Fresh installs have no uniqueness rule on invoice numbers, receipt numbers, exam summaries, sections or guardians | Reproduced (schema) |
| Some `exists` rules are not limited to the madrasa, against your security rule. Teacher and staff actions check ownership later in the code paths read | Code |
| Anyone who registers can create a madrasa, with no approval | Code |

## 3. Module status matrix

Order follows your sidebar.

**Status:** Works = screen to database traced and tests pass (not browser-checked). Partial = core works, something important is wrong or missing. Broken = main purpose fails. Backend = server code only. Display = readable, no data entry. Missing = nothing usable.

"Role" under Policy means a route role group or manual check, with no model policy.

| Module | Route | Controller | Policy | Model | UI | Tests | Status |
|---|---|---|---|---|---|---|---|
| **1. Dashboard** | | | | | | | |
| Admin dashboard | Yes | DashboardStats | Role | n/a | Yes | Yes | Works |
| Teacher dashboard | Yes | Teacher\Dashboard | Role | n/a | Yes | Yes | Partial (sections without data entry) |
| Student portal | Yes | Student\Dashboard | Role | n/a | Yes | Yes | Partial |
| Parent portal | Yes | ParentPortal | Role + child link | n/a | Yes | Yes | Partial |
| **2. Dakhla & Talaba** | | | | | | | |
| Applications | No | None | None | Yes | Unrouted | Service only | Missing |
| New admission | Yes | Student | Student | Yes | Yes | Yes | Works |
| Students | Yes | Student, StudentProfile | Student | Yes | Yes | Yes | Works |
| Promotion, transfer | Yes | StudentEnrollment | Student | Yes | Yes | Yes | Partial (no branch transfer) |
| Guardians | Via student | Student | Student | Yes | Inside student | Partly | Partial (no list) |
| Admission settings | Yes | AdmissionSettings | Role | Yes | Yes | Yes | Works |
| **3. Taleemi Nizam** | | | | | | | |
| Taleemi saal | Yes | AcademicSession | AcademicSession | Yes | Yes | Yes | Works (no Shawwal–Shaban preset) |
| Darjaat | Yes | Class | Class | Yes | Yes | Yes | Works (branch leak) |
| Sections | Yes | StudentSection | Role/Class | Yes | Yes | Yes | Works |
| Books, subjects | Yes | Subject | Subject | Yes | Yes | Yes | Partial (links stored twice) |
| Timetable | Student view only | None for staff | None | Yes | Display | No staff tests | Display |
| Maqdar-e-khwandagi | Yes | Syllabus, SyllabusCoverage | Syllabus | Yes | Yes | Yes | Works |
| **4. Hazri** | | | | | | | |
| Students | Yes | Attendance, Teacher\Action | Attendance | Yes | Yes | Yes | Works |
| Staff | Yes | StaffAttendance | StaffAttendance | Yes | Yes | Policy | Works |
| QR, ID cards | Yes | AttendanceQr | Role | Yes | Yes | Yes | Works (no real camera) |
| Offline attendance | Yes | OfflineAccess, OfflineSync | Role | Yes | Yes | Yes | Works (device download not tried in a browser) |
| Leave | Student request, teacher decide | Student, Teacher\Action | Role | Yes | Request only | No | Backend |
| **5. Hifz & Nazra** | | | | | | | |
| Sabaq, sabqi, manzil | Yes | Hifz, Teacher\Action | Hifz | Yes | Yes | Yes | Partial (two copies of logic) |
| Progress, reports | Yes | Hifz | Hifz | Yes | Yes | Yes | Partial |
| Nazra | Shared with Hifz | Hifz | Hifz | Flag only | Basic | Partly | Partial |
| **6. Imtihanat** | | | | | | | |
| Exams | Yes | Exam | Exam | Yes | Yes | Yes | Works (cancel, not delete) |
| Date sheet | Yes | Exam | Exam | Yes | Yes | Yes | Works |
| Marks | Yes | Exam, Teacher\Action | Exam | Yes | Yes | Yes | Works |
| Results publish | Yes | Exam | Exam | Yes | Yes | Yes | Works |
| Result cards | Yes | Exam, Document, ParentPortal, StudentDocument | Exam, Student, child link | Yes | Print (English, Urdu) | Yes | Works (printing not tried on a printer) |
| Public result lookup | Yes | Result | Throttle | Yes | Yes | Yes | Partial (one madrasa) |
| **7. Maliyat** | | | | | | | |
| Fee structure | No | None | None | None | None | No | Missing |
| Monthly challans (bulk) | No | None | None | None | None | No | Missing |
| Single fees, payments, discounts, reversals | Yes | Fee | Fee | Yes | Yes | Yes | Partial (no uniqueness rules) |
| Expenses, salaries | No | None | None | None | None | No | Missing |
| Zakat, sadaqat, atiyat | No | None | None | None | None | No | Missing |
| **8. Asatiza & Staff** | Yes | Staff | Staff | Yes | Yes | Yes | Works |
| **9. Darul Iqama** | No | None | None | None | None | No | Missing |
| **10. Kutub Khana** | No | None | None | None | None (website downloads are not a library) | No | Missing |
| **11. Rabta** | | | | | | | |
| Notices | Yes | Notice | Notice | Yes | Yes | Yes | Works |
| Messages | Student and teacher reply only | Student, Teacher\Action | Role | Yes | Student reply only | Partly | Backend |
| Inquiries | Yes | ContactInquiry | Role | Yes | Yes | Partly | Works (one madrasa) |
| **12. Reports & Documents** | | | | | | | |
| Reports | Yes | Reports | Role | n/a | Yes | No | Partial (branch rules) |
| Certificates, vouchers, receipts | Yes | Document | Student | Yes | Yes | Yes | Partial (no revoke) |
| Madrasa rules | No | None | None | Yes | Unrouted | Service only | Missing |
| **13. Website** | Yes | Homepage, MadrasaSite | Role | Yes | Yes | Yes | Partial (one madrasa) |
| **14. Settings** | | | | | | | |
| Madrasa branding | Yes | Branding | Tenant | Yes | Yes | Yes | Works |
| Branches | No | None | Branch | Yes | None | Policy | Missing |
| Users | Yes | UserManagement, UserApproval | Staff, gate | Yes | Yes | Yes | Works |
| Roles | No | None | n/a | Fixed list | None | No | Missing (branch admin unassignable) |
| **Not on your sidebar** | | | | | | | |
| Homework | Submit only | StudentAction, Teacher\Action | Homework | Yes | Student only | Partly | Display |
| Class diary, remarks | POST only | Teacher\Action | Role | Tables | None | No | Backend |
| Courses, resources, points | Student view | Student\Dashboard | Role | Yes | Display | Partly | Display |
| **Platform super admin** | | | | | | | |
| Demo requests, sales page | Yes | Platform\* | Platform flag | Yes | Yes | Yes | Works |
| Activate or suspend madrasas | No | None | None | None | None | No | Missing |
| Plans, trial, limits, onboarding | No | None | None | None | None | No | Missing |

Urdu: the files hold 963 Urdu and 965 English keys, but many admin screens do not use them (fees, classes, sections, subjects, sessions, notices, documents, student profile and others).

## 4. Phase plan

Each step is one module, with its own tests and small commits. Every screen is built in English and Urdu, at 360px, 768px and desktop. After each phase: stop and report.

### Phase 0: repair what was broken (done, 22 December 2026)

| Item | What changed |
|---|---|
| Teacher dashboard cache | Cache removed. Reload works and saved attendance shows at once |
| Parent child page | Reads the exam `title` |
| Offline attendance | Setup page opens; sync accepts valid records; students cannot mark themselves present; link hidden from the computer operator |
| Archived students | List and restore work on desktop and phone layouts; owner and admin only |
| Accountant and fees | No branch = whole madrasa (decision D default); a branch = that branch only. The same accountant can read the student list and profiles, not private documents |
| Dead buttons | Removed from the teacher dashboard; the Hifz entry buttons now open the Quran lessons page |
| Found while checking | Archived students stayed on the teacher roster, so that class could not save attendance. The phone layout had no archived view. The accountant's menu showed two links that returned 403. All fixed |
| Found while checking | `users.role` defaults to `branch_staff`, so every account read from the database counted as branch staff. Parents got 403 on their child's page, parents and students could not load the photo, and a parent with a branch set could view every student in it. The student rules now ignore that column |

Checks after Phase 0 (SQLite): Pest **484 tests, 482 passed, 2 skipped**; type check and build passed; PHPStan 765 errors (768 before, none on new lines); formatting failures are older than this phase.

Browser check on a throwaway database: teacher dashboard (save and reload), offline download, record and sync, archived list and restore (desktop and 375px), accountant fees and one payment, parent child page.

Not checked: MySQL, the live database, 768px, Urdu layout of these screens, a real phone, printing.

Left open from Phase 0:

- Deleting a branch empties `users.branch_id` (the database does this), which would widen a branch accountant to the whole madrasa. Handle it when branches are built (Phase 2). Nothing can delete a branch today.
- The teacher dashboard is hard to read in dark mode (fixed grey text). Phase 2, with the sidebar work.
- Sidebar links for timetable, homework and messages still lead to read-only dashboard sections. Phase 2.
- In tests, a user made by the factory lacks database defaults such as `users.role`. Use `->fresh()` when testing who may see what.
- The parent child page shows raw dates (`2026-12-22T00:00:00.000000Z`) and is English only. With the Urdu pass.
- At 1024px the fee payment form is squeezed inside the table and clipped. Phase 4, or earlier if it is in your way.
- The students screen on desktop has English-only labels, including "Archived" and "Restore". With the Urdu pass.

### Phase 1: exams, marks, results, result cards (done, 22 December 2026)

| Item | What changed |
|---|---|
| One result service | `app/Services/ExamResultService.php` does saving, publishing, ranking and cards for admin, teacher, parent and student |
| Exam list | Search, filters, create, edit, cancel with a reason, reopen |
| Date sheet | Papers per subject with date, time, hall, total and pass marks; print; hidden from families until "Show to students" |
| Marks | One subject at a time, absent box, works on a phone. Changing published marks needs a reason and is audited |
| Publish | Blocked while a student has some marks missing. Unpublish needs a reason |
| Result cards | Printable HTML in English and Urdu for admin, student and parent |
| Result rules | Grade names and bands, pass percentage, position by class or section, set per madrasa. A published exam keeps the rules it was published with |
| Menu | "Exams" under Academic for admin and teacher |
| Found and fixed | Totals counted only entered subjects (false 100%); students who changed class lost old result cards; the student PDF lost Urdu names |

How results are worked out now: absent counts as 0 and fails; a student with no marks at all gets no result; a failed student still gets a grade (by percentage) and a position. See decision J.

Database: one additive migration, `2027_12_23_000001_add_exam_result_workflow.php`. It applied on the local MySQL database; the tests run on SQLite only.

Checks after Phase 1 (SQLite): Pest **498 tests, 496 passed, 2 skipped** (14 new in `ExamWorkflowTest`); type check and build passed; PHPStan 710 errors (765 before, none on new lines). Pint still fails on some edited files for style that was there before.

Browser check on a throwaway database:

- Create exam, date sheet (edit, save, show to students, print), marks (including over the total and absent), publish, change a published mark with a reason, unpublish with a reason, history, result rules (save).
- Result card in English and Urdu, teacher read-only view after publishing, parent result card link.
- 360px: exam page in English and Urdu, date sheet in Urdu. 768px: exam list and result rules.
- Fixed while checking: Urdu names jumped to the far side of their row; date boxes overlapped the time box; dialog title and close button were on the wrong sides in Urdu (shared dialog, all screens); "A+" read "+A" in the rules form; list filters were cut off on tablets.

Not checked: MySQL, the live database, a real phone or printer, cancel and reopen in a browser, a teacher entering marks in a browser, the student portal in a browser, Arabic layout (tests cover the server side of cancel, teacher entry and student cards).

One unpublish took 32 seconds on the test server. Two repeats took about 1 second or less. Cause unknown; watch for it.

Limits:

- A teacher assigned to a class (Staff screen, timetable or course) can enter marks for all its subjects. Marks are not limited to one subject per teacher.
- Exams published before this change keep their old grades. An exam without stored totals has no result card until its marks are saved again.

### Phase 2: sidebar and daily work

1. Tenant and Madrasa cleanup, branch part only (section 5). **Must come before branches.**
2. Branch screen and assigning users and classes.
3. Sidebar and `NavigationPermissions` together, with the mobile drawer.
4. Timetable, then homework and grading.
5. Leave requests and approval.
6. Messages, including parents sending them.
7. Remarks and class diary.
8. Hide courses, resources and points (decision F).

### Phase 3: SaaS

Tenant status, super admin area with its own sidebar, approval before a madrasa goes live, per-madrasa suspension of users, plans, trial, student limits, onboarding, per-madrasa website, results and contact form, and the public admission application (decision G). Also: stop emailing temporary passwords and listing every madrasa on the registration page.

### Phase 4: finance

First add the missing uniqueness rules after a duplicate check. Then fee structure, bulk monthly challans that cannot repeat, concessions, expenses, salaries and donations with separate funds. No Shariah rule is coded until a mufti answers section 7.

### Phase 5: Darul Iqama, library

### Phase 6: WhatsApp alerts, JazzCash and Easypaisa, Wifaq export and import, mobile app

A written proposal comes first.

### Before real data goes on a public server

Not in your phases, but needed: MySQL testing, HTTPS and security headers, two-factor for owners and admins, backups with a tested restore, queue and scheduler processes.

## 5. Proposal: Tenant and Madrasa (needs approval)

**Today.** `tenants` is the real madrasa: 77 tables carry `tenant_id`, and memberships, branding and settings hang from it. `madrasas` (name, slug, active) is used only as a required parent of `branches`, and nothing creates rows in it.

**Proposed design.** `tenants` is the only madrasa record. The screen word stays "Madrasa". A branch belongs to a tenant. A user's branch is stored on their membership (`tenant_user`), because one account can belong to several madrasas but `users.branch_id` holds only one.

**Migration, no deletes and no renames:**

1. A read-only check on a copy of the real database: rows in `madrasas`, branches with no or a mismatched `tenant_id`, users with `madrasa_id` or `branch_id`.
2. New migration: make `branches.madrasa_id` optional, add `tenant_user.branch_id`, add `tenants.slug`.
3. Fill the new columns where the match is certain. Report the rest for a person to decide.
4. Read branch from the membership through one service, with two-madrasa and two-branch tests.
5. Leave `madrasas`, `users.branch_id` and `users.madrasa_id` in place. Removing them later needs separate approval.

**Undo:** old columns are untouched, so the previous code keeps working.

The database stays shared. A separate database per madrasa (CLAUDE.md section 5) is not part of this plan.

## 6. Decisions for the owner

| | Question | Suggested | Needed by |
|---|---|---|---|
| A | Approve this plan, including Phase 0? | **Approved** 22 December 2026 | Done |
| B | Approve the Tenant design in section 5? | Yes | Phase 2 |
| C | Grade names, pass marks, and whether position is per class or section? | **Approved** 22 December 2026: each madrasa sets its own under Exams, Result rules | Done |
| D | Is an accountant for the whole madrasa or one branch? | **Applied in Phase 0:** whole madrasa unless a branch is set. Say if you want it otherwise | Done |
| E | Does "no branch" mean shared or unassigned? | Unassigned: owner and admin only | Phase 2 |
| F | Hide or build courses, resources, points? | Hide | Phase 2 |
| G | Which phase gets public admission applications? | Phase 3 | Phase 3 |
| H | Is the app live with real data anywhere? | Tell us | Now |
| I | May a throwaway MySQL database be created in Laragon for testing? | Yes (Phases 0 and 1 were checked on SQLite only) | Before going live |
| J | Should a student who failed still get a grade and a position? Today they get both | Tell us | Before first real results |

## 7. Shariah questions to confirm with a mufti

These are questions only. Nothing here is decided.

1. Which student costs (stipend, food, lodging, books, fees) may zakat cover, and what form of ownership transfer (tamleek) is required?
2. May zakat ever pay teacher salaries, utilities or construction?
3. Does the madrasa use hila-e-tamleek? If so, is it permitted, and how should it be recorded?
4. Must fitrana, fidya, kaffara and nazr be kept apart from zakat, and from nafl sadaqat and atiyat?
5. May unspent zakat carry into the next year, and is there a time limit?
6. May a donation given for one purpose be moved to another?
7. How are qurbani hide proceeds to be handled?
8. May an eligible student's fee be settled from zakat, and by what procedure?

## 8. Log

| Date | Work |
|---|---|
| 22 December 2026 | Baseline, gap check, module matrix and this plan. No application code changed |
| 22 December 2026 | Plan approved. Phase 0 done |
| 22 December 2026 | Phase 1 done: exams, date sheet, marks, results, result cards |
| 23 December 2026 | Remaining Phase 1 screens checked in a browser; small layout and Urdu fixes |
