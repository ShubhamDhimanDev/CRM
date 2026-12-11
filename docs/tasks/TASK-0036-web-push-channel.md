---
id: TASK-0036
title: Add the web push notification channel
type: task
status: backlog
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [31]
depends_on: [TASK-0012, TASK-0033, TASK-0035]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0004]
tags: [m0, notifications, push]
---

# TASK-0036: Add the web push notification channel

## Description

Add web push as a notification channel using the approved web-push package, with per-install VAPID keys and per-device subscriptions.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #31. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #24.

## Acceptance criteria

- [ ] A command generates VAPID keys for the install; keys are not committed.
- [ ] Users can subscribe and unsubscribe a device; subscriptions are stored per user and removed when the push service reports them gone (tests with a fake).
- [ ] Push is sent only when the user's preference for that type allows it.
- [ ] The package is installed only after confirming the exact package name with the user if it is not `minishlink/web-push`.

## Implementation notes

- Files/areas: `composer.json`, `app/Modules/Notifications/`, `resources/js/` (subscription), `tests/Feature/Modules/Notifications/`.
- Depends on: [TASK-0012](TASK-0012-record-phase-1-package-approvals.md), [TASK-0033](TASK-0033-notifications-backend-preferences.md), [TASK-0035](TASK-0035-pwa-manifest-service-worker.md).
- See PLAN-0001 open question 1 about the exact web-push package.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.

## Outcome

_Filled in when done or cancelled._
