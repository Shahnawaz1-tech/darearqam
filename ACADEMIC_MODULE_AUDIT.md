# Academic module audit

Date: 2026-12-24. Branch: `shan_darearqam`. Based on reading the code, tests and a running copy with sample data.

## What already existed
Sessions, classes, sections, subjects, student enrollments, `class_subject`, `teacher_subject`, `teacher_class`, `student_subject`, admission departments, capacity checks and a simple promotion. All of it was kept and extended.

## Problems found (all fixed unless noted)

| # | Problem | Effect |
|---|---|---|
| 1 | Editing a class cleared its branch; changing the branch did not move its sections and students | Serious: records left the branch that owns them |
| 2 | Editing a subject deleted its links to other classes and other teachers | Lost assignments |
| 3 | Saving any active session made it the current one | Wrong current session |
| 4 | Changing section or status on the student form did not change the enrollment | Two different answers for one student |
| 5 | A student could not change section inside a class, and no history was kept | Missing workflow |
| 6 | Subject list and policy, and the "classes of a session" list, were not limited to the branch | Branch staff saw other branches |
| 7 | `exists:` rules in `StaffController` were not limited to the madrasa | Foreign ids accepted |
| 8 | The class form could not set teachers, subjects or branch | Missing workflow |
| 9 | Sessions had no code, dates, close, archive, history or preparation of the next one | Missing workflow |
| 10 | A section teacher got no access to the class | Teacher locked out |
| 11 | Subject deletion ignored syllabus, timetable, homework and exam papers | Records could lose their subject |
| 12 | Duplicate department and subject names were accepted | Confusing data |
| 13 | Capacity could be set below the present number of students; classes with students could be switched off | Broken rules |
| 14 | Promotion had no review, no repeaters, no result and no history | Risky bulk action |
| 15 | `student_subject` kept the old class subjects after a promotion | Wrong subjects |
| 16 | Session names could be 30 characters, dependent columns hold 20 | Failure on save |
| 17 | Branch admins saw a Sessions tab that answered 403; departments were only under admission settings | Poor navigation |
| 18 | Subjects without a `class_subject` row (also those of the demo data) were not counted per class | Wrong counts |

Found and left alone: after classes are copied to the next session, older screens that list classes without their session (teacher dashboard, teacher subjects, the class list on the Students page) show the same name twice. This stays so after the old session is closed, because these screens do not leave out archived classes. The copy dialog says so. The `student_id` rule is written twice in `StudentController` (harmless, older than this work). About 60 files fail Pint, 100 files fail the frontend formatter and PHPStan reports 542 findings, all from before this work.
