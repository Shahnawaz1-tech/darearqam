# Backups of the whole site

Every night at 02:30 (Pakistan time) the server makes a backup of **every database and every uploaded file**. It needs the
scheduler from [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md), section 5, and nothing else. The platform's owner sees the
backups on the page **Server** and, while the worker from the same section is running, can make one there at any time. If
a night fails, every owner gets an email from `server:watch`, which has a line of its own in the crontab ([section 6](DEPLOYMENT_GUIDE.md)).

A backup holds all records of all people. Whoever can read the folder can read everything, so guard it like the database.

## What is in it, and what is not

| In it                                                                 | Not in it                                      |
| --------------------------------------------------------------------- | ---------------------------------------------- |
| The platform's database, and those of madrasas that have their own    | `.env`, above all `APP_KEY`                    |
| `storage/app/private`: papers, photos, last copies of erased madrasas | The program itself: that is on GitHub          |
| `storage/app/public`: logos and pictures of the website               | `public/build`: `npm run build` makes it again |

**Keep a copy of `APP_KEY` somewhere else.** Without it the saved keys of payment gateways and the two-factor sign-ins in
a backup cannot be read.

They are in `storage/app/private/backups/site`: a folder for each backup, named after its moment, and `files` with the
uploaded files. A file that did not change is kept only once, so a further night needs little space. Do not delete
anything in `files` by hand. A folder without `backup.json` is no backup; it was cut off and goes by itself.

Each one stays 14 days, then one of each week stays until it is 8 weeks old (`config/backup.php`). The newest is never
removed, however old it is.

## Set it up

In `.env`, then `php artisan optimize`:

| Setting                | Value                                                                                                    |
| ---------------------- | -------------------------------------------------------------------------------------------------------- |
| `BACKUP_SECOND_PLACE`  | A folder on **another disk or computer** that is connected to this server, for example `/mnt/backup/dar` |
| `BACKUP_TEST_DATABASE` | The name of an empty database, for example `darearqam_try`                                               |
| `BACKUP_MYSQL_FOLDER`  | Only if the programs `mysqldump` and `mysql` are not found by themselves: their folder                   |

**The second place** gets a copy of each backup, which is read again there. Without it everything is lost when the server
is lost. The folder must exist and belong to the user of the web server. If the disk is not connected, the software makes
no folder in its place; the backup stays on the server and the owners get an email.

**The empty database** is for trying: every Friday at 04:00 the newest backup is brought back into it, compared with the
original, and removed again. Every kept file is read as well. Until that has worked once, nobody knows whether the backups
are of any use. The software refuses a database that is in use or not empty.

```sql
CREATE DATABASE darearqam_try CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL ON darearqam_try.* TO 'darearqam'@'localhost';
```

Then try both, as the user of the web server. As `root` the folders would belong to root, and the nightly work could not
write into them:

```sh
sudo -u www-data php artisan backup:run
sudo -u www-data php artisan backup:try
```

## Bring the site back

This replaces **everything**. For one madrasa that was erased there is
[another way](ERASING_A_MADRASA.md#the-last-backup).

```sh
php artisan down
sudo -u www-data php artisan backup:bring-back                   # lists the backups
sudo -u www-data php artisan backup:bring-back 20261226-023000   # asks for the name of the database
php artisan migrate --force
php artisan cache:clear
php artisan queue:restart
php artisan up
```

- The backup is read and checked first. If anything is damaged or missing, nothing is changed.
- Then what is there now is saved as a backup of its own. You can go back to it the same way.
- After loading, the database is compared with the backup.
- Changed and missing files are put back. Files that came later stay.
- Emails that were waiting at the moment of the backup are sent again.
- A madrasa that was erased after the backup is there again and has to be erased again.

From the second place: `--from=/mnt/backup/dar`.

**On a new server**, when the old one is lost: do sections 1 and 2 of the [guide](DEPLOYMENT_GUIDE.md), with the **old**
`APP_KEY` and the same name for the database. Make the empty database, but do not run `migrate` first. Then
`backup:bring-back … --from=…`, and go on with section 3.

The database is an ordinary file of `mysqldump`, so it can also be loaded without this software:

```sh
gunzip < storage/app/private/backups/site/20261226-023000/darearqam_db.sql.gz | mysql darearqam_db
```

## What this does not do

- It copies to a folder. For a cloud storage such as S3, connect it as a folder or let the server copy
  `storage/app/private/backups/site` there.
- What was entered since the last backup is lost. If a day is too much, let MySQL keep its binary log as well.
- The backup is not encrypted. If the second place belongs to someone else, use an encrypted disk there.
- Records and files are not copied in the very same second. A file that is uploaded in between can be in the backup
  without its record, which does no harm.
