# Super Admin platform: audit and architecture

Date: 26 December 2026. Branch `shan_darearqam`, commit `5945183`. Phase 1 of the Super Admin task. **No application code and no database was changed.**

Section 5 (separate databases) needs your review before any of it is built.

**Update, 26 December 2026: all eight steps of section 7 are built. Step 6, the separate databases of step 7 and the payment gateways of step 8 are switched off.** Sections 1 to 4 describe the state before that. What changed is in sections 9 to 18.

## 1. Summary

- `/platform` is not an empty shell. Approval, suspension, plans, trials, grace days, student limits, hand-recorded payments and a history per madrasa all work on real data, with tests.
- **Missing:** register, edit and delete a madrasa; subscription history; invoices; payment checking and refunds; money figures; domains; separate databases.
- **Nine defects** were found (section 3). The most serious: the only super admin can delete their own account, and then nobody can open `/platform` until someone runs a command on the server.
- **Separate databases are possible but are the largest and riskiest part.** They cut 227 foreign keys and touch how every login works. The other phases do not depend on them, so they should come first.

## 2. What exists today

### Versions

| Part     | Found                                                                                 |
| -------- | ------------------------------------------------------------------------------------- |
| PHP      | 8.4.27 (Laragon)                                                                      |
| Laravel  | 13.44.1                                                                               |
| Inertia  | 3.8 with React 19 and TypeScript                                                      |
| Database | MySQL, one shared database. All 90 migrations have run on `darearqam_db`              |
| Tenancy  | The project's own: a `tenant_id` column, checked by `TenantScope` and `TenantContext` |

### Request by request

| You asked for                                         | Today                                                                               | Verdict                                           |
| ----------------------------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------------------------- |
| **Dashboard**                                         | Counts, registrations by month, largest madrasas, near the limit, by plan. All real | Works; no money figures, no activity list         |
| **Madrasa list**                                      | Search by name, city, email; filter by status and plan; 20 per page                 | Works; cards only, no phone search, no sorting    |
| Register a madrasa                                    | Only the public form `/register/madrasa`                                            | **Missing** for the super admin                   |
| View                                                  | Contacts, usage, plan, payments, history                                            | Works                                             |
| Edit                                                  | Only plan, end date and own limit. Name, phone, email cannot be corrected           | **Missing**                                       |
| Suspend, activate                                     | With a reason, history and email                                                    | Works                                             |
| Delete, restore                                       | Nothing                                                                             | **Missing**                                       |
| Registration number, WhatsApp, country, custom domain | No columns                                                                          | **Missing**                                       |
| Subdomain                                             | `tenants.slug` is unique and serves `/m/{slug}`                                     | Partial: an address, not a subdomain              |
| **Plans**                                             | Create, edit, switch off, delete when unused                                        | Works; monthly price only                         |
| Yearly billing                                        | Nothing                                                                             | **Missing**                                       |
| Plan limits                                           | Students only, enforced on the server in the `Student` model                        | Partial: no staff, branch or storage limit        |
| Assign, upgrade, downgrade, renew                     | By editing the plan and end date                                                    | Works by hand; not kept as separate subscriptions |
| Cancel, subscription history                          | Only lines in the audit log                                                         | **Missing**                                       |
| **Payments**                                          | Record, cancel with a reason, search, month filter, double-send protection          | Works, by hand                                    |
| Invoices, checking, refunds, balances                 | Nothing                                                                             | **Missing**                                       |
| JazzCash, Easypaisa, card                             | Nothing                                                                             | **Missing**                                       |
| **Audit log**                                         | `platform_audit_logs`, shown per madrasa                                            | Partial (defects 7 and 8)                         |
| Super Admin access                                    | Own flag, own middleware, granted only on the server's command line                 | Works; one role only                              |
| Suspended madrasa is shut out                         | Enforced for signed-in pages, the public site, the offline API and message jobs     | Works                                             |
| Domains, database management                          | Nothing                                                                             | **Missing**                                       |

### What to reuse, not rebuild

`Tenant` (the madrasa), `Plan`, `PlanPayment`, `PlatformAuditLog`, `MadrasaLifecycle` (every status and plan change goes through it), `SubscriptionSettings`, `StudentLimit`, `EnforceMadrasaAccess`. On screen: `PlatformPage`, `StateBadge`, `Pager`, `ConfirmDialog`, `ReasonDialog`, `Panel`, `Field`.

The old `madrasas` table is **not** the madrasa registry. It is unused and stays untouched.

## 3. Defects found

"Reproduced" means a throwaway test on an in-memory database showed it. "Code" means read only.

| #   | Severity                     | Defect                                                                                                                                                                                                                                                                                                                                                                                    | Evidence                                                       |
| --- | ---------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------- |
| 1   | **High**                     | The only super admin can delete their own account from Profile. No super admin is left; only `platform:owner` on the server's command line brings one back                                                                                                                                                                                                                                | Reproduced                                                     |
| 2   | **High** before going public | There is no two-factor sign-in, yet Profile says "2FA recommended" and links to a page with only a password form                                                                                                                                                                                                                                                                          | Code                                                           |
| 3   | Medium                       | Profile, "Open dashboard" gives a super admin error 403                                                                                                                                                                                                                                                                                                                                   | Reproduced                                                     |
| 4   | Medium                       | Profile always shows "Verified Account", also for an unconfirmed email                                                                                                                                                                                                                                                                                                                    | Code; the page received `is_verified = false`                  |
| 5   | Low                          | Profile shows an invented number (`#ADM-00` plus the user id) and "Madrasa Workspace" for a person with no madrasa                                                                                                                                                                                                                                                                        | Code, your screenshot                                          |
| 6   | Low                          | Profile uses its own violet colours instead of the design system, and the tabs show scroll arrows                                                                                                                                                                                                                                                                                         | Code, your screenshot                                          |
| 7   | Medium                       | Changes to demo requests and website content are not logged                                                                                                                                                                                                                                                                                                                               | Demo requests reproduced; website content by code              |
| 8   | Medium                       | Plan changes, trial rule changes and new super admins are logged but no screen shows them                                                                                                                                                                                                                                                                                                 | Code                                                           |
| 9   | Medium                       | Deleting a madrasa row is unsafe. Of the 125 links to it, 95 delete the linked records too, 26 (money, hostel, library and similar) refuse, and 4 only clear the link. So a madrasa without money records would lose its students, results and attendance at once, and the audit log would lose the madrasa's name. No screen does this today; it must never become a plain delete button | Counted in the schema; deleting a new, empty madrasa succeeded |

