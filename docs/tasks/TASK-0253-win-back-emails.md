---
id: TASK-0253
title: Email customers of lost deals after 30 days
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0250]
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0025]
tags: [leads, phase-2]
---

# TASK-0253: Email customers of lost deals after 30 days

## Description

Feature #36 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0025](../designs/DES-0025-follow-up-emails.md).

## Acceptance criteria

- [x] The customer gets one email 30 days after the deal was lost, at 10:00.
- [x] Not when the reason was spam or out of the area, the deal was opened again or the customer has a newer deal.
- [x] An admin changes the text and the waiting time or switches it off.
- [ ] Received from the test server by a real mailbox.

## Implementation notes

- Files/areas: rule `leads.win_back` and template `win_back` of the generic pack, `app/Modules/Pipelines/Automation`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Leads/WinBackTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - main session - created and built. Checked by tests and in a browser with demo data on MariaDB, not with a real mailbox.

## Outcome

`crm:upgrade` adds the rule and the text to existing installs, switched on. Only deals lost from then on count.
