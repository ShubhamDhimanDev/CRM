---
id: TASK-0451
title: Draft answers to chats and emails with AI
type: task
status: in-review
owner: backend-developer
priority: low
plan: none
depends_on: [TASK-0450]
created: 2026-12-31
updated: 2026-12-31
related: [REQ-0001, DES-0045]
tags: [ai, phase-3]
---

# TASK-0451: Draft answers to chats and emails with AI

## Description

Part of feature #70 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0045](../designs/DES-0045-ai-summaries-reply-drafts.md).

## Acceptance criteria

- [x] A draft goes into the text box of a chat or an email answer; a person sends it.
- [x] What was typed before steers the draft and can be brought back.
- [x] Only people who may answer there can ask for a draft.
- [x] Summaries and drafts can be switched off separately in the settings.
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
