---
id: TASK-0361
title: Read and answer chats in the CRM
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: none
depends_on: [TASK-0360]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0036]
tags: [communications, whatsapp, phase-2]
---

# TASK-0361: Read and answer chats in the CRM

## Description

Part of feature #11 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0036](../designs/DES-0036-whatsapp-chats-meta-conversions.md).

## Acceptance criteria

- [x] A page lists the chats of the contacts a user can see; open, unread and done.
- [x] Free text within 24 hours, afterwards an approved template.
- [x] Delivered, read and not delivered are shown, with the reason.
- [x] Chats are on the page of the contact and of the deal, and go when the contact is erased.
- [ ] Sending photos and files: open.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Communications/ChatTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests on SQLite and MariaDB with simulated answers of Meta, and in a browser with demo data. No real account.
