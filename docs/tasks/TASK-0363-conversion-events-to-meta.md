---
id: TASK-0363
title: Tell Meta which leads of its ads became customers
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0064]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0036]
tags: [leads, meta, privacy, phase-2]
---

# TASK-0363: Tell Meta which leads of its ads became customers

## Description

Part of feature #10 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0036](../designs/DES-0036-whatsapp-chats-meta-conversions.md).

## Acceptance criteria

- [x] Off by default, with its own switch and permission. The page says what is sent.
- [x] Lead, qualified and purchase, each once, only for leads from ads of Meta.
- [x] Email address and phone number go as a hash; names and messages never go.
- [x] Nothing is sent after switching it off or erasing the contact.
- [ ] The user decides whether to use it.
- [ ] Tried with a real dataset.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/MetaConversionsTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests on SQLite and MariaDB with simulated answers of Meta, and in a browser with demo data. No real account.
