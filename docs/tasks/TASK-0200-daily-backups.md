---
id: TASK-0200
title: Make daily backups that can be restored
type: task
status: in-review
owner: backend-developer
priority: high
plan: none
depends_on: []
created: 2026-12-28
updated: 2026-12-31
related: [REQ-0001, ADR-0007, ADR-0011]
tags: [backups, operations]
---

# TASK-0200: Make daily backups that can be restored

## Description

Feature #68 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md): every install backs up its database and files daily, and somebody can go back to one. The tool is chosen in [ADR-0011](../decisions/ADR-0011-backups-built-into-the-crm.md); see the guide [Backups](../guides/backups.md).

## Acceptance criteria

- [x] A daily backup holds the database, the uploaded files, the keys and `.env`, works on MySQL 8 and MariaDB 10.11, and cannot be reached from the web.
- [x] Backups are encrypted when a password is set, and deleted when they are no longer kept.
- [x] A restore brings back the same data, also on an empty server.
- [x] A failure is shown and reported.
- [ ] Copies are kept off the server, in the region of the install: built with TASK-0201, needs an account.
- [ ] Tried on the test server.

## Implementation notes

- Files/areas: `config/backup.php`; in `app/Modules/Platform`: `Console/DatabaseDump.php`, `Actions/CreateBackup.php`, `Actions/RestoreBackup.php`, `Console/Commands/BackupCommand.php`, `Console/Commands/RestoreCommand.php`.
- What is known about the backups is in files beside them, not in the database, which a restore replaces.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - main session - created and built. Backed up, damaged and restored an install with the demo data on MariaDB 10.11.14 and MySQL 8.0.46, and restored it into an empty database: every table was the same.
- 2026-12-28 - user - backups stay on the server only for now; no storage account yet.
- 2026-12-29 - user - copies off the server stay postponed: the test site is only for testing, and they are tried on the live server.
- 2026-12-31 - main session - storage off the server can be connected since TASK-0201. The deploy backup is copied by the next daily run instead of at once.

## Outcome

_Filled in when done or cancelled._
