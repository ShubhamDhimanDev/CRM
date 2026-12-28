---
id: TASK-0241
title: Email the report every week or month
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0240]
created: 2026-12-28
updated: 2026-12-28
related: [REQ-0001, DES-0024]
tags: [reporting, phase-2]
---

# TASK-0241: Email the report every week or month

## Description

The scheduled part of #63 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0024](../designs/DES-0024-reports-exports-email.md).

## Acceptance criteria

- [x] Weekly on a chosen day or monthly, to the Owners or to people chosen, each with the figures of the deals they see.
- [x] Off until an administrator switches it on; a person can switch it off for themselves.
- [x] The same period is not sent twice, and a late email is about the period it was due for.
- [ ] Received from the test server by a real mailbox.

## Implementation notes

- Files/areas: `app/Modules/Reporting/{Automation,Jobs,Data/Settings}`, `resources/js/pages/reporting/admin/settings/summary.tsx`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Reporting`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - main session - created and built. The email was checked by tests only, not in a real mailbox.

## Outcome

Settings group `reporting.summary`, notification type `reporting.summary`, rule `reporting.summary` in the core pack, which `crm:upgrade` adds to existing installs.
