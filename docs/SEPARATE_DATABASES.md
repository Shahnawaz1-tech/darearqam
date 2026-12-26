# A separate database for each madrasa

Status: built and switched off. As long as `MADRASA_OWN_DATABASES` is not `true`,
every madrasa works in the shared database, as before. No madrasa has been moved.

## How it works

| Where                                      | What                                                                                                                                                                                                                                                   |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| The platform's database (today's database) | Accounts and passwords, who belongs to which madrasa and with what role, madrasas, addresses, plans, subscriptions, invoices, payments, activity of the platform, notifications, sessions, jobs. Also the records of every madrasa that has not moved. |
| A madrasa's own database                   | Its 120 tables: students, guardians, attendance, fees, results, Hifz, syllabus, library, hostel and so on. Also a list of its people, and one row for the madrasa itself.                                                                              |

- **One sign-in.** Accounts and passwords exist only in the platform's database. A
  madrasa's database has a copy of its own people's name, email, phone and picture, so
  that "teacher of this class" is a real link. The copy never has a password. It follows
  each change by itself, and `madrasa:check` repairs it every night.
- **Shared and separate madrasas work side by side.** Each one is moved alone.
- **The madrasa decides the database, never the request.** After the sign-in the
  software looks up which madrasas the person belongs to, and opens the database that is
  written down for that madrasa (`tenants.database_name`). No address, form or header can
  name a database.
- **No outside package.** The audit suggested `stancl/tenancy`. All pages, jobs and links
  already went through one place (`TenantContext`), so a small layer there was enough
  and nothing else had to be rebuilt. It is `App\Tenancy\MadrasaDatabases`.
- **Links without a sign-in** (certificate, ID card, a device without a connection)
  are found with a list of hashes in the platform's database (`madrasa_codes`). The code
  itself is not kept there.
- **Saving in both databases.** A new parent account belongs to the platform, the
  student to the madrasa. Both are saved or neither. Between the two there is a moment
  in which a lost connection would leave the madrasa's side saved alone.

## Setting it up on a server

1. Make a backup, and try to restore it somewhere else.
2. A madrasa's database is called after the platform's, with the madrasa's number:
   `darearqam_db_t000007`. MySQL's administrator lets the website's account make and use
   databases with such names, and no others:

    ```sql
    GRANT ALL PRIVILEGES ON `darearqam\_db\_t%`.* TO 'website'@'localhost';
    ```

    Replace `darearqam_db` by the name of the platform's database. Many shared hosting
    packages do not allow this. There, make each database by hand under exactly that name,
    and give the website's account all rights on it, before registering the madrasa.

3. In `.env`: `MADRASA_OWN_DATABASES=true`.
4. `php artisan migrate`, then `php artisan config:cache`, and restart the queue worker.
   The worker and the scheduler must be running: a new madrasa gets its database from the
   queue. Making the 120 tables took 10 to 20 seconds in the rehearsal. On a server where
   it takes longer than 90 seconds, raise `DB_QUEUE_RETRY_AFTER`.

Never set `MADRASA_OWN_DATABASES` back to `false` while a madrasa has its own database.
Such a madrasa then shows an error. It does not show its old records.

## A new madrasa

Registering or approving a madrasa starts a job that makes its database. The madrasa
stays closed until the job is finished. Its page at `/platform` shows the step. If the job
fails, the platform's owner sees that too, with a button to try again. The reason is
in the log, because a database message can contain people's details.

## Moving a madrasa that already works

```bash
# 1. Any time: copies and compares, and changes nothing for the madrasa.
php artisan madrasa:own-database 7

# 2. In a quiet hour, after a backup.
php artisan down
php artisan madrasa:own-database 7 --again --switch
php artisan madrasa:check
php artisan up
```

`7` is the madrasa's number; its web address works too. Step 1 says how long step 2 takes.

It is switched only when all of this is true:

- No row of the madrasa points at something of another madrasa. Such rows are listed, and
  someone has to decide about them. Nothing is repaired silently.
- Each table has the same structure and the same number of rows.
- Every value of every row is the same.
- The total of every amount is the same.
- Every link points at a row that exists.

The rows in the shared database are not changed or deleted.

In the rehearsal on this project's own data, with 2,001 students, step 2 took 12 to 28
seconds.

### The way back

```bash
php artisan down
php artisan madrasa:shared-database 7
php artisan up
```

This works only while both sides are still the same. After the first new or changed
record it refuses, because that record exists nowhere else. From then on the way back is
the backup.

To look at the madrasa's pages before everybody can, close the website with
`php artisan down --secret=a-long-word` and open `/a-long-word` in the browser. Do not open
the ID card page then: it gives out card numbers, which already counts as a change.

## Every update of the software

```bash
php artisan migrate --force
php artisan madrasa:migrate
```

A change to a madrasa's tables goes in `database/migrations/madrasa`. The first command
brings it to the shared database, the second to all others. If one fails, the others still
get it, and the command says which one failed. Run it again after solving the cause.

## Every night

`madrasa:check` runs at 03:30 once the setting is on. It looks for missing tables, other
structure and links to nothing, and brings the lists of people, the numbers on the
platform's pages and the codes up to date. It ends with an error when it finds a problem.

## Backups

Back up **every** database whose name begins with the platform's name, at the same moment:

```bash
mysql -N -e "SHOW DATABASES LIKE 'darearqam\_db%'" | while read -r name; do
  mysqldump --single-transaction --routines "$name" | gzip > "$name-$(date +%F).sql.gz"
done
```

Restoring one madrasa alone is now possible. Run `madrasa:check` afterwards, because
people may have joined or left since the backup.

## What this does not do

- Files (photos, documents) were already in a folder for each madrasa and stay there.
  They are not moved, and their presence on disk is not checked.
- The old rows of a moved madrasa stay in the shared database. Removing them is a
  separate decision, not built yet. Until then a backup of the shared database still
  contains them. When the madrasa is erased for good they go too; see
  [ERASING_A_MADRASA.md](ERASING_A_MADRASA.md).
- `student-files:secure-uploads` and `student-files:restore-public` refuse to run once a
  madrasa has its own database. They only know the shared one.
- All databases are on one server and are opened with one account. This protects against
  a mistake in a query, and allows one madrasa to be backed up, restored or deleted alone.
  It does not protect against someone who has the website's own database password.

## Not tried yet

- A MySQL account with only the rights from "Setting it up on a server". The rehearsal
  used the local account, which has all rights. Try it on the server with an empty
  platform first.
- Many madrasas moving or being registered at the same moment.
