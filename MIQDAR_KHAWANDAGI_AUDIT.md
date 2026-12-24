# Miqdar-e-Khawandagi — audit and design

Date: 2026-12-24. Branch: `shan_darearqam`. Read before any code was written.

## 1. What existed

| Area | Found in the code | Verdict |
|---|---|---|
| "Syllabus coverage" | `syllabus_targets`, `syllabus_coverages`, `syllabus_coverage_logs`; `Admin/SyllabusController`, `SyllabusCoverageController`; pages `admin/syllabus`, `teacher/syllabus` | Works, but it is only one from–to range per term, class and subject, for setting exam papers. One row per teacher that is overwritten on each save. |
| Units, topics, order | None | Missing |
| Daily teaching log | None. `class_diaries` is free text without a syllabus | Missing |
| Lesson planner | None | Missing |
| Versions of a syllabus | None | Missing |
| Section progress | None. Targets know only the class | Missing |
| Planned against actual | None | Missing |
| Holidays, working days | None anywhere in the project | Missing |
| Timetable | `timetable_slots` with class, optional section, subject, teacher, weekday (0 = Sunday), times | Usable for teaching days and teachers |
| Sessions, departments, classes, sections, subjects | Complete after the academic phase, with `AcademicOptions`, `ClassAccess`, `StudentAccess`, `TeacherAssignments` | Reused |
| Teacher rights | `teacher_class`, `teacher_subject`, `subjects.teacher_id`, class/section teachers, timetable | Reused, combined in one place |
| Hifz | `hifz_logs`: the memorisation of one student | A different thing. It stays separate |
| Exams | `exams`, `results` | A different thing. It stays separate |
| Print and export | `FeePrinter`, `MoneyList::csv` | Reused. There is no XLSX library in the project |
| Alerts | Database notifications (admin bell), `AttendanceAlertMessenger` for WhatsApp/SMS, `DeliverAdmissionMessage` as the model for logged delivery | Reused |

## 2. Defects seen on the way

1. A term target needs `subject.class_id = class_id`, so a subject shared through `class_subject` cannot get one. The new module accepts shared subjects.
2. The reminder of the old module (`SyllabusCoverageReminder`) stores no `tenant_id`, so the admin bell never shows it. The new alerts store it.
3. The old teacher page authorises only the role `staff`, not `member`. The new module accepts both, as the rest of the teacher area does.
4. Deleting a class, section, subject or session did not know about teaching history. The new tables are added to those checks.

Items 1 to 3 are in the old feature and were left as they are; the first three do not affect the new module.

## 3. Decisions

**The old page stays.** It answers another question (how far the paper of a term may ask). It keeps its data, routes and tests, and is now called *Term targets* in the menu.

**New tables only** (one migration, plus `tenants.syllabus_settings`):

| Table | Holds |
|---|---|
| `syllabus_programs` | The madrasa's own programs beside Hifz, Nazra, Tajweed, Dars-e-Nizami and general subjects |
| `syllabi` | Title, session, department, program, branch, status; also saved templates |
| `syllabus_versions` | Version 1, 2, 3 …: dates, state, whether revision counts |
| `syllabus_items` | The outline to any useful depth: unit → topic → subtopic, with its own measure, quantity, dates, periods, objectives, prerequisite |
| `syllabus_assignments` | Which class or section follows which syllabus for which subject. One syllabus serves many classes; each section can have its own progress |
| `teaching_entries` | What was taught on which day: range, kind, periods, minutes, remarks |
| `lesson_plans` | What is planned for which day, moved or not held, with the reason |
| `teaching_holidays` | Days without teaching, for the madrasa or one branch |
| `syllabus_audits` | Who changed what, with the values before and after |
| `syllabus_alerts` | Every alert given, with what the message provider answered |

**Numbers are never stored.** Completed, remaining, percent, current and next topic are worked out from `teaching_entries` each time, by one service.

**A revision never touches old teaching.** Each topic carries a `lineage` that stays the same in every version. An entry points to the version and topic of its day; progress is matched by lineage. Publishing version 2 moves the classes to it and leaves version 1 and all entries as they were.

**How percent is worked out**

- A topic: the parts taught, joined so that nothing counts twice, limited to the planned quantity.
- A syllabus in one unit (only pages, only lessons): completed ÷ planned × 100.
- A syllabus in mixed units: pages cannot be added to ayat, so every topic weighs the same.
- A class, a teacher or the madrasa: the average of its syllabi, for the same reason.
- Revision (revision, sabqi, manzil) adds nothing unless the syllabus says that revision counts. Practice and assessment never do.

**Planned to a date.** A topic with dates is due evenly over its teaching days. Topics without dates share the period of the syllabus. Teaching days come from the timetable of that class and subject; without one, from the working days in the settings; holidays are taken out. Without any date nothing is claimed: the status is "no dates".

**Estimates are marked as estimates.** An expected finish date needs at least three teaching days of new lessons in the last eight weeks; otherwise none is shown.

**A plan is not teaching.** A planned lesson becomes "taught" only through an entry made by a person.

## 4. Who may do what

| Role | May |
|---|---|
| Owner, admin | Everything in the madrasa |
| Branch admin | Syllabi of the own branch; classes, entries, plans, holidays and reports of the own branch. Reads and assigns the madrasa's shared syllabi, does not change them |
| Teacher | Records and plans for own subjects in own classes. A class or section teacher reads the others too, and records where no subject teacher is named |
| Computer operator | Nothing, unless the settings allow reading |
| Accountant, student, parent | Nothing |

Every id from the browser is checked again on the server against the madrasa, the branch, the class and the subject.

## 5. Risks

- The migration must be run on the real database by the owner (`php artisan migrate`); it only adds.
- WhatsApp needs an approved message template on the server. Without one the alert is stored as "not sent: not set up".
- Alerts need the scheduler and the queue worker running, like every other scheduled job here.
