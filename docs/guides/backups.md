---
id: GUIDE-backups
title: How to back up and restore an install
type: guide
status: current
owner: devops-engineer
created: 2026-12-28
updated: 2027-01-01
related: [TASK-0200, TASK-0201, ADR-0011, ADR-0007]
tags: [backups, restore, operations]
---

# How to back up and restore an install

## When to use this

- Setting up an install: the password, the time and the copies off the server.
- Going back to an earlier state, or moving an install to another server.

The commands run in the folder of the CRM, as the user the site runs as.

## What happens by itself

With the scheduler running, `crm:backup` runs every day. A backup is one zip file in
`storage/app/backups` with the database, the uploaded files and documents, the keys of
the Claude connection and `.env`. No web address leads to it.

- Kept: every backup for 2 days, then one a day for 14 days, then one a week for 8
  weeks (`config/backup.php`).
- **Admin, Backups** lists them, makes one on request, and shows what went wrong in the
  last run. Who may see that page is also notified of a failure, and so are the
  addresses in `QUEUE_FAILED_ALERT_MAIL_TO`.
- Every backup is read back before it counts.

## Set up

1. Set a password in `.env`, in quotes, and **keep it outside the server too**. Without
   it nobody can open the backups.

    ```ini
    BACKUP_PASSWORD="..."
    ```

2. The time is `BACKUP_TIME`, 02:15 UTC unless set. Choose one at night for the
   business. An empty value switches the daily backup off.
3. Copies off the server: connect **Amazon S3** under Admin, Connections. The page has the
   steps at Amazon. Use a bucket in the region of the install (ADR-0007): Sydney,
   `ap-southeast-2`, for Australia. Cloudflare R2 and Backblaze B2 work too, with their
   endpoint. Without a password nothing is copied.
4. Run `php artisan optimize`, then `php artisan crm:backup`.

### How the copies work

- Each daily or requested backup is copied, along with any that is missing there. The
  backup before a deploy follows with the next daily run, so storage that is down does not
  stop a deploy.
- S3 is optional. Under Admin, Backups, administrators choose "On this server only" or
  "On this server and in Amazon S3"; a connected bucket is used unless they choose the
  first. Copies that are already there then stay, and can still be restored.
- The copies are kept as long as the ones on the server. Other files in the bucket are
  not touched.
- A copy that fails counts as a failed backup: it shows on the page, and people are told.
- `BACKUP_DISK` in `.env` names a disk of `config/filesystems.php` to use instead of the
  connection.

## Go back to a backup

```bash
php artisan crm:restore                             # the list
php artisan crm:restore crm-20261228-021500.zip
```

The command checks the backup, asks, closes the CRM, backs up what is there now, puts the
database, files and keys back, brings the database up to the version of the code, and opens
the CRM. `.env` stays as it is. Backups that are only off the server are fetched. When it
stops halfway, the CRM stays closed; fix the cause and run it again.

Use `--stay-closed` to look at it before others do.

## When the server is lost

The connection to the storage was in the lost database, so the new server needs the keys
in `.env` until the backup is back.

1. Set the server up as below, with the password of the backups in `BACKUP_PASSWORD`.
2. Add `BACKUP_DISK=s3`, `AWS_BUCKET`, `AWS_DEFAULT_REGION`, `AWS_ACCESS_KEY_ID` and
   `AWS_SECRET_ACCESS_KEY`; for another storage than Amazon also `AWS_ENDPOINT` and
   `AWS_USE_PATH_STYLE_ENDPOINT=true`. Run `php artisan optimize:clear`.
3. `php artisan crm:restore` lists the backups there; restore one by its name. If the
   connection uses a folder, download the file at the storage and restore it by its path.
4. Remove those lines again. The restored connection takes over.

## Move to a new server

1. Set the server up and bring the code, the same version or a newer one, with an empty
   database and a `.env` that has its sign-in.
2. Copy the backup there and run `php artisan crm:restore /path/to/backup.zip`.
3. It stops because `APP_KEY` differs, and says where it put the `.env` of the backup.
   Copy `APP_KEY` and the `VAPID_*` values from it, delete it, and run the command again.

## Gotchas

- **Test a restore** now and then, on another server or database.
- **A test copy of a live install** has its connection to the storage too. Disconnect it
  there first, or it adds to the backups of the live one and deletes them.
- Everything entered after the backup is gone. The backup made just before the restore
  still has it.
- Reminders and other timed messages that were sent after the backup are due again, and
  go out once the CRM is open. Queued jobs are not in a backup, so those do not repeat.
- Contacts erased since the backup are back: [erase them again](privacy-and-personal-data.md).
- A changed password applies to new backups. An older one asks for its own.
- A backup of MariaDB goes back into MariaDB, and one of MySQL into MySQL.
- Brand images on another disk than `public` (`BRAND_DISK`) are not in the backup.
- The server needs `mariadb-dump` or `mysqldump`, and room for the database twice and the
  files once.
- Unpacking a file by hand needs a program that knows AES, such as 7-Zip.
