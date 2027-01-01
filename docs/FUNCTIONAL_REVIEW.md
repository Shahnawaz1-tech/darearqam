# Madrasa management functional review

## Module map

| Module | Workflow and dependencies | Verification in this review |
| --- | --- | --- |
| Admissions | Applications collect family details and documents. Staff schedule assessments and interviews, decide applications and enroll accepted students. Fee confirmation can be required by settings. | Admission workflow feature tests passed. The next scheduled appointment now determines the displayed stage. |
| Academics | Sessions contain classes and sections. Enrollments and teacher assignments connect students and subjects. Promotion planning moves students between sessions. | Architecture reviewed. Teacher class feature tests included in the selected test run. Promotion and session rollover remain to be verified end to end. |
| Attendance | Registers record session attendance. Timetables supply periods for credited study hours. Leave and corrections feed attendance workflows. | Leave request and timetable feature tests included in the selected run. The timetable fixture now distinguishes a daily register from a morning register. Full attendance and offline synchronization remain to be verified. |
| Exams and results | Exams collect marks and produce results, sheets and recheck workflows. | End-to-end verification remains outstanding. |
| Finance | Fee invoices, payments, challans, salary books, donations and expenses feed financial reporting. | End-to-end reconciliation and payment flows remain to be verified. |
| Teaching | Teacher classes, homework, diary, syllabus coverage, remarks and discussions support classroom work. | Homework and teacher class feature tests included in the selected run. Diary and syllabus flows remain to be verified. |
| Student and parent portals | Portals present student records, timetables, results, homework and family communication. | Student timetable and study-hour display covered by timetable feature tests. Remaining portal flows need verification. |
| Library and hostel | Library loans and returns track lending. Hostel workflows cover stays, roll calls, visits and gate passes. | End-to-end verification remains outstanding. |
| Platform and public site | Platform modules manage madrasa subscriptions and billing. Public pages support information and admission applications. | End-to-end verification remains outstanding. |
| Navigation and responsive layout | Desktop uses a sidebar. Phones use a drawer and bottom navigation with localized labels. | TypeScript check passed. Bottom navigation labels can now wrap to two lines. Visual testing on devices remains outstanding. |

## Verification scope

The final selected run passed 63 tests with 1,118 assertions across admissions workflow, timetable, homework, leave requests, teacher classes, admission numbers and seats. The timetable fixture was corrected to represent a daily register. TypeScript checking passed.

This review covers functional behavior and shared navigation. Security assessment was not performed. Full module acceptance testing and device-level visual checks remain outstanding.
