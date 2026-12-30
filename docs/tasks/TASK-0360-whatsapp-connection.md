---
id: TASK-0360
title: Connect a WhatsApp Business number and receive its messages
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0063]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0036]
tags: [integrations, whatsapp, phase-2]
---

# TASK-0360: Connect a WhatsApp Business number and receive its messages

## Description

Part of feature #11 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0036](../designs/DES-0036-whatsapp-chats-meta-conversions.md).

## Acceptance criteria

- [x] A number is connected in the admin panel and checked at Meta.
- [x] Only calls signed by Meta count. A message sent twice is stored once.
- [x] Photos and files are copied, texts are stored encrypted.
- [x] A customer who hides their number is recognised.
- [ ] Tried with a real number.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/WhatsAppChatsTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests on SQLite and MariaDB with simulated answers of Meta, and in a browser with demo data. No real account.
