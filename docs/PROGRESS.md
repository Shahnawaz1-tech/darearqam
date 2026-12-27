# Progress: madrasa SaaS plan

Start here in a new session. Last updated: 26 December 2026, branch `shan_darearqam`, after steps 1 to 8 of the Super Admin platform and part 1 of the public server ([PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), sections 7 and 9 to 18). Check `git status` for what is committed and pushed.

**Status: Phases 0 to 5 are done. Of Phase 6 ([PHASE_6_PROPOSAL.md](PHASE_6_PROPOSAL.md)), steps 6a (Wifaq lists and results) and 6c (bank details and Raast QR on challans) are built. Both migrations have been run on `darearqam_db`. The other steps wait for the owner.**

**Before using this code on any existing database, back it up and run `php artisan migrate`.** The code reads columns that these migrations add, so pages fail until they have run:

| Migration | Phase | Local MySQL `darearqam_db` |
|---|---|---|
| `2027_12_23_000001_add_exam_result_workflow` | 1 | Applied (checked 23 December 2026) |
| `2027_12_24_000001_move_branch_to_membership` | 2 | Applied (found already applied on 23 December 2026) |
| `2027_12_25_000001_complete_class_work_tables` | 2 | Applied 23 December 2026, after a backup |
| `2027_12_26_000001_add_madrasa_lifecycle_and_plans` | 3 | Applied 23 December 2026, when the local database was rebuilt |
| `2027_12_26_000002_add_website_switch_to_tenants` | 3 | Applied, same rebuild |
| `2027_12_26_000003_add_online_admissions` | 3 | Applied, same rebuild |
| `2027_12_27_000001_protect_fee_records` | 4 | Applied 23 December 2026, after a backup |
| `2027_12_27_000002_add_fee_structures` | 4 | Applied, same day |
| `2027_12_27_000003_add_funds_and_expenses` | 4 | Applied, same day |
| `2027_12_27_000004_add_salaries` | 4 | Applied, same day |
| `2027_12_27_000005_add_donations` | 4 | Applied, same day |
| `2027_12_27_000006_add_cash_transfers` | 4 | Applied, same day |
| `2027_12_28_000001_add_hostels` | 5 | Applied 24 December 2026, after a backup |
| `2027_12_28_000002_add_library` | 5 | Applied, same day |
| `2027_12_29_000001_add_wifaq_records` | 6a | Applied 24 December 2026, after a backup |
| `2027_12_30_000001_add_payment_accounts` | 6c | Applied 24 December 2026, after a backup |
| `2027_12_31_000001_extend_admission_applications` | Admission | Applied 24 December 2026, after a backup |
| `2027_12_31_000002_add_admission_assessments_and_interviews` | Admission | Applied 24 December 2026, after a backup |
| `2027_12_31_000003_add_admission_messages` | Admission | Applied 24 December 2026, after a backup |
| `2028_01_04_000001_add_plan_payments` | Platform | Applied (checked 26 December 2026) |
| `2028_01_05_000001_add_registration_and_deletion_to_tenants` | Platform | Applied 26 December 2026, after a backup |
| `2028_01_06_000001_add_subscriptions` | Platform | Applied 26 December 2026, after a backup |
| `2028_01_07_000001_add_plan_invoices_and_refunds` | Platform | Applied 26 December 2026, after a backup |
| `2028_01_08_000001_add_platform_roles_and_two_factor` | Platform | Applied 26 December 2026, after a backup |
| `2028_01_09_000001_add_tenant_domains` | Platform | Applied 26 December 2026, after a backup |
| `2028_01_10_000001_add_madrasa_databases` | Platform | Applied 26 December 2026, after a backup. Own databases stay off |
| `2028_01_13_000001_add_section_subjects_and_exam_times` | Academic settings | Applied 27 December 2026, after a backup |

The two Phase 2 migrations were run up, down and up again on a throwaway SQLite database with no rows lost. On the local MySQL 8.0 database only "up" was run: no row counts changed and no broken references. Undoing them has not been tried on MySQL. The backup is in `storage/app/private/backups` (not in git); restoring it has not been tried.

The three Phase 3 migrations were run up, down and up again on a throwaway SQLite database: every madrasa was kept, stayed active, and got no end date. On the local MySQL database they ran as part of a rebuild from empty tables at 14:31 on 23 December 2026, so running them on MySQL tables that already hold records is still untested.

The six Phase 4 migrations ran on the empty MySQL test database `darearqam_test`, and as an upgrade on a throwaway SQLite database that already held records. On a copy of it they were undone and run again: students, accounts, madrasas, classes, fee bills and payments were all kept, with no broken references. Undoing them drops the new finance tables, so anything entered in those would be lost. 
Before they ran on `darearqam_db`, the backup taken for it was restored into `darearqam_test` (all 95 tables and 158 rows came back) and the six migrations were rehearsed on that copy. On both, the only old table that changed was the migration log, and the 11 new tables are empty. The local database had no fee records, so converting old fees on real data is covered by tests only. The test database was emptied afterwards.

The two Phase 5 migrations add new tables and one column, `fee_structures.hostel_only`. They ran on a throwaway SQLite database that already held records, and on `darearqam_test` (MySQL 8.0) they were run, undone and run again. Before they ran on `darearqam_db`, its backup was restored into `darearqam_test` (all 106 tables and 159 rows matched) and the two migrations were rehearsed on that copy. On both, nine empty tables were added and the only old table that changed was the migration log. The test database was emptied afterwards. Undoing them on real data has not been tried.

The 6a migration adds one table, `wifaq_entries`, and one column, `students.wifaq_registration_number`. Before it ran on `darearqam_db`, its backup was restored into `darearqam_test` (all 115 tables and 161 rows matched) and the migration was rehearsed on that copy. On both, one empty table was added and the only old table whose rows changed was the migration log. Afterwards 132 pages were loaded as each of the five local accounts and as a visitor: no server errors, and no record changed. The local database has no parent login linked to a child, so no child page was opened there. The test database was emptied.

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

As found on 22 December 2026. The matrix in section 3 shows where each stands now.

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
| Anyone who registers can create a madrasa, with no approval (**fixed in Phase 3**) | Code |

## 3. Module status matrix

Order follows your sidebar.

**Status:** Works = screen to database traced and tests pass (not browser-checked). Partial = core works, something important is wrong or missing. Broken = main purpose fails. Backend = server code only. Display = readable, no data entry. Missing = nothing usable.

"Role" under Policy means a route role group or manual check, with no model policy.

| Module | Route | Controller | Policy | Model | UI | Tests | Status |
|---|---|---|---|---|---|---|---|
| **1. Dashboard** | | | | | | | |
| Admin dashboard | Yes | DashboardStats | Role | n/a | Yes | Yes | Works |
| Teacher dashboard | Yes | Teacher\Dashboard | Role | n/a | Yes | Yes | Works |
| Student portal | Yes | Student\Dashboard | Role | n/a | Yes | Yes | Works |
| Parent portal | Yes | ParentPortal | Role + child link | n/a | Yes | Yes | Works |
| **2. Dakhla & Talaba** | | | | | | | |
| Applications | Yes | Public\AdmissionApply, AdmissionApplication | AdmissionApplication | Yes | Yes | Yes | Works |
| New admission | Yes | Student | Student | Yes | Yes | Yes | Works |
| Students | Yes | Student, StudentProfile | Student | Yes | Yes | Yes | Works |
| Promotion, transfer | Yes | StudentEnrollment | Student | Yes | Yes | Yes | Partial (no branch transfer) |
| Guardians, linked logins | Via student | Student, StudentLogin | Student | Yes | Inside student | Yes | Partial (no list of guardians) |
| Admission settings | Yes | AdmissionSettings | Role | Yes | Yes | Yes | Works |
| **3. Taleemi Nizam** | | | | | | | |
| Taleemi saal | Yes | AcademicSession | AcademicSession | Yes | Yes | Yes | Works (Shawwal–Shaban and Muharram–Dhul Hijja years to choose from) |
| Darjaat | Yes | Class | Class | Yes | Yes | Yes | Works |
| Sections | Yes | StudentSection | Role/Class | Yes | Yes | Yes | Works |
| Books, subjects | Yes | Subject | Subject | Yes | Yes | Yes | Partial (links stored twice) |
| Timetable | Yes | Timetable | Role + class access | Yes | Yes | Yes | Works (clashes checked for class, section and teacher, not rooms) |
| Maqdar-e-khwandagi | Yes | Syllabus, SyllabusCoverage | Syllabus | Yes | Yes | Yes | Works |
| **4. Hazri** | | | | | | | |
| Students | Yes | Attendance, Teacher\Action | Attendance | Yes | Yes | Yes | Works |
| Staff | Yes | StaffAttendance | StaffAttendance | Yes | Yes | Policy | Works |
| QR, ID cards | Yes | AttendanceQr | Role | Yes | Yes | Yes | Works (no real camera) |
| Offline attendance | Yes | OfflineAccess, OfflineSync | Role | Yes | Yes | Yes | Works (device download not tried in a browser) |
| Leave | Yes | LeaveRequest, Student\LeaveRequest, ParentPortal | Role + class access, child link | Yes | Yes | Yes | Works (does not write attendance) |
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
| Public result lookup | Yes | Result | Throttle | Yes | Yes | Yes | Works (per madrasa) |
| **7. Maliyat** | | | | | | | |
| Fee structure, concessions | Yes | Admin\FeeSetup | Role + approval rule | Yes | Yes | Yes | Works |
| Monthly challans (bulk), printing | Yes | Admin\Challan | Role + approval rule | Yes | Yes | Yes | Works (no late fee, question 9) |
| Bills, payments, receipts, discounts, reversals | Yes | Admin\Fee, FeePayment | Role + approval rule | Yes | Yes | Yes | Works |
| Fees still owed | Yes | Admin\Defaulter | Role | Yes | Yes | Yes | Works |
| Expenses | Yes | Admin\Expense | Role + approval rule | Yes | Yes | Yes | Works |
| Salaries, pay slips, own slips | Yes | Admin\Salary, MySalary | Role + approval rule | Yes | Yes | Yes | Works (cuts are typed by hand) |
| Zakat, sadaqat, atiyat | Yes | Admin\Donation | Role + approval rule | Yes | Yes | Yes | Works (zakat and wajib sadaqat cannot be spent yet) |
| Cash book, month report | Yes | Admin\CashBook | Role | Yes | Yes | Yes | Works (not a full ledger) |
| **8. Asatiza & Staff** | Yes | Staff | Staff | Yes | Yes | Yes | Works |
| **9. Darul Iqama** | | | | | | | |
| Hostels, rooms, who lives where | Yes | Hostel | Role + warden check | Yes | Yes | Yes | Works |
| Night roll call | Yes | HostelRollCall | Role + warden check | Yes | Yes | Yes | Works |
| Hostel fee on the challan | Yes | Admin\FeeSetup, Challan | Role | Yes | Yes | Yes | Works |
| **10. Kutub Khana** | | | | | | | |
| Books and copies | Yes | Library | Role + librarian check | Yes | Yes | Yes | Works |
| Lending, returns, late list | Yes | LibraryLoan | Role + librarian check | Yes | Yes | Yes | Works (no fines) |
| Own room and own books | Yes | MyHostel, MyLibrary | Own records only | Yes | Yes | Yes | Works |
| **11. Rabta** | | | | | | | |
| Notices | Yes | Notice | Notice | Yes | Yes | Yes | Works |
| Messages, class discussions | Yes | ParentMessage, Discussion, Student\Discussion, ParentPortal | Role + class access, child link | Yes | Yes | Yes | Works (inside the app only) |
| Inquiries | Yes | ContactInquiry | Role | Yes | Yes | Yes | Works (per madrasa) |
| **12. Reports & Documents** | | | | | | | |
| Reports | Yes | Reports | Role | n/a | Yes | No | Partial (branch rules) |
| Certificates, vouchers, receipts | Yes | Document | Student | Yes | Yes | Yes | Partial (no revoke) |
| Madrasa rules | No | None | None | Yes | Unrouted | Service only | Missing |
| **13. Website** | Yes | Homepage, MadrasaSite | Role | Yes | Yes | Yes | Works (own site per madrasa; the editor is English only) |
| **14. Settings** | | | | | | | |
| Madrasa branding | Yes | Branding | Tenant | Yes | Yes | Yes | Works |
| Branches | Yes | Admin\Branch | Branch | Yes | Yes | Yes | Works |
| Users | Yes | UserManagement, UserApproval | Staff, gate | Yes | Yes | Yes | Works |
| Roles | Yes | Admin\Branch, UserManagement | n/a | Fixed list | Yes | Yes | Partial (fixed roles; the owner can appoint a branch admin) |
| **Not on your sidebar** | | | | | | | |
| Homework | Yes | Homework, Student\HomeworkSubmission | Homework | Yes | Yes | Yes | Works |
| Class diary, remarks | Yes | ClassDiary, Remark | Role + class access | Yes | Yes | Yes | Works |
| Courses, resources, points | Kept | Student\Dashboard | Role | Yes | Hidden (decision F) | Partly | Hidden |
| **Platform super admin** | | | | | | | |
| Demo requests, sales page | Yes | Platform\* | Platform flag | Yes | Yes | Yes | Works |
| Approve, activate, suspend madrasas | Yes | Platform\* | Platform flag | Yes | Yes | Yes | Works |
| Plans, trial, student limits | Yes | Platform\* | Platform flag | Yes | Yes | Yes | Works |
| Plan payments: record, cancel, list by month and madrasa | Yes | Platform\PlanPayment | Platform flag | Yes | Yes | Yes | Works (written down by hand, no receipt to print) |
| Overview figures: registrations, size, limits, plans, branches | Yes | Platform\Overview | Platform flag | n/a | Yes | Yes | Works (counts only) |
| A database per madrasa | Yes | Platform\MadrasaDatabase, `madrasa:*` commands | Platform owner | n/a | Yes | Yes | Built, switched off; no madrasa has moved |
| Onboarding | Yes | MadrasaApplication, dashboard list | Role | Yes | Yes | Yes | Works |

