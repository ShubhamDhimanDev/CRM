---
id: TASK-0010
title: Design automation, notifications, templates and timed jobs
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [8]
depends_on: [TASK-0002, TASK-0005]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0003, ADR-0004, ADR-0006, DES-0008]
tags: [m0, design, automation, notifications, templates, queues]
---

# TASK-0010: Design automation, notifications, templates and timed jobs

## Description

Design the automation engine (registry of triggers, conditions and actions; timed actions), staff notifications and channels, the message template library, scheduling of timed work, and the queue layout (ADR-0004 section 6, ADR-0006 section 7).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #8. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #24, #26, #27, #29, #30, #31, #49, #53.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Defines the automation registry, rule storage, configurable offsets, the scheduling mechanism (scheduler sweep vs delayed jobs), idempotency, a run log, and skipping disabled modules.
- [x] Defines timezone and DST rules (UTC storage, install timezone, business days) for reminders and the daily agenda.
- [x] Defines notification types, channels (database, mail, web push; SMS through `MessageChannel` with email fallback) and per-user preferences.
- [x] Defines email and SMS templates as data with a merge-field registry, validation and pack seeding.
- [x] Maps work to named queues (`default`, `webhooks`, `notifications`, `integrations`, `automation`, `imports`, `reports`).
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0002](TASK-0002-design-platform-settings-admin-panel.md), [TASK-0005](TASK-0005-design-install-upgrade-pack-format.md).
- Phase 1 customer messages are email-only (REQ-0001 C2).

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [x] Schema section by `database-engineer` (when the description says so) - not assigned by this task; the engine tables are drafted in DES-0008 for `database-engineer` to confirm in the build tasks
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - main session - unblocked: all dependencies `done` (DES-0005 and DES-0006 approved); moved to `todo`.
- 2026-12-11 - software-architect - started. The task does not assign a schema section to `database-engineer`; software-architect drafts the engine tables and marks them for `database-engineer` confirmation.
- 2026-12-11 - software-architect - draft complete: [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) (status `draft`), indexed in `docs/designs/README.md`. Covers the automation registry (event and recurring triggers, conditions, actions), rules as data seeded by packs (admin edits offsets and on/off; no rule builder in Phase 1), timed steps in a scheduled_actions table swept every minute with atomic claims, idempotency keys and run-time guards, offsets/timezone/business-day/DST rules, notification types, channels and preferences, web push, templates with a merge-field registry and own tag syntax, SendCustomerMessage channel choice, queue mapping and scheduler entries. Engine tables drafted for `database-engineer` confirmation. Moved to `in-review`; `done` requires the user's approval of DES-0008.
- 2026-12-11 - main session - the user approved DES-0008 ("Approve as recommended"); DES-0008 `approved`; task `done`.

## Outcome

Delivered [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md), approved by the user on 2026-12-11. Its draft tables (including `scheduled_actions` and `customer_messages`) are confirmed by `database-engineer` when their implementation tasks are written. Deferred: quiet hours for customer messages (later minor release) and per-user agenda time.
