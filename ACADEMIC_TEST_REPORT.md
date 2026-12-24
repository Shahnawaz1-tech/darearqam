# Academic module: test report

Date: 2026-12-24. PHP 8.4.27, in-memory SQLite unless noted.

## Results
| Check | Result |
|---|---|
| Whole suite, all 109 test files | 941 tests: 933 passed, 8 skipped, 0 failed (before this work: 839 tests, 831 passed, 8 skipped) |
| `tests/Feature/Academics` on a throwaway MySQL 8.0.30, after the last edits | 101 passed |
| Migration on that MySQL: all migrations, then upgrade, rollback and upgrade with 2,000 students | Passed, all rows kept (the migration has not changed since) |
| TypeScript, frontend check of the changed pages, production build | No errors |
| Pint on changed PHP files | Passed |
| PHPStan | Nothing new against the 542 older findings, apart from missing array type notes, which were filtered out |
| `route:list` | 531 routes |
| `git diff --check` | Clean |

Notes:
- The suite ran in 16 parts at the same time. In a first run one admission test failed, because the parts shared one folder for test files. It passes alone, and the whole suite passed when each part had its own folder (`TEST_TOKEN`).
- After the full run only one sentence of the copy dialog was reworded, in three languages. The translation tests (11) and `SetupTest` (32) passed again, and the type check and build had no errors.
- One warning comes from `DemoAccountsSeederTest`, which this work did not change. Its cause was not looked into.
- The MySQL run found a real fault earlier: the migration could not be rolled back because MySQL used a new index for a foreign key. The index was changed and the check repeated successfully.

## Checked in the browser, on sample data
- **Owner**: copying classes to the next session; a full promotion (7 up, 1 repeats, 1 finished) with a refused wrong branch; the refusal to close a session or archive a class that still has students; adding and closing a session without students.
- **Moves**: change of section, change of class, leaving, with the history; a full section is refused unless the owner chooses to go over the seats.
- **Departments**: add, refused duplicate name, delete offered only for an empty department.
- **Pending admissions**: "Finish the admission" opens the form of the right child.
- **Branch admin**: sees only the own branch, no Sessions tab and no setup buttons. Pages and saves for other branches were refused (403, or 404 for the promotion of a foreign class) and changed nothing.
- **Teacher**: the teacher area opens with the assigned classes; the academic pages and saves under `/admin` were refused (403).
- **Languages and sizes**: English, Urdu and Arabic at desktop width, Arabic at tablet width (768 px), English at 375 px, and the main pages and dialogs in Urdu at 375 px. No page is wider than the screen, and no text is untranslated apart from entered names and reasons.
- The print page and all ten CSV exports.

Most refusals for the branch admin and the teacher were checked with a script on a copy of the sample data, not by clicking.

## Found in these checks and corrected
- "Finish the admission" led to the plain student list.
- The teacher workload added up the classes of all sessions. It now counts the current one, and classes of another session are named with it.
- Session names were turned around inside Urdu and Arabic sentences ("1451-1450").
- Dialogs with one column were laid out in two; the Arabic Classes tab used another word than the menu; a dialog could be sent when there was nothing to choose.

## Not checked
- Real phones and tablets (only the sizes were imitated), other browsers, paper prints.
- Live updates: the live update server was not running during the checks.
- The configured database with real academic records. It was reset outside this work on 2026-12-24 at 20:06, which also applied the new migration. On the reset database 14 academic and student pages open for the owner and are refused (403) for the teacher, student and parent accounts.

## Manual test steps
1. Sessions: add the next session, copy the classes, try to close the current one. It must refuse and name the number of students.
2. Classes: edit a class of a branch and save. The branch must stay.
3. Enrollment: move a student to another section and look at the history tab.
4. Pending admissions: press "Finish the admission" and check that the right student opens.
5. Promotion: decide for a small class, check the plan, confirm, open the result.
6. Sign in as a branch admin: only the own branch may be visible, and other addresses must be refused.
7. Reports: compare one CSV and one print page with the screen.