Urdu: the files hold the same 1,877 keys in English and Urdu, but many admin screens do not use them (classes, sections, subjects, sessions, notices, documents, student profile and others).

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

- ~~Deleting a branch would widen a branch accountant to the whole madrasa.~~ Closed in Phase 2: the branch is on the membership, and the database refuses to delete a branch that still has people.
- ~~The teacher dashboard is hard to read in dark mode.~~ Closed in Phase 2.
- ~~Sidebar links for timetable, homework and messages lead to read-only sections.~~ Closed in Phase 2.
- In tests, a user made by the factory lacks database defaults such as `users.role`. Use `->fresh()` when testing who may see what.
- ~~The parent child page shows raw dates and is English only.~~ Closed in Phase 2.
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

### Phase 2: sidebar and daily work (done, 23 December 2026)

| Item | What changed |
|---|---|
| Branch on the membership | A person's branch is stored per madrasa (`tenant_user.branch_id`) and read through one service, `app/Support/BranchMembership.php`. Old columns are untouched |
| Branches screen | Add, edit, place classes and people. Only the owner appoints, moves or removes a branch admin |
| Menu | Follows the 14-point order, for each role. Courses, resources and points are hidden |
| Timetable | Weekly periods per class or section. A class, section or teacher cannot be booked twice at the same time |
| Homework | Give, edit, delete, check with marks and a note |
| Leave | Families ask; staff approve or refuse with a note |
| Messages | Parents and staff write to each other; staff start class discussions and students reply |
| Remarks, class diary | Staff write them; families read them |
| Parent pages | Rebuilt in both languages, with a page per child |
| Found and fixed | Dates and counts printed as `{{date}}`; breadcrumb linked to a page that does not exist; the search box covered the language button on tablets; a student with no result saw "0%, D"; wrong attendance gauge; dark mode colours; Urdu headings and labels cut off; a branch admin's syllabus filter listed other branches' teachers |

How it behaves now:

- **No branch = unassigned (decision E).** A class, student or exam with no branch is seen by the owner and admin only, not by branch admins. Branch admins no longer review registrations.
- Giving a teacher a period lets them open that class and its students.
- A parent's question is private from the other parent. When one staff member opens it, it counts as read for all staff. Staff cannot write to a student who has no parent account.
- Teachers change only their own remarks and diary entries (one entry per teacher, class and day). Admins and branch admins may correct any they can see.
- Messages are read in the app. No SMS or WhatsApp is sent.

Removed routes: `teacher.submissions.grade` (now `homework.check`) and `teacher.export.marks` (same as `teacher.exams.export`).

Checks after Phase 2 (SQLite): Pest **568 tests, 566 passed, 2 skipped**, 1 warning; type check and build passed; PHPStan 670 errors (710 after Phase 1, none on new lines). A text-direction fix on two lines of the student dashboard came after that run; only the type check and build were repeated for it.

Browser check on a throwaway database, at 360px and mostly at 768px, in Urdu and English: a teacher gave and checked homework, wrote a remark and a diary entry; a student read them and asked for leave; a parent read everything and wrote a message; the owner added a period and a branch, approved the leave, replied, and started a class discussion that the student could open.

After the migrations, the list and detail pages were opened by script as owner, teacher, parent and student on the local MySQL database (almost empty: 1 student, 1 class): no server errors. Nothing was saved in that check.

Not checked: saving on MySQL, the live database, a real phone or printer, Arabic screens, and signing in as branch admin, accountant or computer operator in a browser. Also not tried in a browser: moving classes and people between branches, editing and deleting entries, a student's reply in a class discussion.

**Added after Phase 2 (23 December 2026): linking logins.** The student profile has a "Logins" section (on a phone, under Parents). It links a parent or student login that already exists in the madrasa to a student already admitted, and removes it again. Before this, a login could only be linked in the admission form.

- Owner and admin search by name, email or phone. A branch admin must type the full email, and only for students of their branch.
- A login that belongs to another student, also an archived one, is refused. If the login only has the empty application that the portal creates at first sign-in, that application is archived; only the owner or an admin may do this.
- A student login with the same email as the student record cannot be removed until that email is changed, because the portal links by email at the next sign-in.
- Every link and removal is in the student's activity log.
- Fixed with it: "disable login" on the students list could switch off an account that another madrasa also uses. It is now refused.

Checks: Pest **585 tests, 583 passed, 2 skipped** (17 new in `StudentLoginLinkTest`), type check, build, PHPStan 646 errors with none on new lines. Browser, throwaway database, Urdu, 360px and 1280px: linked a parent and a student login, removed the student login. On the local MySQL database the page and search were only opened, nothing was linked.

Known limits: the "disable login" and "reset" buttons on the students list act on the first linked parent only. A person who is staff cannot also be a parent in the same madrasa, because an account has one role per madrasa.

To run the suite faster, start `php vendor/bin/pest --shard=1/3`, `2/3` and `3/3` side by side, each with its own `TEST_TOKEN` (1, 2, 3). `php artisan test --parallel` stops on an unneeded import in `DemoAccountsSeederTest.php`.

Still English only, for a separate Urdu pass: students list and student profile, pending admission page, "Select teacher" on the syllabus page, the header search window, and other older admin screens. Arabic lacks many older texts.

### Phase 3: SaaS (done, 23 December 2026)

| Item | What changed |
|---|---|
| Joining | `/register/madrasa` is open to anyone. The madrasa and its owner stay closed until the platform owner approves; the trial starts that day |
| Platform area | `/platform` with its own menu: overview, madrasas (approve, refuse, suspend, reactivate, plan, end date, student limit, payments, history), plans and trial rules, all plan payments |
| Platform owner | An existing account gets `/platform` with `php artisan platform:owner email`, on the server only. `--remove` takes it away. The owner can add billing and support staff at `/platform/staff`; they need two-factor sign-in |
| Plan ends | 7 days of warnings with everything working, then people can read but not change. Nothing is deleted. Trial and grace days can be changed under Plans |
| Student limit | Checked where a student becomes active, so every way of admitting obeys it |
| Stop one person | Users screen: stop or restore access to this madrasa only, with a reason |
| New logins | A link that works once, for 7 days, instead of an emailed password. The office can also copy it |
| Registration page | Asks for the madrasa's code. It no longer lists the madrasas |
| Setup list | Five first steps on the dashboard of a new madrasa, ticked from real records |
| Website per madrasa | `/m/name` with its own pages, results and contact form. Closed until the owner opens it; the owner can preview |
| Online admission | `/m/name/apply`: form with papers, a number, and a status page. The office reads, corrects, asks, refuses or accepts. Accepting makes one waiting student, finished on the admission form |

How it behaves now:

- Existing madrasas stay active, with no end date and no limit.
- The madrasa in `MADRASA_PUBLIC_TENANT_ID` keeps `/madrasa` and, if set, the home page. Its website is always open.
- Families get no email, SMS or WhatsApp about an application. They open the status page with the number and their mobile number.
- Papers are optional online and can be brought later. Only Pakistani mobile numbers are accepted. Ten applications a day from one number.
- Accepting needs a current academic session with an open admission window and an active class.
- Refusing is the "cancel" of an application. Nothing is deleted, and it can be opened again.