Also out of date: `docs/PROGRESS.md` said the plan payments migration had not run. It has.

## 4. Baseline

Taken before any change, on the in-memory test database.

| Check                                   | Result                                         |
| --------------------------------------- | ---------------------------------------------- |
| Laravel tests (SQLite)                  | 1,272 tests: 1,264 passed, 8 skipped, 0 failed |
| Frontend tests                          | 114 passed                                     |
| Type check                              | Passed                                         |
| Frontend build, into a temporary folder | Passed                                         |
| PHPStan, whole app                      | Fails with 359 older errors                    |
| PHPStan, platform files                 | No errors                                      |
| Migrations on `darearqam_db`            | All 90 have run (status read only)             |

Not checked in this audit: saving on MySQL, a phone, a browser at the five widths you listed, Urdu and Arabic. Your three screenshots were used for the desktop view.

## 5. Separate database per madrasa: design for review

**Approved on 26 December 2026** with way A for the accounts: build it, on copies only. Section 14 says what was built and where it differs from this design.

### 5.1 An earlier decision this changes

On 25 December you were asked whether to split databases (question KK in `PROGRESS.md`). The suggestion on file is to stay shared until there is a public server and tested backups. Your new task asks for the split, so please confirm it.

|                                               | Shared database (now)                       | One database each                                                                              |
| --------------------------------------------- | ------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| A coding mistake shows another madrasa's data | Possible; scopes and tests guard against it | Much harder                                                                                    |
| Back up, restore or remove one madrasa        | Hard                                        | Simple                                                                                         |
| Updates                                       | One migration run                           | One run per madrasa; some may fail while others pass                                           |
| Hosting                                       | Any                                         | Needs a MySQL account allowed to create databases. Many shared hosting plans do not allow this |
| Totals across madrasas                        | One query                                   | Must be collected and stored                                                                   |

### 5.2 What the split touches

Counted on a fresh copy of the schema:

|                                                          | Count   |
| -------------------------------------------------------- | ------- |
| Tables                                                   | 140     |
| Stay in the central database                             | 20      |
| Move to each madrasa's database                          | 120     |
| Foreign keys inside a madrasa's own tables (safe)        | 200     |
| **Foreign keys that would be cut**                       | **227** |
| of these, madrasa tables to `users`                      | 105     |
| of these, madrasa tables to `tenants`                    | 119     |
| of these, others (branches and the old `madrasas` table) | 3       |
| Query-builder joins to `users` or `tenant_user`          | 15      |
| Transactions in the code (each covers one database only) | 194     |

**Central:** users, tenants, tenant_user, tenant_invitations, user_approval_logs, plans, plan_payments, platform_audit_logs, demo_requests, site_settings, notifications, sessions, password_reset_tokens, cache, cache_locks, jobs, job_batches, failed_jobs, migrations, madrasas (old). New subscription, invoice and domain tables also go here.

**Each madrasa:** everything else.

MySQL allows a foreign key between two databases on one server, but then one madrasa could not be moved or restored alone. So those keys should not cross.

### 5.3 Accounts: the decision everything depends on

Today one login can belong to several madrasas, such as a parent with children in two.

| Way                                                                        | Result                                                                                                                                                                                                                                                                                               |
| -------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **A. One central login, with a people list in each madrasa (recommended)** | Login, password and memberships stay central. Each madrasa's database holds a `users` copy of its own people: same id, name, email, phone, photo, never the password. The 105 keys to `users` and most joins keep working. Cost: the copy must be kept in step by one service, with a repair command |
| B. Central login, no copy                                                  | The 105 keys are lost and every list with a person's name needs changing                                                                                                                                                                                                                             |
| C. Separate logins per madrasa                                             | Simple databases, but one person needs several passwords, and the madrasa switcher goes                                                                                                                                                                                                              |

### 5.4 Package

Checked with a dry run on copies of the project's composer files:

| Package                           | Result                                                      |
| --------------------------------- | ----------------------------------------------------------- |
| `stancl/tenancy` 3.10.1           | Installs with Laravel 13 and PHP 8.4                        |
| `stancl/tenancy` 4                | Only development versions are published. Not for production |
| `spatie/laravel-multitenancy` 4.4 | Installs, but creating databases is left to us              |

**Recommended: `stancl/tenancy` 3.10.1**, used only for creating, migrating and switching databases and for queue jobs. Things to know:

- It wants the file name `config/tenancy.php`, which this project already uses. That file holds one setting nothing reads, so it can be replaced.
- Its cache separation needs a store with tags. The project's cache is in the database, which has none. The app uses the cache directly in one place, with the madrasa in the key, so a per-madrasa key prefix is enough; Redis is not required.
- Its file separation should stay off. Uploads already go under `tenants/{id}/`.

### 5.5 How a request finds its database

Every switch of madrasa already passes through `TenantContext::initialize()`: pages, the public site, jobs and the offline API. Database switching is attached there and nowhere else.

1. A signed-in person: from their membership, checked on the server, as today.
2. A visitor: from a **verified** domain in the central table, or `/m/{slug}`.
3. `/platform`: always central.
4. No request value ever names a database. The name is stored centrally when it is created, for example `darearqam_t000012`.
5. No madrasa, no connection: a query fails instead of reading the wrong place.
6. `tenant_id` and `TenantScope` stay as a second lock.

**Links without a login need work first.** Certificate checks, ID card checks, shared attendance reports and offline devices search all madrasas by a code. After the split they need the madrasa in the link or a small central index. Printed ID cards already in use must keep working.

### 5.6 Creating a madrasa

Database creation cannot be undone by a transaction, so it is a job with recorded steps:

`pending → creating → migrating → people copied → first data → ready`, or `failed`.

- Each step can be repeated safely. A failure shows on the madrasa's page with "Try again".
- The madrasa opens only at `ready`.
- A half-made database is never dropped on its own.
- A separate MySQL account creates databases. The website's own account cannot create or drop them.

### 5.7 Moving the existing Dar-e-Arqam data

