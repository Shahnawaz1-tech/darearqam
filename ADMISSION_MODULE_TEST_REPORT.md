# Admission module: test report

Date: 24 December 2026, branch `shan_darearqam`, PHP 8.4.27. See also [the audit](ADMISSION_MODULE_AUDIT.md) and [the implementation report](ADMISSION_MODULE_IMPLEMENTATION_REPORT.md).

## Results

| Check | Result |
|---|---|
| Whole test suite | 838 tests: 830 passed, 8 skipped, 0 failed. Before this work: 797 tests, 789 passed, 8 skipped |
| Student tests, repeated after the last change (a cast in `StudentController`) | 69 passed |
| PHP syntax, 63 changed or new files | No errors |
| Pint on the changed PHP files | Passed |
| TypeScript (`tsc --noEmit`) | Passed |
| Lint and format of the changed TypeScript files | Passed |
| Production build | Succeeded |
| Route list | Loads, 488 routes |
| PHPStan on the changed files | Fails with 74 findings. One is on a line changed here, `StudentController.php:330`, for a call that was already there. The other 73 are on older lines |
| `npm run check` | Fails: 99 older files are not formatted, the same number as before. None of the changed files is among them |
| Wording | No key or server sentence of this module is missing in English, Urdu or Arabic |

The suite ran in six processes at once, because Laravel's own `--parallel` option does not start in this repository. The repository has no automated browser tests; the browser check below was done by hand.

## Migrations

| Database | What was done | Result |
|---|---|---|
| Throwaway SQLite | Up, down, up | Passed |
| Throwaway MySQL 8.0 database, since removed | Fresh install; undone; six old-style rows; up, down, up | All rows kept. The structure equals a fresh install after going up, and the original after going down |
| Copy of `darearqam_db`, restored from its backup and since removed | Up, down, up | Going down gave back the same data in all 117 tables |
| `darearqam_db` | Backed up, then up | Applied. 5 new tables. The only old value changed is the status of the one application, from `approved` to `enrolled`, because its student is in a class |

## The scenarios asked for

| Scenario | Test file in `tests/Feature/Admin` |
|---|---|
| Online submission, required fields, uploads, tracking | `OnlineAdmissionTest`, `AdmissionFollowUpTest` |
| Manual submission, drafts, duplicate application | `AdmissionOfficeTest` |
| Own questions of every kind, form versions | `AdmissionFormBuilderTest` |
| Papers verified, refused, replaced; unauthorized files | `AdmissionWorkflowTest` |
| Correction by office and family | `OnlineAdmissionTest`, `AdmissionWorkflowTest` |
| Tests and interviews: planning, results, required steps | `AdmissionWorkflowTest` |
| Approval, refusal, steps out of turn | `OnlineAdmissionTest`, `AdmissionWorkflowTest` |
| Duplicate student, conversion, father and guardian, enrolment, parent login | `AdmissionOfficeTest` |
| Two people accepting the same application | `AdmissionOfficeTest`. The second acceptance starts from an old copy, one after the other in one process; two real connections at once were not tried |
| Fees, first challan, messages, retries | `AdmissionFollowUpTest` |
| Other madrasa, other branch, other roles | `OnlineAdmissionTest`, `AdmissionFormBuilderTest`, `AdmissionFollowUpTest` |

## Looked at in a browser

On a throwaway database with made-up records, in the desktop app's browser:

- family: the whole form in Urdu, sending, tracking, a wrong phone, a fake picture refused, an answer with a file, the closed form;
- owner: overview, list, application page, papers, tests, interview, refusing and opening again, accepting, class, concession, challan, office form, draft, duplicate warning, inquiry, reports, CSV, print, all settings tabs;
- branch admin: read-only settings, no access to the other branch;
- teacher: only the given test and interview, both results saved, office pages refused.

English, Urdu and Arabic were seen, light and dark, and the main office pages at phone width. Not every page was seen in every combination.

On `darearqam_db`, after the update, the admission pages and the dashboards were requested once as owner, teacher, student and parent. All answered as they should.

## Not tested

- Real email, SMS and WhatsApp delivery; a queue worker running for a long time.
- A real phone, other browsers, a screen reader, printing on paper.
- Large numbers of applications.

## Try it yourself

1. Sign in as the owner.
2. Settings, Form: add a question and save. Open the website form in a private window, send an application and note its number.
3. Open it under Admission applications. Verify a paper, ask for another, and answer as the family on the tracking page.
4. Plan a test for a teacher. Sign in as the teacher, open "My admission tests" and enter the marks.
5. Accept, choose the class, and make the first challan. It must say "Not paid yet".
6. Sign in as an administrator of another branch: the application must not be there.
