---
id: ADR-0011
title: Backups built into the CRM, with the programs of the database
type: decision
status: proposed
owner: software-architect
deciders: [user, software-architect]
created: 2026-12-28
updated: 2026-12-31
related: [ADR-0007, ADR-0010, REQ-0001, TASK-0200]
superseded_by:
tags: [backups, database, operations]
---

# ADR-0011: Backups built into the CRM, with the programs of the database

## Context

Every install needs a daily backup that is encrypted, kept off the server and known to
be restorable (REQ-0001 #68).
Since 2026-12-31 that package is in and Amazon S3 can be connected (TASK-0201). [ADR-0007](ADR-0007-mysql-production-vps-hosting.md)
section 5 left the tool open. It must work on PHP 8.3 and 8.4, on MySQL 8 and MariaDB
10.11 ([ADR-0010](ADR-0010-php-83-and-mariadb-support.md)), on a server the client
manages through a panel, and best without a step on the server.

## Options considered

1. **`spatie/laravel-backup`** - the usual package. Version 10 needs PHP 8.4, and
   version 9 does not support Laravel 13. It has no restore.
2. **A server tool such as restic, with a script** - good at large amounts, but somebody
   has to install and configure it as root on every server, and the CRM cannot show or
   report anything about it.
3. **Two commands of the CRM**, around `mariadb-dump` or `mysqldump` and the zip
   extension of PHP, which are there already - no new package and no server step, and a
   restore that knows the versions and keys of the CRM. We maintain it ourselves.

## Decision

We will use option 3: `crm:backup` and `crm:restore`. One backup is one zip file with
the database, the uploads, the keys and `.env`, encrypted with AES-256 when a password is
set. Copies go to any Laravel filesystem disk, and only encrypted.

## Consequences

- **Positive:** backups start with the deploy that brings them; failures show in the
  admin panel; the same command moves an install to another server.
- **Negative / trade-offs:** every backup is a full one, so an install with many
  gigabytes of files needs that much room several times over. Move those to a server
  tool.
- **Follow-up work:** the storage off the server needs an account and one package for
  it, for example `league/flysystem-aws-s3-v3`. The user decided on 2026-12-28 to keep backups on the
  server only for now; the first client install needs it (REQ-0001 #68).