1. **Back up** `darearqam_db`, restore it into a throwaway database, and compare every table.
2. **Check** the copy for rows that point at another madrasa or at nothing. Report them; fix nothing silently.
3. **Build the madrasa schema** as its own migration set and prove it equals the 120 tables made by today's 90 migrations. The old migrations are not edited.
4. **Rehearse** on the copy: make the new database, copy rows with their ids unchanged, parents before children.
5. **Verify** row counts, checksums, broken references, money totals per student and fund, and that every file on record exists.
6. **Test** with two madrasas: pages, search, exports, files, jobs, offline sync, and refusal of each other's ids.
7. **Move** only with your approval: maintenance mode, fresh backup, the same commands, the same checks.
8. **Keep** the old tables untouched, read by nothing, for an agreed time. A setting per madrasa (`shared` or `own`) says where it lives, so madrasas move one at a time.

**Going back:** before new records are entered, switch the setting back. After that, records made since the move must be copied back, so the checks in step 7 finish before the doors open.

### 5.8 Platform totals

The dashboard counts students across all madrasas in one query today. After the split, each madrasa's counts are written to a small central table by a job and after admissions. This table should be built **with the dashboard**, so nothing is rewritten later.

## 6. Design of the other parts

**Madrasa records.** New columns on `tenants`: registration number (unique), WhatsApp, country, deleted at, deleted by.

**The first administrator.** A new email gets an account and the existing one-time link to set a password; a typed password is also possible and must be changed at first sign-in. An email that already has an account gets an **invitation**. Attaching it directly was an account takeover route closed earlier.

**Deleting.** First a soft delete: hidden, closed, restorable. Permanent deletion only after a waiting period, with a tested backup, the madrasa's name typed and the password given again. Payments and the audit log are kept.

**Subscriptions.** A new `subscriptions` table keeps every period. The columns on `tenants` remain what the app enforces, and only `MadrasaLifecycle` writes both, together. Existing madrasas get one row each.

| Your status | Meaning here                             |
| ----------- | ---------------------------------------- |
| Trial       | Trial running                            |
| Pending     | Waiting for approval or first payment    |
| Active      | Paid period, including the grace days    |
| Expired     | Grace days over: read, not change        |
| Suspended   | Stopped by the super admin               |
| Cancelled   | New: ends on its date and does not renew |

**Invoices and payments.** New invoice tables. `plan_payments` gains an invoice, a state (waiting, verified, refused) and refunds. A payment counts only when verified.

**Gateways.** JazzCash, Easypaisa and cards each need a merchant account, test credentials and a public HTTPS address for their confirmations. None can be honestly tested on this computer. The manual flow is built first with a clean place for gateways; a madrasa sees a gateway only once a test payment with the owner's own keys came through. Built in step 8, section 17.

**Money figures.** Monthly recurring revenue counts active paid subscriptions, a yearly plan as one twelfth. Trials count as zero. Received money comes from verified payments only.

## 7. Suggested order

Your phase numbers are in brackets. Each step ends with tests and a report. The first five need no separate databases, and nothing in them is thrown away by the split.

| Step | Work                                                                                                | Database change                                   |
| ---- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------- |
| 1    | Repair defects 1 and 3 to 7                                                                         | None                                              |
| 2    | Platform layout, shared table, filters; register, edit, soft delete and restore a madrasa [2, 3, 9] | Add columns                                       |
| 3    | Subscriptions, yearly prices, more limits, renew and cancel [5]                                     | Add a table and columns; fill from today's values |
| 4    | Invoices, payment checking, refunds, balances [6, manual part]                                      | Add tables and columns                            |
| 5    | Money figures, activity page (defect 8), reports, platform staff, two-factor (defect 2) [7, 8]      | Add tables and columns                            |
| 6    | Domains and subdomains [4, part]                                                                    | Add a table                                       |
| 7    | Separate databases, rehearsed first [4]; then permanent deletion [3]                                | Large; only after section 5 is approved           |
| 8    | Gateways, when accounts exist [6]                                                                   | Small                                             |

Tests and responsive checks [10] belong to every step.

## 8. Decisions

|     | Question                                                                                         | Suggested                                                                  | Needed before |
| --- | ------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------- | ------------- |
| KK  | Separate databases now, or after the other steps?                                                | After steps 1 to 6, rehearsed on a copy                                    | Step 7        |
| MM  | Accounts after the split: A, B or C in 5.3?                                                      | A                                                                          | Step 7        |
| NN  | May a verified payment move the end date? On 25 December you chose that it never moves by itself | Suggest the new date; the super admin confirms it in the same step         | Step 4        |
| OO  | How long is a deleted madrasa kept?                                                              | 90 days                                                                    | Step 2        |
| PP  | Which limits besides students?                                                                   | Staff and branches; storage later                                          | Step 3        |
| QQ  | More than one kind of platform user?                                                             | Owner, billing, support. Only the owner adds them, after two-factor exists | Step 5        |
| RR  | The real domain, and hosting that may create databases?                                          | Decide before step 6                                                       | Step 6        |
| SS  | Which merchant accounts exist?                                                                   | None assumed                                                               | Step 8        |
| K   | The software's own name and logo (still open). The platform menu shows "Madrasa Dar-e-Arqam"     | A name for the software                                                    | Step 2        |

## 9. Built: steps 1 and 2

### Defects

| #      | Now                                                                                                              |
| ------ | ---------------------------------------------------------------------------------------------------------------- |
| 1      | The last active super admin cannot delete their own account; the button says why. Deleting another one is logged |
| 2      | The false two-factor wording is gone. Two-factor itself came with step 5                                         |
| 3 to 6 | Profile rebuilt on the design system: right link, real email state, no invented number                           |
| 7      | Changes to demo requests and website content are logged with both values, and listed since step 5                |
| 8      | Repaired in step 5: the activity page                                                                            |
| 9      | Deleting never touches the row: see below                                                                        |

### Madrasas

- **Register** (`/platform/madrasas/create`): details, logo, contact, administrator, plan or trial, last day, open now or keep closed. All of it is saved, or nothing.
- **Administrator:** a new email gets an account, with a one-time link or a first password that must be changed. An email that already has an account is **invited** and keeps its password. Parent logins and switched-off accounts are refused.
- **Edit**, with old and new values in the history. Web address and registration number are unique, also against deleted madrasas.
- **Delete** needs the exact name and a reason. The status becomes `deleted`; every record stays. Sign-in, website, offline sync, invitations and jobs stop. **Restore** brings back the earlier status.
- **Cannot be deleted:** a waiting application (turn it down first), and the madrasa whose website is this server's home page.
- **List:** a table that can be sorted, cards on a phone, counts per status, search also by phone, registration number and web address.
- All platform pages share one frame, with the platform's own name instead of a madrasa's.

