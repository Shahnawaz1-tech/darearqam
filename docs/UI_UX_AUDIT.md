# UI and UX Audit

Audit date: 22 December 2026.

## Method and limits

Source review covered the pages, layouts and shared components. A disposable copy with demo data was opened in a desktop Chromium pane at normal width and at 375 x 812.

- **Looked at directly:** sign-in; owner dashboard; students, admission, fees and users; student dashboard and results; the teacher dashboard failure.
- **Measured by script at 375 px:** 14 admin pages and 4 teacher pages, plus a sideways-scroll check on fees and users. Attendance, fee vouchers, admission settings and contact inquiries had not finished loading, and the public home page redirected, so they were not measured.
- **Not tested:** real phones, Safari, Firefox, tablets, large monitors, screen readers, keyboard-only use, contrast measurement and paper printing.

## Overall view

The interface has a good base: one colour system, dark mode, dedicated phone screens, a bottom navigation bar and helpful setup messages. No sideways page scrolling was found on the measured pages. The largest problems are **unfinished Urdu, controls that do nothing, and missing exam screens**.

## Findings

| ID | Severity | Finding | Evidence |
|---|---|---|---|
| UX-01 | **High** | Teacher dashboard becomes a blank page on quick reload, with no error message | Seen in browser (BUG-01) |
| UX-02 | **High** | Teacher buttons do nothing: Grade now, message reply, Hifz entry, Approve, Reject, Message parent | Source review |
| UX-03 | **High** | Urdu mode leaves most admin content in English | Seen on students and users |
| UX-04 | **High** | No exam or marks screen for staff | Source review |
| UX-05 | **High** | Urdu letters are cut off, including student names | Seen on students and fees |
| UX-06 | Medium | English sentences are laid out right to left, so punctuation moves to the wrong side | Seen on students and users |
| UX-07 | Medium | Very small text on the teacher dashboard: 57 elements below 11 px at phone width | Measured |
| UX-08 | Medium | Syllabus filters have no accessible label: 6 of 6 in one run, 8 of 17 in another | Measured |
| UX-09 | Medium | Small or unnamed controls: 5 small targets on two teacher pages, and 4 unnamed controls on profile settings | Measured |
| UX-10 | Medium | Browser pop-ups confirm destructive actions; they are plain, and most are English only | Source review |
| UX-11 | Medium | Portals use different styles; the student section header uses violet outside the theme | Seen and source review |
| UX-12 | Medium | Teaching resources tiles look clickable but are plain labels | Source review |
| UX-13 | Medium | Printed Urdu names are lost in generated student PDFs | Source review |
| UX-14 | Low | Seven quick links on the teacher dashboard point to parts of the same page that mostly only display data | Source review |
| UX-15 | Low | "Current academic session" shows as missing in one place while a class shows 2026 in another | Seen with demo data |

## Urdu, Arabic and right-to-left layout

| Item | Result |
|---|---|
| Page direction | Set correctly for Urdu and Arabic |
| Navigation, phone menu and dashboard cards | Mirrored and translated |
| Translation files | 642 English keys, 640 Urdu, 726 Arabic |
| Missing in Urdu | 2 keys |
| Missing in Arabic | 81 keys; it also has 165 keys that English does not |
| Text outside the translation system | About 630 likely fixed English strings, by pattern search |
| Pages with the most fixed English | Students, documents, student profile, syllabus, profile settings, branding, subjects |
| Left/right classes that may not mirror | About 160, many in shared menu and sidebar components |

The missing work is mostly in the page code, not in the Urdu file. Nastaliq script also needs more vertical space than the shortened single-line text style gives it.

## Phone layout

**Good:** separate screens for dashboard, students, attendance, fees and student profile; clear cards; reachable navigation.

**Needs work:** two versions of these screens must be kept in step; the teacher portal is dense; wide tables rely on sideways scrolling inside their box.

## Accessibility

**Good:** page language and direction are set, most measured fields have labels, menus use accessible primitives, and focus styles exist.

**Needs work:** UX-07 to UX-10, a skip link (none found in the layouts), charts with text alternatives, and a full keyboard and contrast review.

## Consistency and maintainability

- 608 lines use fixed palette colours instead of theme colours. These are the likely places for dark mode problems.
- `window.confirm` or `confirm` is used in 11 page files.
- Large pages are hard to change safely: `students.tsx` 1,921 lines, `dashboard-widgets.tsx` 1,586, `dashboard.tsx` 1,508, `classes.tsx` 1,184 and `attendance.tsx` 1,085.
- Pages without a route: `admin/admission-applications` and `admin/madrasa-rules`.

## Recommended standards

1. Hide or disable any control that is not connected, and explain why.
2. Use one confirmation dialog that names the item and the consequence.
3. Use one table pattern with search, filters, empty state, error state and a phone card view.
4. Allow no fixed text in pages; add an automatic check for missing keys in all three languages.
5. Use at least 12 px text and 24 px touch targets, with 44 px for main phone actions.
6. Add a page-level error screen so one failing widget cannot blank the whole page.
7. Test each changed screen at 375, 768, 1024 and 1440 px, in English and Urdu, in light and dark mode.

## Screen priority

1. Teacher dashboard and actions
2. Exams and marks (new)
3. Students, attendance and fees in full Urdu
4. Users and staff, after the security fixes
5. Student and parent portals
6. Printed cards, vouchers and results
