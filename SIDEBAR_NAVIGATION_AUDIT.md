# Sidebar and navigation — audit

Date: 25 December 2026. Branch: `shan_darearqam`, starting from commit `caa6074`.
Read with [the implementation report](SIDEBAR_NAVIGATION_IMPLEMENTATION_REPORT.md) and [the test report](SIDEBAR_NAVIGATION_TEST_REPORT.md).

This is the state **before** the change. Items marked *seen in the browser* were reproduced there; the others were read from the code.

## What was already sound

- One list of links, `resources/js/lib/navigation.ts`, with a permission on each link.
- The permissions come from the server (`App\Support\NavigationPermissions`). They only decide what is shown; the routes, controllers and policies check again.
- A test already opened every link as every role.
- No link led to a page that does not exist.

These were kept.

## Problems

### ID cards

| # | Problem | Effect |
|---|---|---|
| 1 | The link was in the Attendance group, and Documents had none | Hard to find |
| 2 | It was called "Student ID Cards" although the page also makes staff cards | Misleading |
| 3 | In Documents, every "Open Card" button led to the same general page, not to that student's card | The button did not do what it said |
| 4 | The Documents list had no page buttons, so students after the first 25 could not be reached. Result cards had the same fault | Students missing |
| 5 | The Documents list also named students who have left | No card can be made for them |
| 6 | The page spoke of printing but had no print button | Feature missing |
| 7 | "Reissue" worked at once, without asking, although the printed card stops working | A wrong click cost a card |
| 8 | No branch filter for those who see the whole madrasa | |
| 9 | The QR code was about 10 mm wide on a printed card | Hard to scan |
| 10 | English words on the card in every language; "S/O" also for girls | |
| 11 | Two database queries for each person on the page | Slow lists |
| 12 | "My ID card" of a student is a PDF, but was opened like a page | A broken window opened |

### Menu

| # | Problem | Effect |
|---|---|---|
| 13 | Two links lit up together, such as "Branding" and "Attendance alerts" on `/admin/settings/attendance-alerts` (*seen in the browser*) | Unclear where you are |
| 14 | With the sidebar narrow, 38 of 56 links were below the edge and could not be scrolled to (*seen in the browser*) | Pages unreachable |
| 15 | No link lit up on a parent's page about a child, on security and appearance settings, on Documents → ID cards, or with an unknown `#part` in the address | |
| 16 | `/admin/admission-settings` had no link | Page hidden |
| 17 | The Academics group had 15 links for an administrator; document pages were spread over three groups; two links were called "Teachers" | Long and unclear |
| 18 | A repeated link was hidden in silence, the phone bar had its own second list, and the breadcrumb its own rules | Three places to keep in step |
| 19 | The group of the open page could not be closed | |

### Phone, tablet, right to left

| # | Problem |
|---|---|
| 20 | The phone menu had no search, let the keyboard move into the page behind it, kept its links reachable while closed, and stayed open when the current page was chosen |
| 21 | On tablets the full sidebar always took 256 px |
| 22 | In Urdu and Arabic: border on the wrong side, tooltips over the menu, icons not mirrored, the account menu laid out from left to right, and the page moving 15 px when a menu opened |
| 23 | Printing a page also printed the sidebar and the header |

## Permissions

- The ID cards page is open to owner, administrator and branch administrator. `attendance.view` belongs to exactly these roles, so it fits and **no new permission was needed**.
- An accountant may open the admission form by its address but is not shown the link. An existing test expects this, so it was left.
- There is no page for guardians, so there is no link for one.

## Left alone

`app-header.tsx`, `app-header-layout.tsx`, `app-sidebar-header.tsx`, `nav-main.tsx` and `nav-footer.tsx` came with the starter kit and are not used. They do no harm and can be removed separately.