Rules live in `MadrasaRegistration` (details and administrator) and `MadrasaLifecycle` (status). Both write to `platform_audit_logs`.

### Database

One migration, `2028_01_05_000001_add_registration_and_deletion_to_tenants`: five empty columns on `tenants`. "Deleted by" is in the log, not in a column. See `PROGRESS.md` for where it has run.

### Different from the plan

- "Wait for approval" was left out of the register form: a madrasa you register yourself opens now or stays closed.
- Records are kept **at least** 90 days (`deleted_keep_days` in `config/madrasa.php`). Nothing erases them by itself. Since step 7 the owner can do it after that time; see section 15.
- The platform is called "Madrasa Management" until decision K is made (`platform.brand` in the language files).

## 10. Built: step 3

### Subscriptions

- **History:** the new table `subscriptions` keeps every period: plan, price, first and last day, who wrote it. The columns on `tenants` still decide what a madrasa may do. `MadrasaSubscriptions` is the only class that writes both, always together.
- **Begin:** approving a madrasa writes down its trial; registering one writes down its trial or plan.
- **Change:** another plan, or paying yearly instead of monthly, begins a new period today. A new last day, price or limit corrects the period that runs.
- **Renew:** the same plan, from the day after its last day. After the grace days it begins today. A form sent twice is one renewal. A trial, a madrasa without a plan, and a plan without a last day cannot be renewed.
- **Cancel:** with a last day and a reason. Everything works until that day; then come the grace days and read-only, as for any plan that ends. "Keep the plan" or a renewal takes it back. The owner gets an email for both.
- **Price:** per month or per year, copied from the plan or agreed for one madrasa. A later price change does not touch periods already written down.

### Limits

Students, staff logins and active branches: the madrasa's own number, else the plan's, else the trial's. `PlanLimits` checks them from the models, so every way of adding one is covered, also approving, inviting and switching someone back on.

- The owner, parents and students need no staff place. A stopped login or a closed branch frees its place.
- A smaller plan removes nobody. The form warns when a madrasa already has more.

### Database

One migration, `2028_01_06_000001_add_subscriptions`: the table, three columns on `plans`, two on `tenants`. It writes one line for each madrasa that was ever opened, from what is known today. Earlier plans are only in the log. See `PROGRESS.md` for where it has run.

### Different from the plan

- A payment with a later end date renews a plan. That was already a choice in the payment form; the date still never moves by itself (decision NN).
- Storage was not limited then (decision PP). Built on 27 December 2026, see section 22.
- Nothing changes by itself on a date: a renewal is always the same plan, so no scheduled job is needed.

## 11. Built: step 4

All of this is by hand: no money moves through the software, and no gateway is shown (step 8). It is a register of what madrasas owe and paid, not accounting.

### Invoices (`/platform/invoices`)

- Written on the madrasa's page: what it is for, an optional period, amount, date and "pay by". The owner gets an email. The plan does not change.
- **State** comes from the payments: not paid, partly paid, paid, late, cancelled. Nothing is stored twice.
- A wrong invoice is cancelled with a reason, never deleted. That is refused while money or an unchecked payment is on it.
- Can be printed in English, Urdu and Arabic, with the accounts to pay into while something is still owed.

### Payments

- **The madrasa** has a new page, "Plan and payments" (`/admin/plan`, owner and admin only): plan, usage, invoices, payments, where to pay, and "I have paid" with a transaction number or a photo of the receipt. It works in a read-only madrasa too, so an ended plan can be paid.
- Such a payment **waits** and counts for nothing. The super admin gets an email and a notice on the dashboard, then confirms or refuses it. A refusal needs a reason, which the madrasa sees.
- While checking, the same transaction number on another payment is pointed out, also across madrasas.
- **End date:** the screen suggests the new last day. The field starts empty; the date moves only when the super admin picks one and confirms (decision NN).
- A payment you write down yourself counts at once, as before. All payments from before this step stay confirmed.

### Refunds

- Written down on a payment, all or part of it, with a reason; the money itself is sent by hand. Together they can never be more than the payment.
- A refunded amount is owed again on its invoice. A refund written by mistake is cancelled with a reason.

### Your accounts (`/platform/payment-accounts`)

Bank or wallet details that madrasas see. Every change asks for the password again and is logged with both values. No card number or gateway key is stored anywhere.

`PlanBilling` is the only class that writes any of this. Every step locks the madrasa's row and is written to `platform_audit_logs`.

### Database

One migration, `2028_01_07_000001_add_plan_invoices_and_refunds`: three tables (`plan_invoices`, `plan_refunds`, `platform_accounts`) and nine columns on `plan_payments`. Undoing it stops once any of them is in use, because waiting or refunded money would then count as received. See `PROGRESS.md` for where it has run.

### Different from the plan

- Payment reports belong to step 5, with the other money figures.
- Invoices are written by hand. Nothing writes them on a date by itself.
- The amount of an invoice cannot be changed. For a lower price, cancel its payment and the invoice, and write a new one. A refund alone leaves that amount open.
- A suspended madrasa is closed completely, so it cannot open "Plan and payments". Write its payment down yourself.

## 12. Built: step 5

### Platform staff (`/platform/staff`, defect 2 and decision QQ)

| Role    | May                                                                                                                                                        |
| ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Owner   | Everything. Made only on the server, with `platform:owner`                                                                                                 |
| Billing | See madrasas; renew, change and cancel plans; write, confirm, refuse, cancel and refund payments; invoices; reports                                        |
| Support | See and correct a madrasa's details; demo requests. No price, invoice, payment or report reaches the browser, and the history of a madrasa is left out too |

- The rights are a list of route names in `App\Enums\PlatformRole`. A new route is closed to billing and support until someone adds it there.
- Only the owner adds a person, changes a role or takes it away. Each change asks for the owner's password, and the owner's own two-factor sign-in must be on.
- A new email gets the existing one-time link to choose a password. Someone who already has an account keeps the password. Logins of parents and students, and accounts that cannot sign in, are refused.
- **Billing and support cannot open the platform until their two-factor sign-in is on.** The owner is only reminded, on the overview, so that this update locks nobody out.
- The admins of a madrasa cannot edit or remove the login of someone who also works on the platform.
- Emails: a payment a madrasa sent goes to the owner and billing; a new registration goes to the owner.

