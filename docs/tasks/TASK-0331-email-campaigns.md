---
id: TASK-0331
title: Send email campaigns to filtered customers
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0330, TASK-0252]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0033]
tags: [communications, phase-3]
---

# TASK-0331: Send email campaigns to filtered customers

## Description

The email part of feature #56 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0033](../designs/DES-0033-email-campaigns.md).

## Acceptance criteria

- [x] Filters choose the customers; the page says how many get it and why others do not.
- [x] Only customers who agreed get it, once per address, at the pace of the settings.
- [x] It goes now or at a time, can be paused, and pauses itself when something is wrong.
- [x] A test goes to the user. The results show sent, opened, unsubscribed, not delivered.
- [ ] Received from the test server by a real mailbox.
- [x] SMS campaigns: [TASK-0344](TASK-0344-sms-campaigns.md).

## Implementation notes

- Files/areas: `CampaignAudience`, `SendDueCampaigns`, `StartEmailCampaign` in Communications; pages `resources/js/pages/communications/admin/campaign*.tsx`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Communications/EmailCampaignTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests on SQLite and MariaDB and in a browser with demo data, not with a real mailbox.

## Outcome

Admin, Email campaigns, with the permission `communications.campaign.send`.
