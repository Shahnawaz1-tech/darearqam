# Erasing a madrasa for good

Status: built and tested on throwaway data. Nothing is erased by itself. No real madrasa
has been erased.

## The steps

| Step             | Who and where                                                            | What it does                                                       |
| ---------------- | ------------------------------------------------------------------------ | ------------------------------------------------------------------ |
| 1. Delete        | Platform owner, on the madrasa's page                                    | Closes it and hides it. No record is lost, and it can be restored. |
| 2. Wait          | At least 90 days (`deleted_keep_days` in `config/madrasa.php`)           | Nothing. "Restore" keeps working.                                  |
| 3. Erase         | Platform owner: reason, the madrasa's name typed, and the password again | The queue makes a last backup, checks it, and erases the madrasa.  |
| 4. Remove backup | Someone with access to the server, when nobody needs it any more         | Deletes the backup folder. Only then is the data really gone.      |

People with the roles billing and support cannot do step 1 or 3.

## What goes and what stays

Erased:

- Every record of the madrasa: students, guardians, attendance, fees, results, Hifz,
  syllabus and so on.
- Its own database, if it has one, and its old rows in the shared database.
- Its files, and its settings, contact details, web address and domains. The web address,
  the registration number and the domains are free for others afterwards.
- The accounts of its people. An account **stays** when the person works on the platform,
  belongs to another madrasa, has applied for one or is invited by one, or is named in the
  records of another madrasa.

Kept:

- The madrasa's name, city and country, because its payments are about it.
- Subscriptions, invoices, payments with their slips, and refunds.
- The platform's own history. A detail that was changed there earlier, such as a phone
  number, stays readable in it.

## Why it cannot go wrong halfway

- The backup is written, read back, and compared with the records, value for value. A
  difference stops everything, and nothing is erased.
- Everything in the platform's database goes in one transaction. Before it is saved, the
  rows of **all other** madrasas are counted in each table. One row too few undoes it all.
- If a row of another madrasa points at something of this one, nothing is erased, and the
  log says which table it is.
- Files and the madrasa's own database go last. If that stops, the page says so and shows
  "Continue". The records are not erased a second time, and the same backup is used.
- If it stops earlier, the madrasa is simply "deleted" again and can be restored.
- A database is removed only when its name ends with this madrasa's number and it says
  itself that it belongs to this madrasa.

The background worker must be running, as for a new madrasa. The cause of a failure is in
the server's log only, because a database message can contain people's details.

## The last backup

It is a folder in `storage/app/private/backups`, for example
`madrasa-000007-20270401-081500`. The madrasa's page shows its name.

- `rows/`: a compressed text file for each table, one record on each line.
- `files/`: the madrasa's files and the photos of its people.
- `backup.json`: what must be in it, with a checksum for each table and file.

It contains everything about the madrasa's people, also the hashes of their passwords. Copy it to
a safe place, and delete it when nobody needs it any more. How long to keep it is a
decision of the platform's owner; the software never deletes it. A folder without
`backup.json` is left over from work that was cut off, and can be deleted.

Not in it: sign-in sessions and the notifications of the bell.

### Bringing a madrasa back

Only on the server:

```bash
php artisan madrasa:bring-back backups/madrasa-000007-20270401-081500
```

Everything comes back with the same numbers, and is compared with the backup before it is
saved. The madrasa is then "deleted" as before step 3: closed, until the owner restores it
on its page. What someone else has taken since stays theirs, and the command names it: an
email, the web address, the registration number or a domain.

A madrasa that had its own database gets one again, so `MADRASA_OWN_DATABASES` must be on.

## Rehearsed

On MySQL, on 26 December 2026, with a copy of this project's data, 2,001 students and a
neighbour with rows in 31 tables:

- Erasing took 6 seconds in the shared database and 11 seconds with an own database.
- All rows of the neighbour were the same afterwards, value for value.
- After bringing it back, each table with its records was the same as before. Only the
  madrasa's own line (its status) and the platform's history had changed.

Not tried: a madrasa with many gigabytes of files, and a real server. The work may take 30
minutes; what takes longer is stopped and can be continued.

## What this does not do

- The nightly [backups of the whole site](BACKUPS.md) from before still contain the madrasa.
  They go by themselves within 8 weeks, also at the second place. The madrasa's last backup
  is one of the files in them, so it is really gone 8 weeks after you delete its folder.
  Backups you made by hand must be deleted by hand.
- The madrasa's people get no message when it is erased. They got one when it was deleted.
