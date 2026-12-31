---
id: TASK-0411
title: Read and answer Messenger chats, and make leads of them
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-31
updated: 2026-12-31
related: [REQ-0001, DES-0041]
tags: [leads, integrations, phase-3]
---

# TASK-0411: Read and answer Messenger chats, and make leads of them

## Description

Part of feature #15 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0041](../designs/DES-0041-more-lead-sources.md).

## Acceptance criteria

- [x] A first message makes a contact, a chat and a lead, once.
- [x] Staff can answer for 24 hours and see what was read.
- [x] Messages also arrive when the app shares its address with Meta lead forms.
- [x] Files come only from servers of Meta.
- [ ] Checked with a real Facebook page.

## Implementation notes

- Files/areas: `app/Modules/Integrations/Adapters/Messenger`, page `resources/js/pages/communications/chats.tsx`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/MessengerChatsTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-31 - main session - created and built. Checked by tests and in a browser with simulated calls, not with a real account.

## Outcome

Admin, Connections; see the design for the limits.
