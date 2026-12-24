# Admission module: audit

Date: 24 December 2026, branch `shan_darearqam`, compared with commit `fc3c0e0`.
What was built is in [the implementation report](ADMISSION_MODULE_IMPLEMENTATION_REPORT.md), what was checked is in [the test report](ADMISSION_MODULE_TEST_REPORT.md).

## What existed before

The module already had a sound core, and it was kept:

- a public form per madrasa, with a tracking page that needs the application number and the phone number;
- an office list and page: consider, ask, refuse, accept, correct, print;
- acceptance that made one waiting student with guardian and papers, inside a transaction with a lock;
- private files, encrypted B-form and CNIC numbers, a history per application;
- madrasa-wide lists (departments, Tajweed levels, blood groups, places, paper types) and an on/off switch for the website form.

## Faults found

| # | Fault | Effect | Now |
|---|---|---|---|
| 1 | A brother or sister with the same father's phone could not finish admission | The second child of a family was stuck | Fixed, tested |
| 2 | When another guardian was named, the father was not recorded: his phone was stored under the guardian's name, and his CNIC and work were not copied | Family details lost or wrong | Fixed, tested: father and guardian become two people |
| 3 | "Create a parent login" was ignored when finishing an accepted child | The office believed a login existed | Fixed, tested |
| 4 | A branch admin could change or delete the admission lists of the whole madrasa | One branch changed the others | Fixed, tested: owner and main administrator only; a branch admin reads |
| 5 | The same B-form number was not recognised: its fingerprint column was never filled. The unique rule on that column would also have blocked a child for ever once it was filled | The same child could be written down twice | Fixed, tested: found while an application is open or accepted; after a refusal or a finished admission the child may apply again |
| 6 | "Required" papers were never enforced, and nobody could mark a paper as checked | The setting did nothing | Fixed, tested |
| 7 | The session's admission dates were not used by the website form | The form stayed open after the last day | Fixed, tested |
| 8 | "Nationality: Pakistani" was written on every application, though nobody was asked | Invented data on the record and the print | Fixed, tested. Rows already stored are unchanged: nobody can tell which were real |
| 9 | The date filter of the list used the server's day, not the madrasa's | Applications sent late in the evening were in the wrong day | Fixed, tested |
| 10 | Arabic readers saw Urdu names of departments and papers | Wrong language | Fixed: the lists have an Arabic name |
| 11 | Mistakes were named by the software ("documents.2", "father cnic") | Families could not tell what to correct | Fixed, tested in Urdu |
| 12 | A student had no number until the admission form was finished, and no place for the Urdu name | The number could not be told to the family | Fixed, tested: numbered on acceptance |

## Missing compared with the specification

Office entry of paper applications and drafts; tests and interviews; checking of papers; a form the madrasa can change; settings for rules, numbers and messages; an admission dashboard and reports; messages with a delivery record; a first challan from the application; a confirmation step; a link from a contact inquiry to an application. All are built now.

## Security review

| Question | Finding |
|---|---|
| Other madrasa | Every new table carries `tenant_id` and the shared tenant scope. Direct addresses of another madrasa give 404 |
| Other branch | Every page, figure, file, report and download goes through the same branch limit. A branch admin without a branch sees and writes nothing |
| `tenant_id`, `branch_id`, `status`, `admission_number` sent by the browser | Ignored; taken from the signed-in user or the website address |
| Teacher | Sees only the tests and interviews given to them, without phone, address or papers |
| Files | Private disk, random names, kind judged by content (pictures and PDF only), checked again at each download |
| Tracking | Random numbers, number and phone needed together, one neutral message for every wrong pair, limited per address and per number. Internal remarks are never sent to that page |
| Own questions | Checked on the server against the saved form. Unknown keys are dropped |
| Settings | Written by owner and main administrator only |

## Not part of this module

- The repository's own list of static-analysis and formatting findings from before this work was left alone.
- `tests/Feature/Database/DemoAccountsSeederTest.php` has a line that stops Laravel's own `--parallel` option. It was left alone.
