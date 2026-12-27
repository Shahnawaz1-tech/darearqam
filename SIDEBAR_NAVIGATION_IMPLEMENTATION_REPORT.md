# Sidebar and navigation — implementation report

Date: 25 December 2026. Branch: `shan_darearqam`. Nothing is committed yet.
Read with [the audit](SIDEBAR_NAVIGATION_AUDIT.md) and [the test report](SIDEBAR_NAVIGATION_TEST_REPORT.md).

No migration, no new package, no change to `.env`.

## The new menu

| Group | Administrator | Others |
|---|---|---|
| Overview | Dashboard | Each role's own dashboard |
| Student management | Students, admissions, applications, new admission, enrollments, promotions | Accountant: students. Teacher: admission tests, while one is theirs |
| Academic management | Overview, sessions, departments, classes, sections, subjects, timetable, Miqdar-e-Khawandagi, term targets | Teacher, student and operator: their own |
| Classwork *(new group)* | Homework, class diary, remarks | Teacher, student |
| Staff & teachers | Teachers and staff, teacher assignments | |
| Operations | Attendance, QR scanning, leave requests | Teacher, student: their own |
| Quran & Hifz | Hifz dashboard | Teacher: Hifz log |
| Exams & results | Exams, Wifaq | Teacher, student |
| Finance | Fees, expenses, salaries, donations, cash book | Accountant; student: own fees; staff: own salary |
| **Documents & reports** | **ID cards**, result cards, certificates, fee vouchers, fee receipts, student reports, reports | |
| Darul Iqama, Library | As before | As before |
| Communication | Notices, messages, inquiries | Teacher, student |
| Website, Settings | As before. Since 27 December 2026 the admission settings are here, not under Student management | |
| Account | Profile, offline mode | Student and staff: **My ID card** |
| Platform | Only for the platform owner, in place of the madrasa's menu | |

No link was lost for any role. One was added: admission settings. A group without links is not shown, and a group with one link is shown as that link.

## ID cards

- **Place.** Under Documents & reports for owner, administrator and branch administrator. Removed from Operations; there is one link only. Scanning stays in Operations.
- **Page** `/admin/attendance/id-cards`. Students and staff, search, class, branch (for those who see the whole madrasa), and page buttons. Preview with both sides, photo, QR, admission number, roll number, class and section, and session.
- **Print** one card, chosen cards or the whole page, on A4, each side 85.6 × 54 mm. **Download** one card as a picture.
- **Reissue** asks first and says that the printed card will stop working.
- **Documents → ID cards.** Lists active students, page by page. "View card" opens that student's card. The date is the one the QR was really made on; without one it says "No QR yet". Reading this list creates nothing. No card is drawn here a second time.
- **Personal cards** stay where they were: `/student/id-card` and `/staff/id-card`. An administrator gets 403 on both.

The way a QR code is made, replaced and checked is unchanged.

## Permissions

No permission was added or widened. The menu uses the ones the server already sends. A branch administrator's list is limited on the server, whatever branch or person the address names.

## How the menu works

- **One source.** Sidebar, narrow sidebar, phone menu, bottom bar and breadcrumb all read `useNavigation()`.
- **Open page.** The closest link wins, so only one lights up.
- **Search.** Finds page and group names in the chosen language and in English. Urdu words typed on an Arabic keyboard are found too. Arrow keys move, Escape clears, and only the person's own pages can appear.
- **Narrow sidebar.** One icon for each group with a menu beside it; all are reachable.
- **Tablet.** Starts narrow, opens over a tap and closes after a choice.
- **Phone.** The menu opens from the reading side, has the search, keeps the keyboard inside, and every row is at least 44 px high. "More" lights up when the open page is not in the bottom bar.
- **Right to left.** Sidebar and phone menu change sides; tooltips, menus, icons and borders follow. All dropdown menus in the app now take the reading direction.
- **Printing** leaves out the sidebar and header.

## Translations

24 texts for ID cards and the new menu names in English, Urdu and Arabic. Texts no longer used on these pages were removed. All three files have the same 4,638 keys.

## Files

| | |
|---|---|
| Menu | `resources/js/lib/navigation.ts`, `lib/navigation-search.ts` (new), `hooks/use-navigation.ts` (new), `components/navigation/` (new, 6 files) |
| Frame | `components/app-sidebar.tsx`, `app-shell.tsx`, `nav-user.tsx`, `user-info.tsx`, `user-menu-content.tsx`, `ui/sidebar.tsx`, `ui/dropdown-menu.tsx`, `admin/admin-breadcrumb.tsx`, `layouts/app/app-sidebar-layout.tsx`, `hooks/use-mobile.tsx` |
| Phone | `components/mobile/` (4 files), `layouts/mobile/MobileAppLayout.tsx` |
| ID cards | `app/Services/IdCards.php` (new), `AttendanceQrCredentialService.php`, `AttendanceQrController.php`, `Admin/DocumentController.php`, `components/id-cards/` (new, 5 files), `pages/admin/attendance/id-cards.tsx`, `pages/admin/documents/index.tsx`, `pages/staff/id-card.tsx` |
| Tests | `tests/Feature/Admin/IdCardsTest.php` (new), `MenuLinksTest.php`, `tests/Fixtures/navigation.json` (new), `tests/Frontend/` (new), `vitest.config.ts` (new) |
| Other | Three language files, `package.json` (`npm test`), `tsconfig.json` (checks the new tests) |

## Adding a page later

1. Add the link to `navigation.ts` with its permission.
2. Add it to the roles in `tests/Fixtures/navigation.json`.
3. Run `npm test` and `MenuLinksTest.php`. They fail if a role sees a link its page refuses, or if the two sides differ.

## Good to know

- **The sidebar is now plum**, the app's own colour, on every device. On computers it was navy before.
- **Opening the ID cards page still makes missing QR codes** for the people on it. It did so before.
- Group names follow the request, so a student also finds attendance under "Operations". Another name is one line in each language file.

## Remaining limits

- Printing was checked by size and layout on screen, not on paper. Print one page before a large run.
- Checked in one browser engine (Chromium) at computer, tablet and phone sizes; not on real phones, in Safari or Firefox, or with a screen reader.
- The download makes one picture for each card. For many cards, print them.
