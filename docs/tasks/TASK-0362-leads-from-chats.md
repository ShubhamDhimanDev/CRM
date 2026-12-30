---
id: TASK-0362
title: Turn a new WhatsApp chat into a lead
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0360]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0036]
tags: [leads, whatsapp, phase-2]
---

# TASK-0362: Turn a new WhatsApp chat into a lead

## Description

Part of feature #11 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0036](../designs/DES-0036-whatsapp-chats-meta-conversions.md).

## Acceptance criteria

- [x] A first message makes a contact and a deal with the source WhatsApp.
- [x] A chat with an open deal is linked to it. A later one is a new lead after the days of the settings.
- [x] A click on a WhatsApp ad is recorded with the lead and counts as paid social.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/WhatsAppChatsTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests on SQLite and MariaDB with simulated answers of Meta, and in a browser with demo data. No real account.
