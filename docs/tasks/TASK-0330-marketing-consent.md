---
id: TASK-0330
title: Record who agreed to marketing emails
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0250]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0033]
tags: [communications, phase-3]
---

# TASK-0330: Record who agreed to marketing emails

## Description

Email campaigns (#56) may only write to customers who agreed. Design: [DES-0033](../designs/DES-0033-email-campaigns.md).

## Acceptance criteria

- [x] Staff note a consent on the contact page, with how it was given, and remove it.
- [x] A tick box of a website form and a column of a contact import note it.
- [x] Unsubscribing ends it; a form or file cannot bring it back.
- [x] Merging and erasing contacts treat it like the unsubscribing.
- [x] The contacts list filters by it.

## Implementation notes

- Files/areas: `RecordMarketingConsent`, `WithdrawMarketingConsent`, `MarketingConsent` in Communications; `FieldTargets` in Leads; `ContactImportExtension` in Contacts.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Communications/MarketingConsentTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests on SQLite and MariaDB and in a browser with demo data, not with a real mailbox.

## Outcome

Nobody has a consent after the upgrade. The rule itself waits for the user.