Found and fixed while checking in a browser:

- An accepted application showed a blank page.
- After sending, a family on a phone landed at the page footer and did not see their number.
- Every madrasa carried Dar-e-Arqam's seal and name in browser titles, and "Add starter content" filled in Dar-e-Arqam's phone, email and founder. A madrasa without a logo now gets a plain mark (`public/images/madrasa.svg`), and starter content uses its own details.
- Admission numbers started with DEA for every madrasa. New madrasas get ADM; DEA goes on where it is in use.
- Parent logins made at admission never received a password or link.

Removed: `components/admin/admission-applications-panel.tsx` (never opened by any page, replaced) and the email with a password in it.

Checks after Phase 3 (SQLite): Pest **624 tests, 622 passed, 2 skipped**; type check and build passed; PHPStan 631 errors (646 before, none on new lines).

Browser check on a throwaway database: sign up, approval, email confirmation, setup list, opening the website and online admission, applying with a photo and a too-large file, status page, asking the family, accepting, the admission form to an active student, print view, 7-day warning, read-only, suspension, stopping a person, the login link used twice. Phone width mostly in Urdu; the office pages mostly at 1280px in English; the dashboard at 768px.

On MySQL every page without a record number in its address was loaded for each of the five local accounts and as a platform owner: no server errors. Saving on MySQL was not tested.

Not checked: real email, a real phone or printer, Arabic screens. Only tested by the test suite, not in a browser: correcting, refusing and reopening an application, saving a plan, results and contact form on `/m/name`, joining with a madrasa code, branch admin on applications.

Limits:

- The price is a note; no money is collected. Since 25 December 2026 payments are written down by hand (decision JJ); the end date is still set by hand.
- Large papers also need `upload_max_filesize` and `post_max_size` in PHP to be high enough. The form warns first.
- The sign-in, sign-up and "madrasa closed" pages are shared by all madrasas and show the name "Madrasa Dar-e-Arqam, Gurguri". See decision K.
- Still English only: the website editor and the Users screen, besides the list at the end of Phase 2.

### Phase 4: finance (done, 23 December 2026)

Faults the fee module had before this phase, proven with a temporary test on 23 December 2026. All are fixed except the last one:

| Fault | Result of the test |
|---|---|
| The same student can be charged twice for one month | Two bills made |
| Pressing "Save" twice records a payment twice | Two payments made |
| A payment dated next year is accepted, and any text is accepted as a month | Accepted |
| "Overdue" on the dashboard and in reports leaves out part-paid bills | 2 counted out of 3 |
| An accountant takes payments but cannot print the bill or receipt | Refused (403) |
| Deleting an office account erases who recorded a payment | Name lost |
| Permanently deleting a student deletes the payments too. Only "Remove demo data" does this today | 0 payments left |
| Correcting a bill, giving a discount and reversing a payment have no screen | Server only |
| The fee screens and prints are mostly English | Seen in the code |
| The student's "monthly fee" field is used by nothing, and the shorter admission form no longer asks for it | Seen in the code |

What was built, in this order:

1. **Safe base.** The faults above. A money record can no longer be deleted with a student or an account; it keeps the name of the person who made it. A wrong record is cancelled with a reason, never erased.
2. **Fee structure.** Fees by class (and branch): monthly, yearly or once, with a start date. A concession per student: full, percent or a fixed amount, with a reason and end date.
3. **Monthly challans.** Make them for a class, a branch or everyone, with a preview first. A second run skips students who already have one; the database itself refuses a duplicate. Unpaid older months appear as arrears. Print one or many, English and Urdu.
4. **Payments.** Collect, print a numbered receipt, reverse with a reason. Defaulters list. Parents and students see the same figures.
5. **Expenses.** Category, payee, voucher number, bill photo in private storage, paid from which fund.
6. **Salaries.** Monthly pay per person, salary sheet per month (once only), additions and deductions typed by hand, pay slip. Teachers see only their own slips.
7. **Donations and funds.** Zakat, wajib sadaqat, nafl sadaqat and atiyat, each in its own fund with its own balance and receipts. No screen moves money between funds.
8. **Cash book and month report.** Money in and out by day, by cash or bank, and by fund.

Rules for all of it:

- Whole rupees. English calendar months; the due day can be set (10th to begin with).
- No late fee is added. That is question 9 for the mufti.
- Every query is limited to the madrasa and branch, with tests against another madrasa, another branch and each wrong role.
- Existing double bills are listed for the office. Nothing is merged or changed on its own.
- This is not a full accounting system: no ledger, balance sheet or audit report.

Checked on 23 December 2026:

- Tests: 698 on SQLite, 696 passed, 2 skipped. The 66 finance tests also passed on MySQL 8.0 (`darearqam_test`).
- After migrating `darearqam_db`, every page without a record number in its address was loaded as each of the five local accounts and as a visitor: no server errors.
- Type check, lint of the new screens and the frontend build pass. PHPStan still reports 563 older notes; this phase added none.
- In a browser on a throwaway database: the money screens at 360px in Urdu, the cash book at 768px and 1280px in English, one payment taken through the screen, a salary slip print, and a teacher's own pay page. Two layout faults found at tablet width were fixed.

Not checked:

- The browser check did not click through every form: fee setup, making challans, expenses, donations, salaries and transfers were entered through the same routes by a script.
- Real printing, a real phone, Arabic screens, a branch admin or accountant in the browser.
- Two people saving at the same moment on MySQL. The code locks rows and the database refuses duplicates; no load was applied.

Choices made while building, for the owner to confirm (section 6):

- Wajib sadaqat is locked for spending like zakat, until question 4 is answered.
- Additions and deductions on a salary need the owner or an admin.
- The student's old "monthly fee" value still affects no bill. Fee structure and concessions decide every bill.
- The older "Fee vouchers" and "Fee receipts" pages are still in the menu beside the new ones.

#### Finance pages rebuilt (26 December 2026)

The seven finance pages share one row of tabs, refresh every minute and work from phone to desktop. How to use them, and what can be changed or removed: "Finance, step by step" in [MADRASA_WORKFLOWS.md](MADRASA_WORKFLOWS.md). No migration was needed.

New on the server: a concession can be changed, a donation's giver and notes can be corrected, and a person who never had a salary slip can be removed. `bootstrap/app.php` now turns off `putenv`, because on Laragon's Apache some requests failed with "No application encryption key". Settings that exist only as system environment variables, without a `.env` file, should be checked on the server before going live.

Checked: 1,270 tests on SQLite, 1,262 passed, 8 skipped; after the last changes the 85 finance and 8 translation tests passed again. In a browser on a throwaway database: the adding, changing, cancelling, reversing and removing actions were pressed on the seven pages at 1440px, mostly in English; layouts were looked at in Urdu and at phone and tablet width. The prints and downloads opened. On MySQL the pages were only opened.

Not checked: real printing, a real phone, Arabic screens, an accountant or branch admin in the browser.

For the owner to decide: the cash book accepts a transfer larger than what is held. The form now warns, but does not refuse.

### Phase 5: Darul Iqama, library (done, 23 December 2026)

Nothing existed for either before: the website's "library" only lists publications.

1. **Darul Iqama.** Hostels (boys or girls, per branch or for the whole madrasa), rooms with beds, who lives where, moving and leaving. A student can live in one room at a time, and only in a hostel of their own gender and branch.
2. **Night roll call.** Each night: present, away or missing, with a note. A correction keeps what was there before.
3. **Hostel fee.** A fee in Fee setup can be marked "hostel residents only"; it joins the monthly challan of students who lived in a hostel that month.
4. **Library.** Books, numbered copies, lending to students and staff, returns, lost copies, an overdue list. No fines.
5. **Own views.** Students and staff see their books; students and parents see the room.

Who works here: owner and admins (a branch admin in their branch), a staff member named as warden of a hostel, and staff named as librarians.

Not included: going-out passes, a visitors register, messages to parents, catalogue search for students.

Choices made while building, for the owner to confirm:

- Only the owner and admins put a student into a hostel or take them out, because it changes the monthly bill. A warden takes the roll and moves students between rooms of their own hostel.
- A student who moves in after the month's challans were made is not charged hostel fees for that month.
- A concession on monthly fees also reduces monthly hostel fees.
- A stay ended on the day it began is treated as a wrong entry and is not charged.
- A student saved without a gender counts as male, so they can only be put in a boys' hostel. The admission form asks for it.

Checked on 23 and 24 December 2026:

- After migrating `darearqam_db`, every page without a record number in its address (129) was loaded as each of the five local accounts and as a visitor: no server errors, and no record changed.
- Tests: 713 on SQLite, 711 passed, 2 skipped. The 92 hostel, library, finance and menu tests also passed on MySQL 8.0 (`darearqam_test`). After the last two screen fixes the menu and translation tests passed again (14).
- Type check, lint of the new screens, code style and the frontend build pass. PHPStan still reports 563 older notes; none are on lines from this phase.
- In a browser on a throwaway database: the hostel list at 360px in English; the hostel page, roll call, lending list and lend form at 360px in Urdu; the book list at 768px in Urdu; the fee form, a roll call saved and a book lent at 1280px in English; a student's own room and books, a warden's hostel page and menu, and a parent's menu at 360px.

Not checked:

- Through the screens (tests only): adding a hostel or room, giving a bed, moving or ending a stay, adding a book, taking a copy back or marking it lost, naming a librarian.
- A branch admin in the browser, Arabic screens, a real phone.
- Two people saving at the same moment on MySQL. The code locks rows and the database refuses duplicates; no load was applied.

### Phase 6: WhatsApp alerts, JazzCash and Easypaisa, Wifaq export and import, mobile app (proposed 24 December 2026)

**6a, Wifaq: built 24 December 2026.** Under Exams, "Wifaq ul Madaris", for the owner, admins and branch admins (own branch only):

- An admission list per darja and Hijri year, naming who lacks a B-form, date of birth, photo (boys, in the darjas that need one) or registration number. Printable, and as a spreadsheet.
- Wifaq roll numbers and results typed on screen or uploaded from that spreadsheet. A save or upload with one bad row saves nothing.
- Publish and hide per darja. A published result shows to the student, the parent and on the website lookup, and is locked.
- A results sheet for a darja and a result card for one student, both marked "not a Wifaq certificate".

The darja rules are in `config/madrasa.php` (`wifaq_levels`), taken from Wifaq's 1447 admission guide. The order of columns on the list is our guess: we have not seen Wifaq's own screens. The app does not log in to Wifaq or keep its password.

