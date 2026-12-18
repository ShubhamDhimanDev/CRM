---
id: TASK-0034
title: Build the notification centre and preferences page
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [29]
depends_on: [TASK-0033]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0005]
tags: [m0, notifications, ui]
---

# TASK-0034: Build the notification centre and preferences page

## Description

Build the in-app notification centre (bell with unread count, list, mark one or all as read) and the per-user notification preferences page.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #29. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #27.

## Acceptance criteria

- [ ] The header shows an unread count that updates on navigation; the list shows newest first with links to the subject.
- [ ] Users can mark one or all as read.
- [ ] The preferences page toggles email and push per notification type and saves through the backend.
- [ ] `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/components/notifications/`, `resources/js/pages/settings/notifications.tsx`.
- Depends on: [TASK-0033](TASK-0033-notifications-backend-preferences.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.

## Outcome

_Filled in when done or cancelled._