### Two-factor sign-in (`/settings/two-factor`)

- For every account, not only the platform: a QR code for an authenticator app, a first code to prove it works, then eight recovery codes. Built on Laravel Fortify, which was already installed. The secret and the codes are stored encrypted.
- Opening the page asks for the password again. The secret and the codes are never part of a page; they are fetched when shown.
- Five wrong codes a minute and thirty an hour are allowed **per account**, so changing networks does not help.
- Switching it on or off sends the holder an email. For people of the platform it is logged too.
- Lost phone: a recovery code; for billing and support the owner can reset it; for anyone on the server `php artisan two-factor:off email`.

### Money figures

On the overview, for the owner and billing. They are counted from the records each time and stored nowhere.

- **Monthly income:** plans that run today in active madrasas, a yearly price as one twelfth, a trial as nothing. Madrasas without a price are counted beside it.
- **Received this month:** confirmed payments less refunds. A payment counts on the day it was paid, a refund on the day it was paid back.
- **Still owed**, and how much of it is late.

### Reports (`/platform/reports`)

For the last twelve months, or up to 36 of your choice: invoiced, received and refunded by month, income by plan, ways of payment, and each madrasa with what it paid and still owes. The payments and refunds can be downloaded as a CSV file. It is a register of payments, not accounting.

### Activity (`/platform/activity`, defect 8)

Everything written to `platform_audit_logs`, with a search, a filter by kind and by day (Pakistan time). Only the owner opens it, and nothing in it can be changed. It also shows what no page showed before: plans, trial rules, website content, accounts, staff, and owners made on the server.

### Database

One migration, `2028_01_08_000001_add_platform_roles_and_two_factor`: four empty columns on `users`. Undoing it stops once someone has two-factor sign-in on, because that account would then open with the password alone. See `PROGRESS.md` for where it has run.

### Different from the plan

- No table with stored totals (5.8). It is only needed once databases are separate, and that is not approved. The figures are counted in one class, `PlatformFigures`, so the source can be changed in one place.
- Madrasas are not forced to use two-factor sign-in. Their people may switch it on.
- The names of madrasa owners and admins are visible to support, because helping them needs that.

## 13. Built: step 6

### Addresses

`PLATFORM_DOMAIN` in `.env` switches it on. **It is empty until the real domain is known (decision RR), and then everything works as before.** With it, every madrasa is at `name.yourdomain`, and may use a verified domain of its own. What the server needs is in [DOMAINS.md](DOMAINS.md).

- A host name that belongs to nobody gets "not found" before any page, sign-in or session. The same goes for madrasas that are waiting, declined or deleted, and for domains that are not proved yet.
- The host name only finds a madrasa. What someone may do there is still decided by membership, so a session carried to another madrasa's address opens nothing.
- At a madrasa's address only its own people and people it invited can sign in, and only that madrasa is there for someone who belongs to several. A registration there is always for that madrasa.
- `/platform`, the software page and the legal pages are only at the main address.
- A closed website shows the sign-in page, never the website of another madrasa. A suspended madrasa stays closed.
- The sign-in page, the browser tab and the installed app carry the madrasa's name and logo.
- Links in the office, admission messages and search engines use the madrasa's own address. `/m/name` keeps working.
- Codes printed on certificates and ID cards always use the main address. At a madrasa's address they answer only for its own papers.

### Web addresses (`/platform/domains`)

Only for the owner of the platform: the address of every madrasa, and the domains madrasas own. A domain is written down, proved with a DNS record of the type `TXT`, and only then opens. Making it the main address is a separate step, because it may not point to the server yet. Every step is in the activity list.

### Database

One migration, `2028_01_09_000001_add_tenant_domains`: one new table. Undoing it stops while a madrasa has a domain. See `PROGRESS.md` for where it has run.

### Different from the plan

- The central routes need no separate database yet: that is step 7 and waits for your approval of section 5.
- A domain is checked once, not again later. Certificates are made on the server, not by the application.
- The logo of a madrasa can have any shape, so the installed app shows the plain mark with the madrasa's name.

## 14. Built: step 7, first half (separate databases, switched off)

Each madrasa can have a database of its own. **`MADRASA_OWN_DATABASES` is off and no madrasa has moved.** The migration ran on `darearqam_db` on 26 December 2026, after a backup. How it works, setting up a server, moving, going back, updates and backups are in [SEPARATE_DATABASES.md](SEPARATE_DATABASES.md).

### What is there

- `TenantContext` opens the right database for pages, jobs, the public website and the offline API. Shared and separate madrasas work side by side.
- Accounts, plans and money stay in the platform's database. Every madrasa has a list of its own people without passwords, so 225 of the 227 links between tables stay real. The two that are cut are `users.branch_id`, which nothing reads any more, and `tenant_user.branch_id`. A branch with people in it still cannot be deleted; the code refuses it now.
- A change that needs both databases is saved in both or in neither.
- Four commands: `madrasa:own-database` (copy, compare, switch), `madrasa:shared-database` (back), `madrasa:migrate` and `madrasa:check` (nightly).
- A new madrasa gets its database from the queue, and stays closed until it is ready. Its page shows the step, and after a failure the owner of the platform can try again.
- Printed certificates, ID cards, enrolled devices and links to attendance reports from before a move keep working.

### Different from the design

- **No package** (5.4). `stancl/tenancy` would have brought its own way of finding the madrasa beside `TenantContext`, which every page and job already uses. About 1,600 lines of our own do the rest, most of them for copying, comparing and checking.
- **No separate account that creates databases** (5.6). MySQL needs the same right for a table as for a database, so a second account would not have taken anything away from the first. The website's account gets rights only on names that begin with the platform's database name.
- **No second set of migrations** (5.7). The tables are copied from the shared database, so they are the same by construction, and compared again before switching. New changes to madrasa tables go in `database/migrations/madrasa`.
- **No file check** (5.7). Files do not move, so their presence on disk is not part of the comparison.
- **Without an active madrasa a query goes to the shared database** (5.5, point 5), where `TenantScope` returns nothing. The old rows of a moved madrasa are still there until they are removed on purpose.
- Totals are kept in two columns on `tenants` for madrasas with their own database, and counted live for the others (5.8).

### How it was tested

