# Miqdar-e-Khawandagi — test report

Date: 24 December 2026. PHP 8.4.27. Every result below was seen in this work, on the final code.

## Result

| Check | Outcome |
|---|---|
| Whole test suite | **1,003 tests: 995 passed, 8 skipped, 0 failed** (38,785 checks). Before this work: 941, 933 passed, 8 skipped |
| New tests | 62, all passed |
| Academic and admission regression | Part of the whole suite, passed |
| PHP syntax | 72 changed or new files, clean |
| Pint | Clean on all changed files |
| PHPStan level 7 | No finding in any changed file. 460 findings in older files remain |
| TypeScript | Clean |
| Format and lint | Clean on the files of this work. `vp check` on the whole project still fails: 99 older files are not formatted |
| Production build | Succeeded |
| Routes | 610 in all, 79 of this module |
| `git diff --check` | Clean |
| Migration on `darearqam_db` (MySQL 8.0.30) | **Ran** after a backup. 125 older tables compared by row count and checksum: only the migration's own line in `migrations` is new |
| Pages on `darearqam_db` | 105 pages, reports, prints and downloads opened as owner and teacher over a connection that cannot write: all answered 200. Student and parent were refused (403) |

Of the 8 skipped tests, 6 are in `ResultLookupSecurityTest` and need MySQL; 2 are for sign-in features that are switched off. They were skipped before this work too. The suite runs on SQLite. On MySQL the migration and the pages were checked, but **no lesson, plan or syllabus has been saved there yet**: that database has no classes.

## Found and fixed while testing

- Several filters at once used only the last one.
- The rollback test of the academic module failed once a later migration existed.
- Chart: the end point and percent labels sat below their true place.
- The teacher's form said "completes the topic" for pages that were already taught.
- Urdu: percent signs and page ranges in the wrong order; printed dates broken over two lines.

## The 25 required tests

All in `tests/Feature/Syllabus`.

| No. | Requirement | Test file |
|---|---|---|
| 1–4 | Create a syllabus, add units, matching class and subject, assign | `SyllabusBuilderTest` |
| 5–12 | Daily entry, partial, full, remaining, percent, limit, no duplicates, revision | `TeachingProgressTest` |
| 13–14 | Upcoming lessons, planned against actual | `PlannerAndFiguresTest` |
| 15–17 | Teacher, branch and madrasa boundaries | `SyllabusAccessTest` |
| 18–19 | Versions, history kept | `SyllabusBuilderTest` |
| 20–22 | Class and subject reports, dashboard figures | `PlannerAndFiguresTest` |
| 23–24 | Hifz and Nazra measures | `TeachingProgressTest` |
| 25 | Phone layout | Checked by hand, see below. The project has no browser tests; `SyllabusPagesTest` only checks the code for fixed left/right and tables that cannot scroll |

`Database/SyllabusUpgradeTest` migrates a database that already has old records, checks that they are unchanged, and rolls back again.

## Seen in the browser

On a throwaway SQLite database with sample data.

- **Office, 1280 px:** overview, by class, one class, planner, history, plan and actual, reports, print, library, builder, new syllabus, settings. The existing Subjects page, which shares the filters, still displays correctly.
- **Teacher, 375 px:** recorded pages 42–44; the class went from 23.5% to 27.1% (23 of 85 pages) and the plan became taught. Recording 43–46 was refused. A lesson marked "teacher absent" kept its reason and got a new day. No sideways scrolling on the pages measured.
- **Builder:** added ten numbered topics and published.
- **Urdu** right to left, and **dark mode** on the phone's chart page.

Not looked at in the browser: Arabic, the operator's pages, the by-subject page, the dialogs for giving a syllabus to a class and starting a revision, a real phone, a real printer.

## Not tested

- Saving on MySQL, and the speed with the data of a large madrasa. One test checks that the number of database queries on the dashboard does not grow with the number of classes.
- Real WhatsApp or SMS delivery.
- The scheduler and queue worker on a server.
