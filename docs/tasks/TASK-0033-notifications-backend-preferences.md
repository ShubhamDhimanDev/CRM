---
id: TASK-0033
title: Build the notifications backend and per-user preferences
type: task
status: todo
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [28]
depends_on: [TASK-0010, TASK-0016]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0004, ADR-0005]
tags: [m0, notifications]
---

# TASK-0033: Build the notifications backend and per-user preferences

## Description

Implement staff notifications from the TASK-0010 DES: database notifications, a notification type registry, per-user channel preferences, and the branded mail layout.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #28. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #24, #27.

## Acceptance criteria

- [ ] Notification types are registered by modules; each user can turn email and push on or off per type (in-app always on).
- [ ] Database notifications store a title, a link and the subject; unread count and mark-as-read endpoints exist (feature tests).
- [ ] Mail notifications use a layout that reads brand settings (name, logo, colours, from-name).
- [ ] Notifications are queued on the `notifications` queue.

## Implementation notes

- Files/areas: `app/Modules/Notifications/`, `resources/views/` (mail layout), `tests/Feature/Modules/Notifications/`.
- Depends on: [TASK-0010](TASK-0010-design-automation-notifications-timed-jobs.md), [TASK-0016](TASK-0016-settings-service-brand-settings.md).
- Read `search-docs` for Laravel 13 notification channels.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
