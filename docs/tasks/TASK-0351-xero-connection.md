---
id: TASK-0351
title: Connect Xero
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0350, TASK-0064]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0035]
tags: [accounting, xero, phase-2]
---

# TASK-0351: Connect Xero

## Description

The Xero adapter of feature #51: signing in, keeping the sign-in alive, and the calls. Design: [DES-0035](../designs/DES-0035-accounting-sync-xero.md).

## Acceptance criteria

- [x] An administrator signs in with the client's own Xero app and chooses the organisation.
- [x] The sign-in is renewed; when Xero ended it, the connection says so.
- [x] The accounts and tax rates to choose from come from Xero.
- [ ] Checked with the Demo Company of a real Xero account.

## Implementation notes

- Files/areas: `app/Modules/Integrations/Adapters/Xero`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`vendor/bin/pest tests/Feature/Modules/Integrations/XeroConnectionTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built with simulated Xero answers. Xero is the user's choice (2026-12-30). Checked by tests on SQLite and MariaDB and in a browser with demo data, not with a real Xero account.

## Outcome

Admin, Integrations, Connections, Xero. The page lists the steps at Xero.
