# Admin page inventory

This inventory covers the admin React/Inertia pages currently present in `resources/js/pages/admin`. Route access is enforced in `routes/web.php` with authenticated tenant-role middleware and each controller's policies/scopes; the UI also hides actions through shared `auth.can` permissions. This table records the current page and its present data source at implementation level. Existing controls and business logic are retained during visual updates.

| Page | Route | Data source / existing workflow | Access / redesign focus |
|---|---|---|---|
| Dashboard | `GET /admin/dashboard` | `DashboardStatsController`; scoped counts, branch/session filters, charts and recent activity | Owner/admin/branch admin; analytics cards, filters, mobile dashboard |
| Students / admission | `GET /admin/students`, `GET /admin/admission` | `StudentController`; server-paginated scoped student records and enrollment/admission form | Owner/admin/branch admin/accountant role group; searchable list, admission form, student actions |
| Student profile | `GET /admin/students/{student}` | `StudentProfileController`; student, enrollment, documents, attendance and related records | Same student-access role group plus controller scope; profile summary and linked records |
| Read-only student profile | `GET /admin/students/{student}` for users without student edit access | `StudentProfileController`; same authorization-scoped student lookup, rendered read-only | Same student-access role group with controller-level access; clear hierarchy and responsive details |
| Teachers / staff | `GET /admin/staff` | `StaffController`; tenant/branch-scoped staff records | Staff view/manage permissions; consistent listing and profile actions |
| Users | `GET /admin/users` | `UserManagementController`; tenant users and role assignment | Owner/admin/branch admin/staff/member role group; role controls and account actions |
| User approvals | `GET /admin/user-approvals` | `UserApprovalController`; pending tenant registrations | Same user-management role group; review queue and status clarity |
| User approval detail | `GET /admin/user-approvals/{user}` | `UserApprovalController::show`; selected registration | Same role group; clear registration details and approval actions |
| Attendance | `GET /admin/attendance` | `AttendanceController`; scoped student and staff attendance, date/class filters, export | Owner/admin/branch admin/staff/member role group; daily marking and summary hierarchy |
| QR scanner | `GET /attendance/scan` | QR scanner page backed by `AttendanceQrController` | Staff/member and admin tenant roles; scanner flow and mobile usability |
| QR ID cards | `GET /admin/attendance/id-cards` | `AttendanceQrController`; scoped student/staff IDs and reissue action | Admin role group; searchable card list and safe action states |
| Fees | `GET /admin/fees` | `FeeController`; fee/invoice/payment data, summary and export | Owner/admin/branch admin/accountant role group; PKR summaries and payment actions |
| Notices | `GET /admin/notices` | `NoticeController`; tenant notices and announcement CRUD | Admin role group; readable publishing state and forms |
| Reports | `GET /admin/reports` | `ReportsController`; server-generated report datasets/exports | Admin role group; filter and export clarity |
| Hifz report | `GET /admin/hifz` | `HifzController`; tenant-scoped Hifz enrollment and progress records | Existing Hifz permissions; progress/report readability |
| Classes | `GET /admin/classes` | `ClassController`; classes, academic sessions, subjects and scoped counts | In the Settings group of the menu, like the six rows below. Admin role group; consistent forms, session context and class summaries |
| Sections | `GET /admin/sections` | `StudentSectionController`; sections of a class, each with its own number of places | Admin role group; admission offers only sections with room |
| Subjects | `GET /admin/subjects` | `SubjectController`; session, class, sections and name. A subject belongs to the whole class or to some of its sections | Admin role group; consistent filters and assignment forms |
| Academic sessions | `GET /admin/academic-sessions` | `AcademicSessionController`; tenant sessions and lifecycle actions | Admin role group; active/current state and confirmations |
| Teacher assignments | `GET /admin/teacher-assignments` | `TeacherAssignmentController`; who is in charge of a class or section and who teaches which subject where | Admin role group; one form for several classes, sections and subjects; a post that is taken is replaced only when asked |
| Class timetable | `GET /admin/timetable` | `TimetableController`; weekly lessons and other fixed times | Admin role group; no overlap of a class, section or teacher |
| Examination timetable | `GET /admin/exam-timetable` | `ExamTimetableController`; day, time, hall and supervisor of every paper | Admin role group; the same papers as the date sheet of an exam; no overlap of a class or supervisor |
| Homework, class diary, remarks | `GET /admin/homework`, `/admin/class-diary`, `/admin/remarks` | `HomeworkController`, `ClassDiaryController`, `RemarkController`; the office sees all, a teacher changes only the own entries | Staff of the class; the same pages under `/teacher` |
| Admission settings | `GET /admin/admission-settings` (`?tab=` names the open part) | `AdmissionSettingsController`, `AdmissionSetupController`; admission catalogs, form versions, tests | In the Settings group of the menu. Owner and admin change them; a branch admin reads |
| All settings | `GET /admin/settings` | `SettingsController`; how every setting stands now, and what is not filled in | Owner and admin only; one card per setting |
| Madrasa profile | `GET /admin/settings/madrasa` | `BrandingController`; name, logo, contact, language and prayer times | Owner and admin only; one form in groups, saved together |
| Attendance alert settings | `GET /admin/settings/attendance-alerts` | `AttendanceAlertSettingsController`; persisted alert settings | Admin role group; accessible toggles and save feedback |
| Documents & cards | `GET /admin/documents/{section}` | `DocumentController`; scoped student records and print/download actions | Admin role group; document workflows and print layouts |

## Shared interface work

- The desktop app layout retains the existing permission-aware navigation, search, notification, language, appearance, and profile controls. Admin routes now share a responsive breadcrumb bar.
- New typed building blocks are available in `resources/js/components/admin`: `AdminBreadcrumb`, `AdminPageHeader`, and `AdminPageContent`.
- The existing dashboard remains connected to `DashboardStatsController`; KPI values and branch/session filters use scoped backend data. The mobile dashboard and navigation remain separate responsive experiences.
- Branch and academic-session selection is currently implemented on the dashboard using its real controller props. The global page props do not currently expose a shared selector contract, so this inventory does not add a decorative global selector.

## Existing scope limits

The current repository does not contain separate admin workflows/pages for Nazra, Dars-e-Nizami curriculum, hostels, library, payroll, or a full admissions application pipeline. Those are not represented as implemented features in this inventory.
