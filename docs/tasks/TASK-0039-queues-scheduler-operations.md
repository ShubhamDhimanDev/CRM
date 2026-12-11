---
id: TASK-0039
title: Set up named queues and the scheduler for dev and servers
type: task
status: todo
owner: devops-engineer
priority: medium
plan: PLAN-0001
plan_rows: [33]
depends_on: [TASK-0010]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0004, ADR-0007]
tags: [m0, devops, queues, scheduler]
---

# TASK-0039: Set up named queues and the scheduler for dev and servers

## Description

Make named queues and the scheduler work in development and on servers (ADR-0004 section 6, ADR-0007 section 3).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #33. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: -.

## Acceptance criteria

- [ ] `composer run dev` runs workers for all named queues (`default`, `webhooks`, `notifications`, `integrations`, `automation`, `imports`, `reports`) and the scheduler (change approved as part of this task's review).
- [ ] A GUIDE in `docs/guides/` gives supervisor or systemd programs per queue and the cron entry, restarted on deploy.
- [ ] Failed jobs raise an alert to Owner/Admin (or the chosen channel) and are visible with `php artisan queue:failed`.
- [ ] The guide is listed in `docs/guides/README.md`.

## Implementation notes

- Files/areas: `composer.json` (dev script), `docs/guides/`, `.env.example` comments if needed.
- Depends on: [TASK-0010](TASK-0010-design-automation-notifications-timed-jobs.md).
- No Redis or Horizon at S1.

## Checklist

- [ ] Configuration or GUIDE written
- [ ] Verified on the staging server (where it applies)
- [ ] `npm run check` clean for `docs/` changes
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: all dependencies `done` (DES-0007 and DES-0008 approved); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