Checked on 24 December 2026:

- Tests: 721 on SQLite, 719 passed, 2 skipped. The 8 Wifaq tests also passed on MySQL 8.0 (`darearqam_test`), where the migration was undone and run again. The database was emptied afterwards.
- Type check, the build, and lint and code style of the new files pass. PHPStan finds nothing in the new classes.
- In a browser on a throwaway database: adding students, saving (including a refused duplicate roll number) and publishing at 1280px; the results view at 375px; the list, printed list and result card in Urdu; the website lookup in Urdu; the parent's page.

Not checked: upload, download, remove and hide through the screens (tests only); the student's own pages in a browser; a branch admin in the browser; Arabic screens; a real phone; real Wifaq numbers or results.

**6c, bank details and Raast QR: built 24 December 2026.** Under Maliyat, "Fee setup", the panel "Where parents pay":

- One account for the whole madrasa, and one for any branch that has its own. A branch's challans print its account, the others print the madrasa's. The two are never mixed.
- Only the owner or an admin adds, changes or removes one, and gives their password again (10 tries a minute). Each change is kept in the finance history with the old and new details. Branch admins and accountants can only look.
- Bank, account title, account number, IBAN (its check digits are verified), Raast ID and the QR image from the bank. The image is saved again as a new PNG, and old images are kept.
- Printed on the parent copy of a challan while something is owed, not on paid or cancelled ones. Parents and students see the same on their fee screens, with copy buttons and the QR to save.
- The app does not make or check the QR code and takes no money. The office records a payment as before.

Checked on 24 December 2026:

- Tests: 770 on SQLite, 762 passed, 8 skipped, none failed. After a later change to the challan layout, the 73 finance tests passed again. The 7 new tests also passed on MySQL 8.0 (`darearqam_test`), where the migration was undone and run again. The database was emptied afterwards.
- Type check, the build, and lint and code style of the changed files pass. PHPStan finds nothing in the new classes or the challan printer.
- In a browser on a throwaway database: adding an account with a QR image, including a refused mistyped IBAN; a challan in Urdu with a note and an unpaid earlier month, whose two copies came to 886px against about 1,047px of A4 page; the parent's and student's fee pages at 375px.

Not checked: a real bank QR scanned from a printed challan; a real print or PDF; changing or removing an account, and a branch's own account, through the screens (tests only); a branch admin or accountant in the browser; Arabic screens; a real phone.

The 6c migration adds one table, `payment_accounts`. Before it ran on `darearqam_db`, its backup was restored into `darearqam_test` (116 tables and 162 rows, same checksums) and the migration was rehearsed on that copy. On both, one empty table was added and only the migration log changed. Afterwards 132 pages were loaded as each of the five local accounts and as a visitor: no server errors, and no record changed. The local database has no fee challan yet, so none was printed there. The test database was emptied.

The copy buttons show only on an `https` address (or `localhost`), because browsers allow copying nowhere else.

**6b, the send-on-WhatsApp buttons: built 24 December 2026.** Only this part of 6b; phone install and push notifications are not built.

- Maliyat, "Fees still owed": a WhatsApp button on each student with a usable parent number. The message names the madrasa, the student and the amount owed.
- Hazri, "Attendance": "Tell parents" lists the absent and late students of the saved roll call, each with a button, on the desktop and phone layouts. The message names the madrasa, student, date and session.
- The button opens WhatsApp with the message written, in the language the office is using. A person presses send. The app sends nothing and keeps no record of it.
- The number is a guardian's WhatsApp number, else their phone, never the student's own. Landlines and unclear entries get no button.
- The "may receive alerts" ticks are for automatic alerts, so these buttons do not look at them.

Checked on 24 December 2026:

- Tests: 786 on SQLite, 778 passed, 8 skipped, none failed; the run reported one warning with no details. The 16 new tests cover how numbers are read, that only the absent and late carry one, that a branch sees only its own and another madrasa none, and that staff, parents and students are refused both screens.
- Type check and the build pass, as do lint and code style of the new files. The two attendance pages and the attendance service were already unformatted and were left that way.
- In a browser on a throwaway database: both screens in Urdu at phone width and at 1280px, with the message and number behind each button.

Not checked: opening a button in real WhatsApp (none was pressed), a real phone, the English and Arabic screens, a branch admin or accountant in the browser, MySQL (no database change).

**The rest of Phase 6** waits. Suggested order: phone install and push; then automatic WhatsApp and recorded payments once there is a public server and the outside accounts. Decisions AA to FF are in its section 8.

Do not turn on the existing attendance alerts for more than one madrasa: one WhatsApp number serves all, the message names no madrasa, and "sent" only means Meta accepted it.

### Before real data goes on a public server

Built on 26 December 2026: tests on MySQL, security headers, a check of the server's own state and a full guide ([DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md)).

Still needed: a server with HTTPS set up from that guide, two-factor switched on by owners and admins (it exists at `/settings/two-factor`), daily backups with a tested restore, and a message to a person when something breaks.

## 5. Tenant and Madrasa (approved and applied in Phase 2)

**Before Phase 2.** `tenants` is the real madrasa: 77 tables carry `tenant_id`, and memberships, branding and settings hang from it. `madrasas` (name, slug, active) is used only as a required parent of `branches`, and nothing creates rows in it.

**Design.** `tenants` is the only madrasa record. The screen word stays "Madrasa". A branch belongs to a tenant. A user's branch is stored on their membership (`tenant_user`), because one account can belong to several madrasas but `users.branch_id` holds only one.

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
| B | Approve the Tenant design in section 5? | **Approved** 23 December 2026 | Done |
| C | Grade names, pass marks, and whether position is per class or section? | **Approved** 22 December 2026: each madrasa sets its own under Exams, Result rules | Done |
| D | Is an accountant for the whole madrasa or one branch? | **Applied in Phase 0:** whole madrasa unless a branch is set. Say if you want it otherwise | Done |
| E | Does "no branch" mean shared or unassigned? | **Unassigned:** owner and admin only. Approved 23 December 2026 | Done |
| F | Hide or build courses, resources, points? | **Hide.** Approved 23 December 2026 | Done |
| G | Which phase gets public admission applications? | **Built in Phase 3** | Done |
| H | Is the app live with real data anywhere? | Tell us | Now |
| I | May a throwaway MySQL database be created in Laragon for testing? | **Yes.** `darearqam_test` was created on 23 December 2026. Tests use it; `darearqam_db` is not touched | Done |
| J | Should a student who failed still get a grade and a position? | **Keep as it is:** they get both. Decided 23 December 2026 | Done |
| K | Which name and logo should the shared sign-in pages show? | A name for the software itself, not one madrasa | Before other madrasas join |
| L | What happens when a trial or plan ends? | **7 days of warnings, then read-only.** Decided 23 December 2026 | Done |
| M | How does a new madrasa join? | **Public form, the platform owner approves.** Decided 23 December 2026 | Done |
| O | Must every admitted student have an email address? | **No, it is optional.** With an email the student gets a login; it can be added later by editing the student. Decided 23 December 2026 | Done |
| P | Who may give a concession, cancel a bill or reverse a payment? | **The owner and admins, and a branch admin in their own branch.** The accountant makes bills and takes payments. Decided 23 December 2026 | Done |
| Q | What happens to zakat until the mufti answers? | **It is received into its own fund with receipts; spending from it stays locked.** Decided 23 December 2026 | Done |
| R | Are salaries cut for absence automatically? | **No.** The office types additions and deductions. Built that way | Done |
| S | Should wajib sadaqat stay locked for spending, like zakat? | Yes, until the mufti answers question 4. Built that way | Before spending from it |
| T | May the accountant add salary additions and deductions? | No: owner or admin, as for concessions. Built that way | Any time |
| U | Remove the older "Fee vouchers" and "Fee receipts" menu pages? | Yes: the challan and receipt screens replace them | Any time |
| V | Should old "monthly fee" values on students become concessions, or be dropped? | Look at the values first | Before the first real challans |
| W | Who records hostel and library work? | **Owner, admins, branch admins, and staff named as warden or librarian.** Decided 23 December 2026 | Done |
| X | Which daily hostel work? | **Night roll call only.** No going-out passes or visitors register for now. Decided 23 December 2026 | Done |
| Y | How are hostel charges billed? | **On the monthly challan, residents only.** Decided 23 December 2026 | Done |
| Z | Fines for late books? | **None; an overdue list.** Decided 23 December 2026 | Done |
| GG | Who may change the bank account and QR on challans? | **The owner and admins,** with their password again. Decided 24 December 2026 | Done |
| HH | One account, or one per branch? | **A branch may have its own;** the others use the madrasa's. Decided 24 December 2026 | Done |
| II | Do parents and students see the details on screen too? | **Yes,** while something is owed. Decided 24 December 2026 | Done |
| JJ | How are plan payments recorded? | **By hand:** amount, date, method, reference, note. A new end date can be typed in the same form; it never moves by itself. A wrong payment is cancelled with a reason, not deleted. Decided 25 December 2026 | Done |
| KK | One shared database, or one for each madrasa? | **One for each, built and switched off; one sign-in for all.** Real data moves only after a separate approval, with a public server and tested backups. Decided 26 December 2026 | Moving waits for the server |
| LL | May a student's own profile photo go on the ID card? | **Yes: the newest photo is on the card,** whether the student or the office put it up. Decided 27 December 2026. To set aside a wrong photo, the office uploads another one in the student's form | Done |
| N | Where is each madrasa's website? | **`/m/name` on one domain;** subdomains may come later. Decided 23 December 2026 | Done |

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
9. May the madrasa charge extra when a fee is paid late?
10. May one fund lend to another for a time, for example atiyat to salaries when fees are late?

## 8. Log