- With the setting off, the whole test suite passes: 1,552 tests, 1,546 passed, 6 skipped, 0 failed.
- It also ran once with every madrasa on its own connection, writing down each question to the wrong side. It found two places. One was repaired; the other is set right by the setting itself.
- In a browser on a throwaway site, which found one wrong number (students in the list while a database is being made). Repaired, with a test.
- And once on the tables as they were before this migration. Only the tests of this step and two tests that count the migration files did not pass, and no other code asked for the new columns.
- A restored backup in throwaway MySQL databases, with 2,001 students: moved, compared, used and moved back. 141 office pages were asked for before, after, and after going back. 138 gave exactly the same answer. The other 3 also change without a move: they contain clock times and random codes. Of the 141, 99 open for that account; the rest answer with a redirect or a refusal. The throwaway databases were removed afterwards.

### Not done, and not tried

- Removing the old rows of a moved madrasa from the shared database, while that madrasa stays in use. When it is erased they go too (section 15).
- A MySQL account with rights only on the names in the guide. The rehearsal used this computer's own account.
- Many madrasas at once, and a server with real traffic.

## 15. Built: step 7, second half (erasing a madrasa for good)

A madrasa that was deleted at least 90 days ago can be erased by the platform's owner, with a reason, its name typed and the password again. **No madrasa was erased, and no migration was needed.** What goes, what stays, the last backup and the way back are in [ERASING_A_MADRASA.md](ERASING_A_MADRASA.md).

### What is there

- Two new states of a madrasa: `erasing` and `erased`. Both are off the lists, like `deleted`, and closed for everyone. Restoring is not possible from there.
- `MadrasaBackup` saves each row and each file that will go, reads them back and compares them. `MadrasaEraser` erases, in the queue job `EraseMadrasa`. `MadrasaReturn` and the command `madrasa:bring-back` put a madrasa back.
- `MadrasaRows` says which rows are of which madrasa. Moving to an own database, the backup and the erasing all ask it, so they always mean the same rows.
- The madrasa's page shows the waiting time, the work, a failure with "Continue", and where the last backup is.

### Decisions made while building

- **Accounts go too**, when nobody else needs them. Otherwise names, emails and photos of a whole madrasa would stay behind without a purpose.
- **The madrasa's name stays**, because invoices and payments are about it. Its web address, registration number and domains become free.
- **The software never deletes the last backup.** How long to keep it is the owner's decision.
- **A second worker cannot disturb the first.** The queue hands a job out again after 90 seconds although the work may take longer. The second worker now leaves it alone, also when a new madrasa gets its database.

### How it was tested

- 14 new tests: wrong roles, a wrong name or password, too early, neighbours, shared people, a damaged backup, a failure before and after the records go, continuing, and coming back.
- The whole suite: 1,566 tests, 1,560 passed, 6 skipped, 0 failed. 117 frontend tests passed, and static analysis has the same 359 old messages.
- On MySQL in throwaway databases, with a restored backup, 2,001 students and a neighbour with rows in 31 tables: erased, brought back and compared, in the shared database and with an own one. Every row of the neighbour stayed the same. The databases were removed afterwards.
- In a browser on a throwaway site, in English, and in Urdu also at 375 px: a madrasa's owner is refused, a wrong name and a wrong password are refused, the work, a real stop because the database file was locked, "Continue", and the finished page.

### Not tried

- A madrasa with many gigabytes of files, and a real server.

## 16. Checked and repaired: the whole area on every screen size

26 December 2026. Every page of `/platform`, and the madrasa owner's page "Plan and payments", was measured at 320, 375, 768, 1024 and 1440 px. Every button was pressed and every link followed (54, all open).

**Repaired**

| Fault                                                                                                                      | Now                                                                                                                              |
| -------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| Payments, invoices, activity and domains needed a "Search" button, other lists did not                                     | All lists filter while you type or choose. A date or word waits for the last key                                                 |
| Demo requests had no filter, no search, no message after saving, and could be pressed twice                                | Status with counts, search in name, person, city, phone and email, a message, and buttons that wait                              |
| A page about a madrasa being erased or getting its database stood still until it was refreshed by hand                     | It asks again every 5 seconds until the work is done, then stops asking. The owner's waiting page does the same every 10 seconds |
| Overview, madrasas, payments, invoices, activity, demo requests and "Plan and payments" showed old figures while left open | They ask again every minute. Reports keep their "Show" button                                                                    |
| At 320 px a label stuck out of its card on the domains page, and feature names were cut on the website page                | Both wrap                                                                                                                        |
| Small links in the path at the top, on the overview and on demo requests were 16 to 22 px high                             | At least 24 px                                                                                                                   |
| Two "main" landmarks inside each other, on every page that uses the shared page frame, also in the madrasa area            | One                                                                                                                              |
| The bar under a figure over its limit was green while the figure was red                                                   | Both red                                                                                                                         |

**Not changed**

- The refresh only reads. It does not extend or save the session, and a running refresh is dropped when a new filter result arrives.
- No migration, no new route and no new right. The demo request filter is on the page only the platform's own people can open.
- The madrasa's own dashboard has the same kind of small faults (a search field and icon links without a name, links 16 px high), and about 20 pages of the madrasa, teacher and student areas have a second "main" landmark of their own. They are not part of this area and were left as they are.

## 17. Built: step 8, online payments

26 December 2026. A madrasa can pay an invoice with Safepay (cards), JazzCash or Easypaisa. **All three are off.** Each one needs the owner's own merchant account, its keys and a test payment. What to do, what happens and what was read are in [ONLINE_PAYMENTS.md](ONLINE_PAYMENTS.md). Bank transfer and wallets by hand work as in section 11.

- **One rule for every gateway:** this server asks the gateway, and only that answer counts. The payer coming back, Safepay's call and the regular check all lead to the same locked step, which writes a payment once.
- **You chose** that a confirmed payment counts at once and moves the last day by itself, to the end of the invoice's period. This replaces "never by itself" (section 8, NN) for online payments only. A payment written down or confirmed by hand still moves nothing on its own.
- **What does not fit is not counted:** another amount, currency or payment is marked for a look. JazzCash may not repeat the amount in its answer; there it is protected by our signature on the form. Money for an invoice that was cancelled or paid in the meantime waits in the list of payments.
- **Test payments** of the platform's owner prove the keys and are never income. A gateway can be switched on only with real keys that a test payment came through with. New keys switch it off again.
- **Keys** are encrypted, asked for with the password, open to the platform's owner only, and never sent to a page or written to a log.

