# Madrasa Workflows

## Existing operational paths

### Academic setup and placement

Admins can manage academic-session dates and admission windows, class and section
details and capacities, and subject categories and weekly periods. Admissions are
restricted to the current session and its configured window. Promotion, transfer,
readmission and bulk promotion select an explicit target session, preserve enrollment
history, and enforce class/section capacity; only madrasa admins can override capacity.
Historical subject and class assignments are protected from unsafe changes or deletion.

### Staff-entered student admission

An authorized admin creates a student, provisions or links guardian/portal accounts as permitted, and allocates class/session/section data. Enrollment history and transfer/promotion/re-admission operations are represented. This path must remain available while online admissions are added.

### Applicant intake (gap)

Admission application, document and audit models plus catalog settings exist, but public submission, review queue, assessment, decision and idempotent conversion to student are not connected. Target flow:

`Inquiry → Application → Assessment → Review → Decision → Registration → Enrollment → Guardian linking → Confirmation`

Every decision should record actor, time and remarks. Conversion must run in a transaction and be retry-safe. Uploaded documents must remain private and tenant-bound.

### Daily attendance

General student attendance, staff attendance, QR credential/scanning and offline synchronization have route/service foundations. Keep general presence separate from a subject lesson or hostel roll call; a student may attend the Madrasa and miss a lesson. Corrections need an auditable request/approval flow before ordinary edits are broadened.

A madrasa sets its own attendance sessions (up to eight a day, each with a name, hours and, if wanted, only some classes) under **Attendance → More → Settings**. The register opens with the day: a tab for each session, the totals, then a card for each class.

`Attendance saved → EvaluateAttendanceAlerts → AttendanceAlertLog → DeliverAttendanceAlert → parent`

Only student attendance enters this path. Absence and late arrival are told for each session, leave once a day, and only for today. The weekly and monthly reports (`ParentReports`) use the same log, with one row for each student and period, so a second "send to all" or a repeated hourly run of `SendAttendanceReports` does not send a report twice.

Teachers are asked for a register that is not in, and the office hears which ones are missing (`SendAttendanceReminders`, every five minutes, for sessions with a time). Leave asked for in the app goes to the office and the responsible teachers. An approval changes a register that was handed in only when the office says so. Set-up, messages, WhatsApp and the scanner are described in [ATTENDANCE.md](ATTENDANCE.md).

### Hifz-ul-Quran

`StudentHifzEnrollment` and `HifzLog` capture Hifz status and daily activity. Traditional Sabaq, Sabqi and Manzil must remain distinct activity types. Teacher-entered records and supervisor verification should remain the authority for completion; any scheduler may recommend revision only. Validate operational forms/exports against the actual migrated fields before extending schema.

### Nazra-ul-Quran (gap)

Build a separate progression: `Enrollment → Reading assessment → Daily lesson → Tajweed/pronunciation evaluation → Para verification → Complete reading → Final assessment → Certificate`. A Para completion requires authorized teacher verification. Do not reuse Hifz records as Nazra lessons.

### Dars-e-Nizami (partial foundation / gap)

Classes, sessions, sections, subjects, teacher assignments, timetable, examinations and results provide reusable academic foundations. The configurable curriculum path should be `Academic year → Program → Class → Section → Subject → Book → Chapter → Lesson`, with diary, syllabus coverage and assignments added independently. Subject names and grading/affiliation rules must be configurable.

### Fees and results

Fees support invoices/payments/discounts and payment reversal; retain posted history and correct through reversals. Exams/results have creation, marks entry and publication endpoints. Publication must remain permission controlled; published mark mutation needs explicit protection tests. Current fee records are not double-entry accounts.

### Finance, step by step

The seven pages share one row of tabs: Fee setup, Fee challans, Fees owed, Expenses, Salaries, Donations, Cash book. Each person sees the tabs their role allows. The figures refresh by themselves every minute.

1. **Fee setup.** Add the fee of each class, then the concessions, then where parents pay. The page shows what the fees should bring in each month and what each class pays.
2. **Challans.** Make the month's challans for a class or for everyone, print them, and take payments. "By class" shows how much of each class is collected.
3. **Fees owed.** Who still owes, how late, and a WhatsApp message to the parent.
4. **Expenses, donations, salaries.** Each entry gets a number and belongs to a fund. Salaries: one slip per person each month, then pay.
5. **Cash book.** Fills itself. Only a move between cash and bank is typed here.

What can be changed or removed:

| Record | Change | Remove |
|---|---|---|
| Fee | Yes; challans already made stay as they were | Yes, until it is on a challan; then switch it off |
| Concession | Yes, while it has not ended; kept in the history | End it with a reason |
| Fee bill | Name, due date and note. The amount only on a bill typed by hand; on a challan made from the fee setup, take money off or cancel it and make it again | Cancel with a reason; reverse its payments first |
| Expense, donation | Details only. For the amount, date or fund, "Correct" cancels the entry and opens a filled form | Cancel with a reason |
| Payment | No | Reverse with a reason |
| Person on the salary list | Yes | Yes, until they have a slip; then switch them off |

Money entries are never deleted, so receipt and voucher numbers have no gaps. The general fund may go below zero until its opening balance is entered, and the page says so. The other funds may not. Zakat and wajib sadaqat stay closed for spending.

### Exams, step by step

1. **Create.** One form makes the exam for an academic session and for one class or several, or for chosen sections of them. Every class gets its own exam with its own subjects. A last day for marks may be set.
2. **Date sheet.** Date, time, hall and marks for each paper. "Fill the dates" gives every paper a day and leaves out the days off. Two papers at the same time, or a paper on a day off, are pointed out. "Show to students" makes it visible to students and parents.
3. **Marks, first attempt.** A teacher sees the exams of the subjects they teach and enters, changes or removes marks as often as they like. `A` or `غ` means absent, and a column can be pasted from a spreadsheet. "Submit" sends the paper to the office. Every student needs a mark or absent before that.
4. **Second attempt.** The teacher may correct the paper and submit it once more. After that the marks are locked for teachers. Both attempts are kept as they were.
5. **Recheck.** For a locked mark the teacher asks with a reason. The office approves or rejects under "Recheck requests". Approval opens that one mark of that one student, once, for the teacher who asked. It locks again as soon as the correction is saved.
6. **Office.** Owner, admin and branch admin (for their branch) may enter, change or remove any mark, and may open a whole paper for another attempt. Changing a submitted or published mark needs a reason. Everything is kept under History with the old mark, the new mark, the person, the time and the reason.
7. **Results.** Totals, percentage, grade, pass or fail and positions are worked out by the server and follow every change of a mark. The Results tab shows the class, each section and each subject, and lists what is still missing. Teachers see no totals, and students and parents no result, before publishing. With marks missing, publishing needs an extra confirmation and a reason; those students are shown as "Incomplete", without percentage, grade or position.
8. **After publishing.** Teachers cannot change marks. The date sheet is locked. A correction by the office needs a reason. Unpublishing also needs a reason.

Who enters a paper: the teacher named for the subject in that section, else the teacher of the subject. If nobody is named, the teacher of the section or of the class, else any teacher who has the class.

An exam can be deleted only by the madrasa's owner or admin, and only while it has no marks and was never published. Any other unwanted exam is cancelled with a reason and stays on record. A subject or section that an exam uses cannot be deleted.

Prints (A4): date sheet, blank marks sheet, result sheet of the class, result cards, Wifaq admission list, Wifaq results and Wifaq result card.

### Wifaq ul Madaris, step by step

Wifaq publishes no interface for other software that we could find (checked December 2026), so the office records what Wifaq announces. The app never invents or fetches a result.

1. **List.** Choose the exam year and darja, and add students of the madrasa to the list. It says which details Wifaq will ask for are missing.
2. **Numbers.** Registration and roll numbers, on the page or by spreadsheet.
3. **Subjects.** "Subjects" holds the papers of the darja in that year with their total marks. The subjects of the last year are offered to start with.
4. **Results.** Marks by subject, or the totals alone, with the grade and the result as Wifaq announced them. With marks by subject the totals add up by themselves. The spreadsheet has a column for each subject.
5. **Publish.** Only then students, parents and the website see the results. Published results are locked until they are hidden again. Every change is kept in the activity of the student.

### Results for students and parents

The results page of a student, and the same tab for a parent, has two parts that are never mixed: "Madrasa exams" and "Wifaq ul Madaris". Each result has its session, class and section of that time or roll and registration number, marks by subject, total, percentage, grade and status. It can be searched, and filtered by session. Visitors of the website can look up one result with two numbers that belong to the same student.

### Parent access

Parents see linked children through `ParentPortalController` and parent authorization tests. New attendance, Quran progress, results, fees and documents must use the same explicit relationship check for each child and each nested resource.

## Future workflow dependencies

Resolve branch and tenant boundaries before adding admission, curriculum or financial records. Admission conversion depends on program/class/session catalogs, guardian linking and student enrollment. Program lessons depend on shared identity and branch/class assignment but must remain independently modeled. Result publishing depends on exam subject allocation and verified marks. Accounting and restricted funds require policy decisions before data is posted.