| Date | Work |
|---|---|
| 22 December 2026 | Baseline, gap check, module matrix and this plan. No application code changed |
| 22 December 2026 | Plan approved. Phase 0 done |
| 22 December 2026 | Phase 1 done: exams, date sheet, marks, results, result cards |
| 23 December 2026 | Remaining Phase 1 screens checked in a browser; small layout and Urdu fixes |
| 23 December 2026 | Phase 2 done: branches, menu, timetable, homework, leave, messages, remarks, class diary, parent pages |
| 23 December 2026 | Existing parent and student logins can be linked from the student profile |
| 23 December 2026 | Phase 3 done: approval, plans, trial, limits, platform area, own website per madrasa, online admission |
| 23 December 2026 | Local database found rebuilt with the Phase 3 migrations; pages checked on MySQL. The shorter admission form (`455ba73`) makes a student email compulsory. Tests: 630, 628 passed, 2 skipped |
| 23 December 2026 | Student email made optional on the admission form. The window with the login link now also appears on phones. Tests: 631, 629 passed, 2 skipped |
| 23 December 2026 | Phase 4 planned: ten faults found in the fee module, eight steps proposed. Nothing built yet |
| 23 December 2026 | Phase 4 approved: build every part, report once at the end. Decisions P, Q and I made |
| 23 December 2026 | Phase 4 done: fee faults fixed, fee setup and concessions, monthly challans, fees still owed, expenses, salaries, donations, cash book. Tests: 698, 696 passed, 2 skipped |
| 23 December 2026 | Local database backed up, the backup test-restored, then the six Phase 4 migrations applied |
| 23 December 2026 | Phase 5 approved and done: hostels, night roll call, hostel fees, library, own room and books. Tests: 713, 711 passed, 2 skipped |
| 24 December 2026 | Phase 5 screens checked in a browser; borrower label and library menu highlight fixed. The two migrations still wait for approval |
| 24 December 2026 | Phase 5 migrations run on `darearqam_db` after a backup; pages loaded for every account with no server errors |
| 24 December 2026 | Phase 6 proposal written: WhatsApp, fee payments, Wifaq, phone app. Nothing built |
| 24 December 2026 | Step 6a approved and built: Wifaq lists, numbers, results, publishing, printed sheets. Tests: 721, 719 passed, 2 skipped |
| 24 December 2026 | 6a migration run on `darearqam_db` after a backup; pages loaded for every account with no server errors |
| 24 December 2026 | Step 6c approved and built: bank details and Raast QR on challans and family fee pages. Tests: 770, 762 passed, 8 skipped |
| 24 December 2026 | 6c migration run on `darearqam_db` after a backup; pages loaded for every account with no server errors |
| 24 December 2026 | Send-on-WhatsApp buttons from step 6b built: fee reminders and absent or late students. No database change. Tests: 786, 778 passed, 8 skipped |
| 24 December 2026 | Attendance page and phone roll call put into Urdu and Arabic, with the two server messages; the report buttons no longer overlap the student box. The downloaded CSV is still in English. Looked at on a throwaway database in all three languages. Tests: 786, 778 passed, 8 skipped |
| 24 December 2026 | Every office, teacher, student and parent screen put into Urdu and Arabic, with server messages, form errors, dates and stored status words. Arabic gaps filled. New test fails if a word is added without both. Printed ID cards, downloaded CSVs, parent SMS/WhatsApp alert text and the syllabus reminder stay in English. Wording not yet reviewed by a native reader. Tests: 794, 786 passed, 8 skipped |
| 24 December 2026 | Removed the four notification switches from the profile page at the owner's request: they only saved a setting in the browser that nothing read. No database change |
| 24 December 2026 | Named the mistakes and prompts boxes on both Hifz entry forms (teacher page and student profile); they showed only "0". No database change. Still unnamed on the student profile form: the quality box and the para-completed checkbox |
| 24 December 2026 | Every field on the student profile Hifz tab now has a visible name (both forms); the daily-log form is no longer forced right-to-left. Seen in Arabic and English. Tests: 794, 786 passed, 8 skipped. Still wrong there: neither form shows why a save was refused |
| 24 December 2026 | Both forms on the student profile Hifz tab now say why a save was refused (beside the field and in a summary), in three languages. A line number above the madrasa's lines per page gave a bare 422 page; it is now a message, with the same refusal. Tests: 796, 788 passed, 8 skipped. The teacher's Hifz page was not changed |
| 24 December 2026 | The teacher's daily Hifz page now says why a save was refused, beside the box and in a summary, and no longer jumps to the top after saving. Same plain messages as the student profile; the server's line-limit refusal is a message there too. Checked in Arabic at phone width. Tests: 797 |
| 24 December 2026 | Admission module completed: office applications, form builder, paper checks, tests, interviews, first challan, messages, tracking, overview and reports. Three migrations, applied to `darearqam_db` after a backup that was restored and rehearsed on a copy. See [the implementation report](../ADMISSION_MODULE_IMPLEMENTATION_REPORT.md). Tests: 838, 830 passed, 8 skipped |
| 24 December 2026 | Miqdar-e-Khawandagi built: syllabus builder with versions, daily teaching log, planner, planned against actual, thirteen reports, alerts, in three languages. One migration, run on `darearqam_db` after a backup; old data unchanged and pages loaded with no server errors. Seen on a throwaway database. Tests: 1003, 995 passed, 8 skipped. See [the implementation report](../MIQDAR_KHAWANDAGI_IMPLEMENTATION_REPORT.md) |
| 25 December 2026 | The four dashboards compared with the owner's list. Added: registrations by month, largest madrasas, madrasas close to their student limit, madrasas by plan and branch counts on the platform overview; the child's weekly timetable on the parent page; exams on the teacher dashboard. Fixed: a teacher with a branch did not see an assigned class without students; "64 / 200" turned around in Urdu on the student bars. No database change. Not built that day: a database per madrasa (KK). Tests: 1,099, 1,091 passed, 8 skipped, run in three groups of files, because `menuOf()` is defined in two test files and `--shard` stops on it. Seen in a browser on a throwaway SQLite database: platform overview, madrasa list, parent and teacher pages, in English and Urdu. Not checked: Arabic, light mode, MySQL, a real phone, the admin and student dashboards |
| 25 December 2026 | Plan payments built: one new table, a form on the madrasa page, a page with all payments, cancelling with a reason, three languages. The same form sent twice is one payment. Tests: 1,126, 1,118 passed, 8 skipped, in three groups; 75 frontend tests passed. The migration ran up, down and up again on a throwaway SQLite database, not on MySQL. Seen in a browser in English at 1280px and in Urdu at 375px. Not checked: Arabic, light mode, MySQL, a real phone |
| 25 December 2026 | Demo super admin login added (`DemoSuperAdminSeeder`, also called by `DemoAccountsSeeder`); refused unless `APP_ENV` is `local` or `testing`. Seeded on `darearqam_db`; the other four users did not change. 4 new tests passed |
| 25 December 2026 | Academic session form (add and edit) redesigned: a live summary beside the fields (state, timeline, length, admissions), Hijri dates under every date, wrong dates explained while typing, one choice of current, open or inactive, Save always in view, a question before unsaved changes are lost. Fixed: the hint under the code was wrong when editing. The form of a closed session now leads to its page. No database change. Tests: 1,133, 1,125 passed, 8 skipped; 82 frontend tests passed. Two upload tests (`StudentProfileTest`) failed only while the three groups ran side by side, because they share one fake storage folder; that group passed on its own. Seen in a browser in English, Urdu and Arabic, dark and light, from 375px to 1900px. Not checked: a real phone, a screen reader |
| 25 December 2026 | Class, section and subject forms (add and edit) got the design of the session form, from shared parts (`useDraft`, `FormBody`, `Outlook`, `Choices`, `ClassPicker`; the session form uses them too): a live summary, status and compulsory/optional as cards with a line each, fields that cannot change are locked with the reason, wrong seats, a taken section name and passing marks above the total are said while typing, Save always in view, a question before unsaved changes are lost. Fixed: an older class that knows its session only by name could not be saved once it had students; the class form got 0 students and 0 sections; the section form left the class open although enrollments or attendance kept it fixed. The rules on the server did not change otherwise. No database change. Tests: 1,139, 1,131 passed, 8 skipped, in four groups with a `TEST_TOKEN` each, so that they no longer share a fake storage folder; 82 frontend tests passed. Seen in a browser on a throwaway SQLite database: English, Urdu and Arabic, 375px to 1440px, with real saves and refusals. Not checked: MySQL saves, a real phone, a screen reader, a native reader of the new Urdu and Arabic wording |
| 25 December 2026 | Student profile (`/student/profile`) rebuilt in three views: My details (class, admission, personal details, classes so far, guardians), ID card, Login account. The student can add, move, zoom, replace and remove a profile photo; a large phone photo is made smaller in the browser, and the server saves a clean JPG without the place where it was taken. Fixed: a refused photo gave no message; the downloaded PDF card lost Urdu names, so it is now the same card as the office's, as a picture or through print; long admission numbers were cut on every card; a student with an archived record got a server error; after a new email no confirmation link was sent (all accounts). Urdu labels no longer press on their fields in forms that use the shared `Field`. No database change. Tests: 1,170, 1,162 passed, 8 skipped, in three groups; 89 frontend tests passed. Seen in a browser on a throwaway SQLite database: English, Urdu and Arabic, dark and light, 375px to 1280px, with a real upload, removal and save. Not checked: the message for a broken file in the browser (the server's refusals are tested), a real print, MySQL saves, a real phone, a native reader of the new Urdu and Arabic wording |
| 25 December 2026 | Student list (`/admin/students`): a photo uploaded in the student portal is now shown beside the name, else the office's photo, else initials; the ID card still uses the office's photo only. The records were redesigned in one card (`components/students/student-records.tsx`): filters inside it, columns that sort by name, number and admission date, a class column in place of class headings, select all, a bar for promotion, and login and archive actions in one menu per row that ask in the page first. The phone list shows photos and the real status. Fixed: a student whose class was not among the class cards was left out of the list; the arrows between pages did nothing in Urdu and Arabic; the "Dropped" filter was refused; a new class kept a section of the old one and showed nobody. The edit form inside the table was removed, because nothing opened it. No database change. Tests: 1,180, 1,172 passed, 8 skipped, in seven groups; `StudentIdCardTest` failed once while groups shared one fake storage folder and passed on its own; 94 frontend tests passed. The whole suite cannot run in one go: `menuOf()` is declared in both `MenuLinksTest` and `OwnPagesTest`. Seen in a browser on a throwaway database, in English and Urdu, light and dark, 375px to 1600px, as owner and accountant. Not checked: Arabic in a browser, a real phone, a screen reader |
| 25 December 2026 | Office student profile (`/admin/students/{student}`) rebuilt as one page for phone, tablet and desktop: a header with photo, status and place, and eleven tabs (Overview, Details, Academic, Attendance, Fees, Results, Hifz, Homework, Documents, Logins, Activity), each with its own address (`?tab=`). The data comes from `App\Services\StudentProfile`, which loads only the open tab. New: a list of what needs attention, a month calendar with corrections, class change with its history, fee totals with payment, a map of the thirty paras, received and missing papers, one parent's login switched off without the others, a question before every removal. Fixed: 0 was shown as a dash; attendance counted only the last 100 records and the fee balance only the last 100 bills; the Hifz teacher had to be typed as a user number; the class-change button said "Apply filters"; the phone page had no fees, results, Hifz, homework or documents and called every status except active "Inactive"; guardians were sent to the browser with every field; draft results had no mark; a second Sabaq or Sabqi on one day replaces the first, and the form now says so. Removed: `MobileStudentProfile.tsx`, the old phone page. No database change. Tests: 1,190, 1,182 passed, 8 skipped, in five groups with a `TEST_TOKEN` each; 94 frontend tests passed. Seen in a browser on a throwaway SQLite database as the owner: all tabs in English and Urdu at 375, 768 and 1366px, light and dark in English; payment, class change, lesson, document upload and removal, and login link, disable and enable were done there. Not checked: Arabic in a browser, the page on `darearqam_db` (MySQL), a real phone, a screen reader |
| 25 December 2026 | Admission overview (`/admin/admissions`) rebuilt: session banner (open or closed, last day, days left), four totals, the eight steps of an application, a to-do list, the next tests and interviews, latest applications, applications by day or month, and a comparison by department, session or branch. The filter bar is shared with Admission reports. Every admin page's breadcrumb now has a Back button that goes one step up, its group name is a link to the group's first page, and it also shows on a phone. Fixed: "All applications" counted 71 but opened a list of 74 with drafts in it; "Papers to check", "Tests today", late results and "to be confirmed" opened lists that did not match their numbers (the counts and the lists now share `AdmissionFigures::only()`); the charts ignored the chosen dates. No database change. Tests: 1,194, 1,186 passed, 8 skipped, in six groups with a `TEST_TOKEN` each; after the last wording edits the admission and translation tests were run again (147 passed); 102 frontend tests passed. Seen in a browser on a throwaway SQLite database as the owner: English, Urdu and Arabic, at 375, 768, 1280 and 1440px, light and dark in English; and on the local site with its own records, signed in as the demo owner, reading only. Not checked: other roles in a browser, a real phone, a screen reader |
| 25 December 2026 | Academic management made simpler. The session form begins with the Islamic year: the madrasa year (Shawwal to Shaban), the calendar year (Muharram to Dhul Hijja) or own dates; one press on a year fills the dates and the name, days can be corrected in Hijri or English, admissions are all the time, in the first month or on certain days. Only the English dates are stored; the Hijri ones are worked out in the browser (Umm al-Qura, with the madrasa's own moon correction from the prayer settings). The session list shows the current session with its progress, and a checklist of what is still missing before lessons (`App\Services\Academics\SessionSetup`), also on the page of a session. The eleven academic tabs are now five groups in two rows, with Timetable and Term targets among them; Admission settings are under Students. Classes, sections, subjects: one menu per row, fewer filters at first, empty pages say what to do next. Departments are cards. The timetable is a table of the week on wide screens, and a free place opens the form with its day and time. Term targets rebuilt on the shared parts. Fixed: the status of a session changed at midnight in London, not in the madrasa; a target whose book has no teacher was counted nowhere and shown nowhere, so it could not be corrected; Term targets had an Urdu title in every language and called a waiting teacher "New"; after saving a form the next page opened halfway down. No database change. Tests: 1,204, 1,196 passed, 8 skipped, in six groups; 113 frontend tests passed. Seen in a browser on a throwaway SQLite database as the owner and as a teacher, in English, Urdu and Arabic, light and dark, at 375, 768 and 1440px, with real saves and a refusal; and on the local site, reading only. Not checked: MySQL saves, printing of Term targets, a branch admin in a browser, a real phone, a screen reader, a native reader of the new Urdu and Arabic wording |
| 25 December 2026 | Setting up classes made one step. The class form (`/admin/classes/create` and edit) now holds the class, new sections and new subjects with their teachers, saved together or not at all (`App\Services\Academics\ClassParts`); the kind of study follows the department. Section and subject forms: everyday fields first, the rest under "More options", taken names said while typing, letters and subjects suggested, "Save and add another", new sections go to the end of the class. The teachers page opens with a board by class (`components/academics/teacher-board.tsx`): every role, who has it, what is open; a choice is saved at once, and a lost connection says so. It replaces the list of open roles and the "Assign a teacher" pop-up; workload and history are unchanged. The list "They open it because of their role" on the class form is replaced by the teachers beside sections and subjects. A subject still has one teacher: classes with different teachers for it need the subject once each. No database change. Tests: 1,230, 1,222 passed, 8 skipped, in five groups with a `TEST_TOKEN` each; after the last screen changes the academic and wording tests (156) and the 113 frontend tests passed again. Seen in a browser on a throwaway SQLite database: 16 academic pages at 375, 768 and 1440px in Urdu without sideways scrolling, the class form and the board also in English and in light mode. Not checked: Arabic on screen, MySQL, a real phone |
| 26 December 2026 | Super Admin platform audited against the owner's ten-phase task: what works, nine defects, the design for separate databases, and an order of work. No application code or database change. See [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md). It reopens decision KK |
| 26 December 2026 | Super Admin platform, steps 1 and 2: defects 1 and 3 to 7 repaired, the false two-factor wording removed, and a madrasa can be registered, edited, deleted and restored by a super admin; all platform pages share one frame. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 9. One new migration, five empty columns on `tenants`: run, undone and run again on the empty MySQL 8.0 database `darearqam_test` with three madrasas in it (old values unchanged, a second use of a registration number refused), which was emptied afterwards. Tests: 1,318, 1,310 passed, 8 skipped, in seven groups; 114 frontend tests, types, lint and build passed; PHPStan 359 older errors, none new. Seen in a browser on a throwaway SQLite database as a super admin: registering with refusals, editing, logo, deleting and restoring; the owner of a deleted madrasa sees a notice and is refused on `/platform`. No sideways overflow on the platform pages in English, Urdu (360 to 1280px) and Arabic (360, 768 and 1280px). Not checked: real email sending, the new screens on MySQL, a real phone, a screen reader, a native reader of the new Urdu and Arabic wording |
| 26 December 2026 | The platform migration run on `darearqam_db` and `public/build` rebuilt, with the owner's approval. The backup (`darearqam_db-before-platform-20261226-002815.sql`) was first restored into `darearqam_test`: 140 tables and 573 rows, same checksums; the migration was rehearsed there and that database emptied. On `darearqam_db` only `tenants` (five empty columns) and the migration log changed; the old values of the madrasa are the same. Afterwards the platform pages were loaded as the super admin, 102 admin pages as the madrasa admin and the first page of all six accounts, reading only: no server errors, and only the super admin gets into `/platform`. The new platform screens were not seen in a browser on the local site |
| 26 December 2026 | Super Admin platform, step 3: plan history, yearly prices, limits for staff logins and active branches besides students, renew, change, cancel and take back. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 10. `StudentLimit` became `PlanLimits`. One new migration, a table and five columns: run, undone and run again on the empty MySQL 8.0 database `darearqam_test` with four madrasas in it (old values unchanged, one history line for each opened madrasa, a repeated renewal refused), which was emptied afterwards. Tests: 1,348, 1,340 passed, 8 skipped, in eight groups; after the last wording changes the 154 affected ones again, all passed; 117 frontend tests, types, lint and build passed; PHPStan 359 older errors, none new. Seen in a browser on a throwaway SQLite database: renew, change, cancel, take back, a plan with yearly price and limits, registering on a yearly plan, the owner's notice, and a second branch refused. No sideways overflow on the platform pages in English (360, 768, 1024 and 1280px), Urdu (360, 768 and 1280px) and Arabic (375, 390 and 1280px). Not checked: real email sending, the new screens on MySQL, a real phone, a screen reader, a native reader of the new Urdu and Arabic wording |
| 26 December 2026 | The migration of step 3 run on `darearqam_db` and `public/build` replaced, with the owner's approval. Backup first (`storage/app/private/backups/darearqam_db-before-subscriptions-20261226-020542.sql`): restored into `darearqam_test`, all 140 tables identical, the migration rehearsed there, and the copy emptied. Afterwards: old values of the madrasa unchanged, one history line for it, no new limit or price set |
| 26 December 2026 | Super Admin platform, step 4: invoices to madrasas, payments a madrasa sends and the super admin checks, refunds, and the accounts madrasas pay into. The madrasa's owner gets a page "Plan and payments" (`/admin/plan`), also when the plan has ended. Everything is written down by hand; no gateway. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 11. One new migration, three tables and nine columns on `plan_payments`: run, undone and run again on the empty MySQL 8.0 database `darearqam_test` with two payments in it (old values unchanged, both still confirmed), the whole flow run there, and the database emptied afterwards. Tests: 1,418, 1,410 passed, 8 skipped, in eight groups; after small type fixes the 81 affected ones again, all passed; 117 frontend tests, types, lint and build passed; PHPStan 359 older errors, none new. Seen in a browser on a throwaway SQLite database: account, invoice, a payment sent with a number and one with a receipt, confirmed with a new last day, refused, part of it refunded, and the printed invoice; also in Urdu and at phone width. No real email was sent |
| 26 December 2026 | The migration of step 4 run on `darearqam_db` and `public/build` replaced, with the owner's approval. Backup first (`storage/app/private/backups/darearqam_db-before-plan-invoices-20261226-031102.sql`): restored into `darearqam_test`, all 141 tables identical, the migration rehearsed there, and the copy emptied. Afterwards: 144 tables, the three new ones empty, old values of the madrasa and its plan history unchanged (there were no plan payments yet). The live pages were loaded as each of the six accounts, reading only: no server error, and only the super admin reaches the platform |
| 26 December 2026 | Super Admin platform, step 5: billing and support staff with their own rights, two-factor sign-in for every account (needed by that staff, a reminder for the owner), money figures on the overview, money reports with a CSV file, and a page with everything the platform's people did. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 12. One new migration, four empty columns on `users`: run, undone and run again on the empty MySQL 8.0 database `darearqam_test` with three accounts in it (old values unchanged), staff, figures and search tried there, and the database emptied afterwards. Tests: 1,473, 1,467 passed, 6 skipped, in eight groups; 117 frontend tests, types, lint and build passed; PHPStan 359 older errors, none new. Seen in a browser on a throwaway SQLite database: setting up two-factor sign-in with a wrong and a right code, signing in with a code and with a recovery code, adding a person, changing the role, resetting and removing; the pages of the owner, of billing and of support; reports and activity; in English, Urdu and Arabic, in dark mode and at phone width. That showed a mistake no test had found: the list of what was done left out the old and new values; repaired, with a test. The new code was also loaded on a database without the new columns: the older pages still opened. No real phone app was used for the codes, and no real email was sent |
| 26 December 2026 | The migration of step 5 run on `darearqam_db` and `public/build` replaced, with the owner's approval. Backup first (`storage/app/private/backups/darearqam_db-before-platform-staff-20261226-042426.sql`): restored into `darearqam_test`, all 144 tables identical, the migration rehearsed there, and the copy emptied. Afterwards: 144 tables, the same six accounts with their old values, nobody with a new role or two-factor sign-in, and still one super admin. The live pages were loaded as each of the six accounts, reading only: no server error, and only the super admin reaches the platform |
| 26 December 2026 | Super Admin platform, step 6: every madrasa can have an address of its own, `name.yourdomain` or a domain it owns, with its own website and sign-in. **Switched off** until `PLATFORM_DOMAIN` is set on the server; then an unknown host name gets "not found", only the people of a madrasa can sign in at its address, and `/platform` is only at the main address. A new page `/platform/domains` proves a domain with a DNS record. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 13, and for the server in [DOMAINS.md](DOMAINS.md). One new migration, one new table: run, undone and run again on the empty MySQL 8.0 database `darearqam_test`, which was emptied afterwards. Tests: 1,527, 1,521 passed, 6 skipped, none failed; 117 frontend tests passed; no new static analysis messages. In a browser on a throwaway site: sign-in at own addresses, a login of another madrasa refused, a domain added, checked against real DNS (no record: said so) and made the main address, in English, Arabic, and Urdu at 375 px without sideways scroll. **Not tried:** a real domain, a wildcard certificate, or a DNS record that is really there. |
| 26 December 2026 | The migration of step 6 run on `darearqam_db` and `public/build` replaced, with the owner's approval. Backup first (`storage/app/private/backups/darearqam_db-before-tenant-domains-20261226-051625.sql`): restored into `darearqam_test`, all 144 tables identical, the migration rehearsed there, and the copy emptied. Afterwards: 145 tables, the new one empty, and no old table changed except the migration log. `PLATFORM_DOMAIN` is still empty, so own addresses are off. The live pages were loaded as each of the six accounts, reading only: no server error, and only the super admin reaches the platform |
| 26 December 2026 | Super Admin platform, step 7, first half: a database for each madrasa, with one sign-in for all. **Switched off** (`MADRASA_OWN_DATABASES`), and no madrasa has moved. Four commands copy, compare, switch, go back, update and check. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 14, and for the server in [SEPARATE_DATABASES.md](SEPARATE_DATABASES.md). Tests: 1,552, 1,546 passed, 6 skipped, none failed; 117 frontend tests passed; static analysis at 359 messages, as before. The suite also ran as if every madrasa had its own database, and on the tables as they are today, without the migration. Rehearsed on a restored backup in throwaway MySQL databases, which were removed afterwards. In a browser on a throwaway site: the list, the madrasa's page with "Try again", and the owner's waiting card, in English, and in Urdu at 375 px without sideways scroll. **Not built:** permanent deletion (second half of step 7). **Not tried:** a MySQL account with only the rights in the guide, and a real server. |
| 26 December 2026 | The migration of step 7 run on `darearqam_db` and `public/build` replaced, with the owner's approval. Backup first (`storage/app/private/backups/darearqam_db-before-madrasa-databases-20261226-065134.sql`): restored into `darearqam_test`, all 145 tables identical, the migration run, undone and run again there, and the copy emptied. Afterwards: 146 tables, the new one empty, every old value of the madrasa the same, and no other old table changed except the migration log. `MADRASA_OWN_DATABASES` is still off and no other database was made. The live pages were loaded as each of the six accounts, reading only: no server error, and only the super admin reaches the platform |
| 26 December 2026 | Super Admin platform, step 7, second half: the platform's owner can erase a madrasa for good, at least 90 days after it was deleted, with a reason, its name typed and the password again. A last backup is made, read back and compared first; payments and the history stay; `madrasa:bring-back` puts it back. **No madrasa was erased, and there is no new migration.** Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 15, and [ERASING_A_MADRASA.md](ERASING_A_MADRASA.md). Tests: 1,566, 1,560 passed, 6 skipped, none failed; 117 frontend tests passed; static analysis at 359 messages, as before. Rehearsed on a restored backup in throwaway MySQL databases, which were removed afterwards, and looked at in a browser on a throwaway site in English and Urdu. |
| 26 December 2026 | `public/build` on the local site replaced for step 7, second half, with the owner's approval: 450 files, the same as the tested build. No migration and no change in `darearqam_db`. The live pages were loaded as each of the six accounts, reading only: no server error, only the super admin reaches the platform, and all 142 compared tables (without sessions, cache and queue) were the same before and after |
| 26 December 2026 | Super Admin platform: the whole area measured at five screen widths, every button pressed and every link followed, and what was wrong repaired: all lists filter while you type, waiting pages and figures update by themselves, demo requests can be filtered and searched, and labels, names and small links fit on a phone. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 16. No migration. Tests: 1,567, 1,561 passed, 6 skipped, none failed; 117 frontend tests passed; static analysis at 359 messages, as before. In a browser on a throwaway site, in English and Urdu: 20 pages without sideways scrolling, an erasing seen to finish without a reload, and the owner's waiting page opening the madrasa by itself. |
| 26 December 2026 | `public/build` on the local site replaced for section 16, with the owner's approval: 451 files, the same as the tested build. No migration and no change in `darearqam_db`. The live pages were loaded as each of the six accounts, reading only: no server error, only the super admin reaches the platform, and all 142 compared tables (without sessions, cache and queue) were the same before and after |
| 26 December 2026 | Super Admin platform, step 8: a madrasa can pay an invoice online with Safepay, JazzCash or Easypaisa. **All three are off** until the owner's own keys are entered and a test payment came through. This server asks the gateway, and only that answer counts; a confirmed payment counts at once and moves the plan's last day to the end of the invoice's period, as the owner chose. Keys are encrypted. What to do is in [ONLINE_PAYMENTS.md](ONLINE_PAYMENTS.md), details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 17. One new migration, two tables: run, undone and run again on MySQL 8.0 in `darearqam_test` with a restored backup, no old table changed, eight confirmations at once gave one payment, and the database emptied afterwards. The code also works on a server where the migration has not run yet. Tests: 1,609 tests, 1,603 passed, 6 skipped, 0 failed; 117 frontend tests, types, lint and build passed; static analysis at 359 messages, as before. Seen in a browser on a throwaway site, in English and Urdu, against a stand-in on the same computer. **No real gateway was called**, and JazzCash and Easypaisa were written from public programs, not from their own guides |
| 26 December 2026 | The migration of step 8 run on `darearqam_db` and `public/build` replaced, with the owner's approval. Backup first (`storage/app/private/backups/darearqam_db-before-online-payments-20261226-093828.sql`): restored into `darearqam_test`, all 146 tables identical, the migration run, undone and run again there, and the copy emptied. Afterwards: 148 tables, the two new ones empty, and no old table changed except the migration log. 454 page files, the same as the tested build. The live pages were loaded as each of the six accounts, reading only: no server error, only the super admin reaches the platform, all three gateways off and without keys, and madrasas are offered none |
| 26 December 2026 | Ready for a public server, part 1. GitHub's tests, which had never run, are repaired and also run on MySQL; the site answers only at its own addresses, sends security headers, says in the reader's language why something was refused, and checks its own server (`/platform/server`, `php artisan server:check`). Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 18; the guide is [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md). No migration. Tests: 1,650, 1,644 passed, 6 skipped, none failed, in a fresh copy split up as on GitHub. On MySQL 8.0, in the empty database `darearqam_test`, every test file ran: no failure is left, and the tests that need SQLite are skipped there. 117 frontend tests, types, lint, format and build passed; static analysis has no new message (359 older ones are listed). The steps of the guide were done in a throwaway copy with production settings, without developer packages, on SQLite and without a real web server, https or proxy. About 250 pages were opened in a browser on a throwaway site as guest and in five roles: nothing of the site was refused by the new policy. **Not done:** a run on GitHub, a real server, and `public/build` on the local site, which waits for the owner's approval |
| 26 December 2026 | `darearqam_db` on the local computer was emptied and rebuilt at 14:43 (`migrate:fresh`), at a time when no command of the assistant was running. The backup `storage/app/private/backups/darearqam_db-before-online-payments-20261226-093828.sql` was restored into `darearqam_test` and is complete: 144 of 144 compared tables the same as minutes before. The owner decided to leave `darearqam_db` empty |
| 26 December 2026 | `public/build` on the local site replaced for part 1 of the public server, with the owner's approval: 455 files, the same as the tested build, and all of them answer. No migration and no change in `darearqam_db`. The public pages and the sign-in open; pages behind the sign-in were not opened there, because the database has no account |
| 26 December 2026 | Ready for a public server, part 2: backups. Every night the whole site is saved (each database and each uploaded file), checked, copied to a second place if one is set, and old ones are removed; every week one is brought back as a test. `backup:run`, `backup:try`, `backup:bring-back`, a list and a button on `/platform/server`, and an email to the owners when it fails. The guide is [BACKUPS.md](BACKUPS.md). No migration. Rehearsed on MySQL 8.0: a backup of `darearqam_db` (only read) came back complete in the empty `darearqam_test`; in a throwaway copy lost accounts, a dropped table and a lost logo came back, and so did the whole site on an empty database from the second place, all 148 tables the same. Tests: 1,664, 1,658 passed, 6 skipped, none failed, in a fresh copy; the affected ones again on MySQL |
| 26 December 2026 | `public/build` on the local site replaced for the backups, with the owner's approval: 456 files, the same as the tested build, and all of them answer. No migration and no change in `darearqam_db`. The public pages and the sign-in open; pages behind the sign-in were not opened there |
| 26 December 2026 | Ready for a public server, part 3: alerts. `server:watch`, with a crontab line of its own, emails the platform's owners in their language when the database, the daily work, the worker, the folders, the free space or the backups fail, once more after a day, and when all is in order again; errors of the software are collected without their message and sent at most once an hour. A list of them and a button for a test email on `/platform/server`; `/up` says no when the server is not well. Every email in Urdu and Arabic now runs from right to left. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 20; setting up in [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md), section 6. No migration. Tried in a throwaway copy with a small mail server on the same computer: a dead MySQL, a missing worker and scheduler, and a page that failed were each told once. Tests: 1,679, 1,673 passed, 6 skipped, none failed, in a fresh copy; the platform tests again with the final files, 330 passed; the affected ones on MySQL 8.0, 37 passed, 10 skipped there by design. 117 frontend tests, types, lint, format and build passed; static analysis has no new message. Not tried: a real email provider and a real crontab. `public/build` was not replaced |
| 26 December 2026 | `public/build` on the local site replaced for the alerts, with the owner's approval: 456 files, the same as the tested build, and all of them answer. No migration, and no table of `darearqam_db` has more or fewer rows except the visits of the check itself (`sessions`). The public pages and the sign-in open; pages behind the sign-in were not opened there |
| 27 December 2026 | Reminders and safer packages. Every morning the owners of a madrasa are told by email, once each, that a trial or plan ends, has ended or left the records read-only, and that an invoice is late; it stands in the history as done by the software. Emails from the queue are now in the language of their reader; the Urdu and Arabic texts existed but were not used. 17 PHP packages updated and one added (Laravel 13.49.0, Fortify 1.45.0), because 67 security problems were known in 15 of them; `composer audit` finds none now, and GitHub looks every week once `packages.yml` is on `main`. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 21. No migration. Tests: 1,719, 1,713 passed, 6 skipped, none failed; 117 page tests, PHPStan, Pint, `npm run check`, types and build pass. Tried in a throwaway copy on SQLite. MySQL was not running on this computer, so nothing was tried on it, and `public/build` of the local site was not replaced |
| 27 December 2026 | Room for files. A limit in GB on a plan, for free trials and for a single madrasa, empty until the platform's owner enters a number. When it is full only new files are refused, at their own field on every form; families' applications and proofs of payment always arrive, and no file is ever deleted for it. The madrasa sees what is used on its plan page, the platform on the madrasa's page and, from 90%, on the overview; the owners get one email a month from 90% on. Files are counted anew every night (`madrasa:count-files`). Repaired on the way: a student lost the answer to homework without a word when it was refused. Details in [PLATFORM_SUPER_ADMIN_AUDIT.md](PLATFORM_SUPER_ADMIN_AUDIT.md), section 22. Migration `2028_01_12_000001_add_storage_limits` (four empty columns) run on `darearqam_db` and `public/build` replaced, with the owner's approval. Backup first (`backup:run`, 20261226-221645: 148 tables, 76 files; the pages before it in `storage/app/backups/build-before-storage-limits-20261227-031648`). No other table has more or fewer rows; the files of both madrasas were counted, no limit is set. Tests: 1,756, 1,750 passed, 6 skipped, none failed; 117 page tests, PHPStan, Pint, `npm run check`, types and build pass. Tried in a throwaway copy on SQLite in Urdu and English, also at phone width. On MySQL the migration and the count were run and the pages of the platform and of a madrasa opened with the real data, without saving; the automated tests were run on SQLite only |
| 27 December 2026 | ID cards. The newest photo is now on the card, from the student's portal or from the office (`Student::photoUrl()`); before, the card used the office's photo only (decision LL). The same photo stands on the student's profile, in the list under Documents and at the attendance desk, where it is compared with the card. Which photo is newer is read from its file name (`App\Support\PhotoName`); of two older photos the student's own is shown. A teacher's card shows their profile photo. The card was redesigned for the screen, for paper and for the picture: the madrasa's logo, a coloured head, photo, details, the long numbers in a bar of their own, QR code, and a back with a return note and a place to sign; purple for students, green for teachers and staff. `/staff/id-card` now shows the same card as the office prints, with download and print. Fixed: the logo in the sidebar was missing on cards unless a logo had been uploaded; admission number, roll number and session were cut. No database change. Tests: 1,760, 1,754 passed, 6 skipped, in six groups; the frontend tests passed. Seen in a browser on a throwaway SQLite database: English, Urdu and Arabic, 375 to 1440px, a real upload by a student, the picture beside the screen, and the QR code read back from the picture. Not checked: a real printer, a real camera, a native reader of the new Urdu and Arabic wording |
| 27 December 2026 | Admission numbers and the admission form. New numbers look like `DEA-1448-001`: the prefix from the admission settings, the year in which the session ends (1448 for “1447-1448 AH”, 2027 for “2026-27”), and a number that starts again at 001 with every session; three digits unless the settings say otherwise. Numbers already given stay, and the number of the madrasa is no longer part of new ones, since they only have to be unique inside a madrasa. The office's admission form shows the next number and the admission date at its top; the number follows the chosen session and is given on saving. No database change. Tests: 1,827 in the suite; frontend tests passed. Seen in a browser on a throwaway SQLite database: English at 375 and 1440px, Urdu at 1024px, light and dark, with a real admission. Not checked: two admissions at the same moment on MySQL, a native reader of the new Urdu and Arabic wording |
| 27 December 2026 | The monthly Hifz report explains itself. `/admin/hifz` says what it shows, each of the four Hifz rules says what it does and how a lesson is scored, and a list under the table explains the columns. With nobody in Hifz or Nazra it says how to enrol a student; with no finished lesson in the month it says that. A month can be chosen, and it stays after the rules are saved; the CSV and the print follow it. The page opens on the month of the madrasa instead of the server's (they differ from midnight to 5 a.m. in Pakistan). Saving the rules now shows a message, and a wrong score its reason. On a phone the table becomes cards. No database change. `public/build` of the local site updated with the owner's approval, and the page opened there without saving; the build before it is in `storage/app/backups/build-before-hifz-report-20261227-142300`. Tests: 1,830 in the suite, 1,824 passed, 6 skipped; 123 frontend tests, PHPStan, Pint and types pass. Seen in a browser on a throwaway SQLite database: English at 375 and 1440px, Urdu at 1280px, light and dark, and printed to PDF in both languages. Not checked: a real printer, Arabic on screen, a native reader of the new Urdu and Arabic wording. Found on the way, not repaired: the notification bell asks the server every 20 seconds, and when that falls between a save and its answer, the message of the save is lost, on every form |
| 27 December 2026 | The message of a save no longer disappears. The answer to a form ("saved", or why it was refused) waits in the session for the next page; the notification bell asks every 20 seconds, and when it came in between it used the message up, on every form. The same did the search in the header, the search for a login, the month of a student at the attendance desk, photos and other files, the bell's own buttons, pages fetched ahead when the mouse is on a link, and the two pages that refreshed themselves without saying so (conversations and the teacher's syllabus; they now use `useRefresh`). One middleware, `KeepMessageForPage`, covers every answer that is not a page, new ones too: the message stays for the next page and is shown once. Such a request does not write the session unless it changed something in it, so a save that ends while the bell is still being answered keeps its message as well; keeping the message alone was tried and was not enough. An open page with the bell keeps its person signed in as before (saved once in a quarter of `SESSION_LIFETIME`); conversations and the syllabus no longer do that by themselves, like every other page that refreshes itself. What remains: marking an alert as read or removing it does write the session, and so does that rare save, so in the same fraction of a second a message can still be lost; and another tab that loads a page between a save and its answer shows the message there. No database change; access and answers are unchanged. Tests: 1,849 in the suite, 1,843 passed, 6 skipped, 19 of them new (16 fail without the change); 123 frontend tests, PHPStan, Pint and types pass. Tried over HTTP on a throwaway SQLite database with two servers, before and after. Not checked: in a browser, on MySQL; `public/build` was not replaced, so the two pages change with the next build |
| 27 December 2026 | Admission settings, in the Settings group of the menu and built anew. The address and the permission are the same. Nine parts in three groups (applying; checking and admitting; messages and lists), each with one line that says how it is set now; on a wide screen the list stands beside the open part, on a phone it leads to it. The open part is in the address (`?tab=`), so it stays after a reload. Repaired on the way: a mistake in one part showed on every part; saving one part dropped what was typed in another; nothing warned before unsaved typing was lost; a paper could be set to 20 MB although 10 MB is the most that is taken; a branch admin could not read the texts of the messages; a required test without any active test, which stops every acceptance, was not mentioned. A new entry of a list needs only its name: the code is made from it (unique inside the madrasa) and it goes last; left empty while editing, both stay. The heading of online admission no longer says that families can apply while the website is closed. No database change. Tests: 1,852 in the suite, 1,846 passed, 6 skipped; 129 frontend tests, PHPStan and types pass. Seen in a test copy with its own database at 375, 768, 1024 and 1440 px, in English, Urdu and Arabic, light and dark, as owner and as branch admin. `public/build` of the local site updated with the owner's approval: 486 files, the same as the tested build, and all of them answer; the page opened there without saving. The build before it is in `storage/app/backups/build-before-admission-settings-20261227-152650`. |
| 27 December 2026 | Academic management moved to Settings and completed. Sessions, departments, classes, sections, subjects, teacher assignments, class timetable and examination timetable (new) stand in the Settings group; the addresses and permissions are the same. A subject can belong to some sections of a class only (table `section_subject`), and then it shows in those sections alone: teacher, student, parent, timetable, syllabus, exams. Admission takes the first section with room, shows full ones as full, and the server decides. Teacher assignments: several classes, sections and subjects at once, a post that is taken is replaced only when asked. A teacher named for one section sees only that section, and changes only the own homework and diary entries. The diary has a section, a subject and the classwork. The student has a page of remarks; the parent has one page for each child with everything in parts. **Three faults found on the way and repaired:** (1) two people admitting at the same moment could overfill a section on MySQL, because the count showed the class as it was when the transaction began; this was so before this work and also held for class changes and promotions (`StudentPlacementCapacity`: queues at the madrasa, then counts with a lock). (2) Exam results asked every student for every subject of the class; now only for those the section learns, and published results keep it (`exam_subjects.section_ids`). (3) Undoing the new migration stopped halfway on MySQL when a class had two diary entries on a day. One migration, `2028_01_13_000001`, run on `darearqam_db` the same day with the owner's approval: backup in `storage/app/backups/darearqam_db-before-academic-settings-20261227-160637.sql`, restored into `darearqam_test` and rehearsed there (run, undone, run again; all 274 rows the same), then run on the site, where every record is the same. `public/build` updated: 497 files, the same as the tested build, and all of them answer; the build before it is in `storage/app/backups/build-before-academic-settings-20261227-210826`. The pages were opened on the copy as owner, teacher, student and parent; on the site itself only the sign-in page. `darearqam_test` still holds the copy. Also rehearsed on a throwaway MySQL 8.0: from empty, undone and run again, records the same; 28 exam and admission tests pass there. Seven admissions at the same moment for three seats: 3 saved, 4 told that the class is full; seven into seven classes: all saved; three leaving while four come in: never over the limit. Tests: 1,884 in the suite, 1,878 passed, 6 skipped; 145 frontend tests, PHPStan, Pint and types pass. Seen in a browser on a throwaway SQLite database as owner, teacher, student and parent, English and Urdu, phone and desktop. Not checked: a real printer, a real phone, Arabic on screen, a native reader of the new Urdu and Arabic wording |