One migration, `2028_01_11_000001_add_online_payments`: two new tables, `payment_gateways` and `plan_checkouts`. Nothing old changes. Undoing it stops once either is in use. See `PROGRESS.md` for where it has run. Until it has run, the page says so and everything else works as before.

### Tests

- 42 new tests: wrong roles, another madrasa's invoice, wrong signature, made-up returns, a wrong amount, currency or payment, the same confirmation many times, an invoice cancelled or paid in the meantime, silent gateways, keys on pages and in logs, a madrasa with its own database, and a server without the new tables.
- The whole suite: 1,609 tests, 1,603 passed, 6 skipped, 0 failed. 117 frontend tests, types, lint and build passed; static analysis has the same 359 old messages.
- On MySQL 8.0 with a restored backup in the empty database `darearqam_test`: the migration run, undone and run again, no old table changed; eight confirmations at the same moment gave one payment, one new period and one log line; undoing it refused once in use. The database was emptied afterwards.
- In a browser on a throwaway site, with **a small stand-in for the three gateways on the same computer**: keys, a wrong key, test payments, on and off, paying with all three, cancelling, a refused wallet, too little money, a signed and a wrongly signed call, and a payment found by the regular check. In English and Urdu, both pages without sideways scrolling at five widths from 320 to 1440 px.
- The local site, reading only, without the new tables: no server error for any of the six accounts, and 142 compared tables unchanged.

Found this way and repaired: a wrong key told the owner to "pay into an account"; the message of one form was still there in the next one; the sample mobile number was turned round in Urdu; the email about a payment that does not fit opened a list without it.

### Not tried, and open

- **No real gateway was called, not even a test system.** That needs the owner's accounts.
- **JazzCash and Easypaisa** show their guides to merchants only. Their part follows public programs that use them, and the page says so. Their test payment shows whether it is right.
- The webhook of Safepay needs the website on a public HTTPS address. Without it the regular check finds a payment within minutes.
- Refunds are made in the gateway's account and then written down, as before.

## 18. Built: ready for a public server, part 1

26 December 2026. No migration. How to set up a server is in [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md). Part 2, daily backups, is section 19.

### Found and repaired

- **GitHub had never run a test.** Every run stopped after two seconds at the format check, because of 85 older files. The workflow now checks format, types and pages, and runs every test on SQLite and on MySQL 8.0. The older files stand in two lists (`format-later.ts`, `pint.json`) and the older static analysis messages in `phpstan-baseline.neon`; new ones fail.
- **A password-reset email could carry a foreign address.** The site answered to any host name and wrote it into the link. Now only `APP_URL` and the madrasas' own addresses are answered on a public server.
- **Reasons were hidden on a public server.** With `APP_DEBUG=false` people read "Unprocessable Content" instead of our own sentence, in a window over the page. Now the reason appears as a message in their language, and the form keeps what was typed.
- **The example settings could not send any email:** `MAIL_SCHEME=tls` is refused by the mail library. It is `smtp` now, with a note.
- Four test files worked only on SQLite, and three others left the wrong connection behind on MySQL.

### New

- **Security headers** with every answer, and a content security policy: a script that gets into a page as text does not run. Only the page that opens a payment gateway may send its form there.
- **The page Server** (`/platform/server`, owner only) and `php artisan server:check`: 17 points in plain words, from https to the last sign of life of the daily work. The overview says how many must be put right. They only look; no key or password is ever shown.
- **Pages for errors** in English, Urdu and Arabic.

### Not tried, and open

- **No real server, https, proxy or email provider.** The guide has not been rehearsed.
- The new workflow has not run on GitHub yet; that needs a push.
- ~~Nobody is told when something breaks.~~ Built, see section 20.
- The camera for QR attendance was not tried with the new headers on a real phone.

## 19. Built: ready for a public server, part 2 (backups)

26 December 2026. No migration. Setting up, and bringing the site back, is in [BACKUPS.md](BACKUPS.md).

### New

- **Every night** `backup:run` saves each database and each uploaded file, checks what it wrote, copies it to a second place if one is named, and removes old ones: 14 days, then one of each week for 8 weeks. The newest is never removed.
- **Every week** `backup:try` brings the newest one back into an empty database, compares it with the original and removes it again. It refuses a database that is in use or not empty.
- **`backup:bring-back`** puts the whole site back. Only on the server, only while the site is closed, only after the name of the database was typed, and only after what is there now was saved as a backup of its own.
- **The page Server** lists the last backups, says for each whether it is at the second place and whether it was tried, and has a button for one more. Nothing can be downloaded or brought back from the page.
- **If a night fails**, every owner of the platform gets an email in their language, without the cause, because that can hold people's data. The cause is in the log. Since part 3 this email comes from `server:watch` (section 20), so it also arrives without a worker.

### How it is built

- `DatabaseCopy` uses MySQL's own programs. The account is given in a file only the server's user can read, never on the command line. `BackupPlace` keeps the folder, `SiteBackup` does the work, `MakeSiteBackup` is the button's job.
- A backup counts only once its `backup.json` is written, and that is written last.
- An uploaded file is kept once, under its checksum. A list that is damaged stops the clean-up, so good files are never taken for old ones.

### Not tried, and open

- The second place was only a folder on the same computer, and the work was never tried with many gigabytes.
- `BACKUP_SECOND_PLACE` and `BACKUP_TEST_DATABASE` have to be set on the real server. Until then the page Server says so.
- Backups are not encrypted, and there is no direct connection to a cloud storage.

## 20. Built: ready for a public server, part 3 (alerts)

26 December 2026. No migration. Setting up is in [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md), section 6.

### New

- **`server:watch`**, every five minutes, looks at six points that can break by themselves: database, daily work, work in the background, folders, free space and backups. What stays broken is told to every active owner of the platform by email, in their language, once, again after a day, and once more when it is in order.
- **Errors of the software** are collected by kind and place, without their message, and sent at most once an hour. The page Server lists those of the last 7 days.
- **A button for a test email** on the page Server. It goes only to the owner who presses it, and is switched off with the reason where no email leaves the server.
- **`/up`** also says no when the database does not answer or `server:watch` has stopped, for a service outside.
- **Every email in Urdu and Arabic** now runs from right to left, and its fixed parts (greeting, closing words, the line under the button) are translated. They were English before.

