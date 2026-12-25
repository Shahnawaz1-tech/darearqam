# Sidebar and navigation — test report

Date: 25 December 2026. PHP 8.4.27, Windows 11. Every result below was seen on this computer.
Read with [the audit](SIDEBAR_NAVIGATION_AUDIT.md) and [the implementation report](SIDEBAR_NAVIGATION_IMPLEMENTATION_REPORT.md).

All tests and browser checks used throw-away databases. `darearqam_db` was not touched, and no migration was run on it.

## Results

| Check | Result |
|---|---|
| Full PHP suite (116 files) | **1,021 tests: 1,013 passed, 0 failed, 8 skipped** |
| Frontend tests (`npm test`, new) | **67 passed** |
| TypeScript | No errors |
| Production build (`npm run build`) | Passed |
| PHP syntax of changed files | No errors |
| Routes | 610 listed; the five ID card routes are unchanged |
| Pint | Passes, except `AttendanceQrCredentialService.php`, which failed the same way before |
| PHPStan on the four changed PHP files | 18 remarks, the same number and kinds as before |
| `git diff --check` | Clean |
| Format check of the whole project | 93 files outside this work were already unformatted, among them `documents/index.tsx`. Left alone, to keep the change readable |

The 8 skipped tests were skipped before too: 6 need MySQL, 2 need a sign-in feature that is switched off here.

## Requested tests

| Requested | Where |
|---|---|
| Menu of administrator, branch administrator, teacher, student, parent — and accountant, operator, staff, owner | `navigation.test.ts` compares each with `navigation.json`; `MenuLinksTest.php` checks the same file against the real permissions |
| Unauthorized links hidden | The same, and `menu-views.test.tsx` for the drawn sidebar, narrow sidebar, phone menu and bottom bar |
| Empty groups hidden | `navigation.test.ts` |
| Open page, nested pages, query strings, `#parts` | `navigation.test.ts`; also that every link marks itself and only itself |
| Search | `navigation-search.test.ts`: groups kept, Urdu, Arabic keyboard, English while in Urdu, no result, nothing unauthorized |
| ID cards under Documents, one link, right address | `navigation.test.ts` |
| Personal cards still work | `IdCardsTest.php`, `StudentIdCardTest.php` |
| Unauthorized people refused | `IdCardsTest.php`: all nine roles on the page and on reissue, and a guest |
| Branches and madrasas kept apart | `IdCardsTest.php`: list, branch in the address, person in the address, reissue, and an administrator without a branch |
| Phone menu uses the same permissions | `menu-views.test.tsx` |
| Right to left and left to right | `menu-views.test.tsx` |
| Attendance and documents still work | The existing tests, in the full suite |

Also tested: a QR code is made once and changes only on reissue; a longer list needs no more queries; the Documents list creates no codes and names no one who has left.

**Do the tests notice faults?** Four were put in on purpose and taken out again: wrong link marked, empty groups shown, branch taken from the address, and everyone listed under Documents. Three were caught at once. The third was not, because a second guard still held; a direct test was added and now catches it.

## Seen in the browser

Test accounts on a copy of the app, last on the production build.

| Where | What |
|---|---|
| Computer, English, Urdu and Arabic, light and dark | Open and narrow sidebar, one marked link, search, arrow keys, back button, account menu |
| Tablet, 820 px | Starts narrow, opens without sideways scrolling, closes after a choice |
| Phone, 390 px | Menu from the left in English and from the right in Urdu and Arabic; search; Escape; all rows at least 44 px; no sideways scrolling |
| Roles | Owner, branch administrator, teacher, student, parent, platform owner. A parent gets 403 on the ID card pages |
| ID cards | Filters, "View card" from Documents, preview, reissue question (nothing is sent until confirmed) |
| Reissue | The QR changed; the old card's check page gave 404, the new one opened |
| Download | The picture's QR was read by a decoder and led to the right student |
| Print | The sheet was measured: 85.6 × 54 mm for each side. The print window itself was replaced by a stand-in |

The only console errors came from the live-update service, which was not running.

## Not checked

- Printing on paper, and scanning a printed card with a camera.
- Real phones, Safari and Firefox, screen readers.
- MySQL for the new queries. They use only plain filters, but the tests ran on SQLite.

## Run them again

```powershell
npm test
```

```powershell
C:\laragon\bin\php\php-8.4.27-1-Win32-vs17-x64\php.exe vendor/bin/pest tests/Feature/Admin/IdCardsTest.php tests/Feature/Admin/MenuLinksTest.php
```
