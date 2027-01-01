---
id: TASK-0450
title: Connect Claude and sum up deals
type: task
status: in-review
owner: backend-developer
priority: low
plan: none
depends_on: []
created: 2026-12-31
updated: 2026-12-31
related: [REQ-0001, DES-0045]
tags: [ai, phase-3]
---

# TASK-0450: Connect Claude and sum up deals

## Description

Part of feature #70 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0045](../designs/DES-0045-ai-summaries-reply-drafts.md).

## Acceptance criteria

- [x] Nothing is shown or sent until an account is connected.
- [x] A user who sees a deal can have it summed up, and sees when something happened since.
- [x] Private emails are never used, and chats only for people who may read them.
- [x] A refused, unfinished or failed answer is explained and never shown as a summary.
- [x] Erasing the contact deletes its summaries.
- [ ] Tried with a real account: open.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Ai`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-31 - main session - created and built. Checked by tests on SQLite with simulated answers of Claude, and in a browser with demo data. No real account.