### How it is built

- `ServerWatch` relies on nothing it watches: it has a crontab line of its own, sends without the queue, and keeps its notes in files under `storage/framework/watch`. The owners' addresses are kept there too, encrypted, for the time when the database does not answer.
- Something must stay broken for two looks in a row, so a restart is told to nobody. If an email cannot be sent, the same news is tried again five minutes later, and the page Server says so.
- `ServerErrors` keeps at most 100 kinds for 7 days. The address of a page is kept as its pattern, `students/{student}`, never with a number.
- On a developer's computer (`APP_ENV=local`) nobody is told anything.

### Found and repaired while trying it

- The confirmation of the test email never appeared: the page's list of errors was called `errors`, the name under which every page gets what was wrong with a form. It is called `failures` now.
- The reason why a backup by button was refused was not shown either; it is now.

### Not tried, and open

- No real email provider and no real crontab. In the throwaway copy the emails went to a small mail server on the same computer.
- If the whole server is gone, only a service outside can tell. Which one is the owner's choice.
- Emails are the only way. There is no SMS or WhatsApp for alerts.

## 21. Built: reminders about plans and invoices, and safer packages

27 December 2026. No migration.

### New

- **Madrasas are told in time.** Until now only a line on their own pages said that a plan ends, and only in its last 7 days; whoever did not sign in learned it when the records could no longer be changed. Every morning at 9 (Pakistan) `SendPlanReminders` now emails the active owners of a madrasa:

| When                                                           | What                                                      |
| -------------------------------------------------------------- | --------------------------------------------------------- |
| 30 days before the last day, only where a year is paid at once | The plan ends soon                                        |
| 7 days and 1 day before the last day of a trial or plan        | It ends soon                                              |
| The day after, while the grace days run                        | It has ended, and from which day records can only be read |
| When the grace days are over                                   | Records can only be read now                              |
| The day after an invoice had to be paid                        | What is still to be paid                                  |

- Each of them is told **once** for each last day or invoice, and stands in the history of the madrasa and on the page Activity as done by the software. A renewed plan begins anew.
- Nothing is sent to a madrasa that is not active or was cancelled, that ended more than 14 days before (counted from the end of the grace days), or for an invoice that was due more than 14 days ago or has a payment waiting for our check.
- **A weekly look for known security problems** in the installed packages, on GitHub (`packages.yml`). It begins when the file is on `main`.

### How it is built

- `PlanReminders` only reads the plan and the invoice. The entry in the log is the memory: it is written under the madrasa's lock together with handing over the emails, so two runs at once tell it once, and what could not be handed over is tried again the next morning.
- A morning that was missed is made up for. Each madrasa's own time zone decides which day it is there.

### Found and repaired

- **Emails about a madrasa, a plan, a payment or two-factor sign-in were not in the reader's language.** Their Urdu and Arabic texts existed, but nothing said which language to use when an email is sent from the queue, so they came in the language of the server. Now it is the reader's own language, else that of their madrasa. Password and confirmation emails follow the same rule.
- **67 known security problems in 15 PHP packages**, some of them serious, among them Laravel 13.44.1 and Fortify 1.44.0 (sign-in). Only these packages and what they need were updated: Laravel 13.49.0, Fortify 1.45.0. `composer audit` finds nothing now.

### Not tried, and open

- No real email provider and no real crontab; in the throwaway copy the emails went to a file.
- `vite-plus`, the tool that builds the pages, has a known security problem of its own. The live site does not use it; do not open `npm run dev` to a network. The repaired version is outside the range allowed here and needs an update of its own.
- An invoice is still written by hand. The limit on storage (decision PP) is built, see section 22.

## 22. Built: room for files

27 December 2026. Migration `2028_01_12_000001_add_storage_limits`: four empty columns (`plans.storage_limit`, `tenants.storage_limit_override`, `tenants.storage_bytes`, `tenants.storage_counted_at`). It changes no row.

### New

- **A limit for files, in GB**, on each plan, for free trials, and for a single madrasa. It works like the limits for students, staff and branches: the madrasa's own number first, then the plan, then the trial. **Empty means no limit, and everything is empty until the platform's owner enters a number.**
- **When it is full, only new files are refused**, with the reason at the field of the file. Everything else keeps working. No file is ever deleted because of a limit, also when a smaller plan is chosen.
- The madrasa sees what is used on **Plan and payments**, the platform on the page of the madrasa. Whoever has used 90% stands on the platform's overview, in the list that showed only students until now.
- **The owners get an email at 90%**, once a month at most, with the reminders of 9 in the morning. It stands in the history as done by the software.

### What counts

| Counts                                                                                                                                                             | Does not count                                                                                    |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------- |
| Photos and papers of students, papers of applications, homework and answers, leave papers, bills of expenses, pictures and books of the website, logo and QR codes | Proofs of payment sent to the platform, people's own profile photos, backups, the database itself |

- **Families never meet the limit.** Their online application always arrives, and its files count.
- A madrasa can always send a proof of payment, also when it is full.

### How it is built

- `EnsureStorageRoom` looks at every request with a file, on every page, before the form does. A new form with a file is limited without doing anything. The few that are not (platform, profile photo, proof of payment, families, the CSV of Wifaq results) are listed there with the reason.
- `MadrasaStorage` keeps a running total. Room is asked for and taken in one step in the database, so two uploads at once cannot both take the last of it. What the form then refuses is given back.
- Looking through all files is too slow for every upload (about half a second for 3,000 files on the development computer). It is done at 01:30 (Pakistan) by `madrasa:count-files`, and before an upload is refused, so deleted files make room at once.
- Between two counts the total can be a little off: a replaced picture still counts until the night, pictures are made smaller when they are saved, and papers copied when an applicant becomes a student are counted at night.
- A test fails when somebody adds another place that saves files in a madrasa's folder, or a form outside the check, until it is looked at.

### Found and repaired

- **A student lost the answer to homework when it was refused.** The window closed and the text was gone, without a word, also for a file that was too large or of a wrong kind. It stays open now and says why.

### Open

- Not tried on MySQL; the server was not running on this computer.
- Papers of rejected applications can never be removed, so they keep their room. A button for that was offered and not chosen.
- Many false applications could fill the room of a madrasa. The limits on sending applications slow that down, and the platform can give more room at once.
