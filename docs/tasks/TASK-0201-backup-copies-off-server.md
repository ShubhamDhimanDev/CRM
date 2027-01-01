---
id: TASK-0201
title: Keep copies of the backups off the server
type: task
status: in-review
owner: backend-developer
priority: high
plan: none
depends_on: [TASK-0200]
created: 2026-12-31
updated: 2027-01-01
related: [REQ-0001, ADR-0011, DES-0004]
tags: [backups, storage, s3, phase-2]
---

# TASK-0201: Keep copies of the backups off the server

## Description

The rest of #68: an administrator connects storage, and encrypted backups are copied there. The user agreed on 2026-12-30 to the recommended outside services, here Amazon S3 in Sydney, and to building them with simulated answers first. See the guide [Backups](../guides/backups.md).

## Acceptance criteria

- [x] Admins connect a bucket under Admin, Connections; it is tried out with a small file.
- [x] Encrypted backups are copied there, old copies are deleted, and a missing copy is made up for.
- [x] A backup that is only there can be restored.
- [x] A failure says what is wrong, without the keys.
- [x] Administrators choose on the Backups page between this server only and also Amazon S3.
- [x] Without a connection nothing leaves the server.
- [ ] Checked with a real Amazon account.

## Implementation notes

- Files/areas: `app/Modules/Integrations/Adapters/S3`; `Contracts/BackupStorage.php` and `Queries/OffServerDisk.php` in `app/Modules/Platform`.
- `league/flysystem-aws-s3-v3` is Laravel's own way to S3. It does not go through `CallProvider`, because it signs its calls and sends large files in parts. Composer removes the parts of Amazon's library for its other services.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/S3BackupsTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-31 - main session - created and built. Checked by tests with simulated answers, and with a 60 MB file sent to and fetched from a test server that speaks S3, not with a real account.
- 2027-01-01 - user - the storage has to be optional: on the local server, or S3 if wanted. Added the choice to the Backups page.

## Outcome

Admin, Connections, Amazon S3, with the setup steps on the page.
