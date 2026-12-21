---
id: TASK-0034
title: Build the notification centre and preferences page
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [29]
depends_on: [TASK-0033]
created: 2026-12-10
updated: 2026-12-21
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

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-21 - main session - built: the bell with the unread count in both headers, the notifications page (open, mark one or all as read) and the preferences page in Settings. Existing checks: 1563 tests, Larastan, Pint, `vp check`, `tsc` and the build pass, but no test covers the new code and the pages were not opened in a browser. The user postponed new tests, browser checks and QA ("We will QA testing later"), so this waits `in-review` for TASK-0043 and TASK-0045.

## Outcome

The backend of TASK-0033 was used unchanged. The bell is a link, not a menu. Push choices are saved, but nothing is sent by push until TASK-0036; the page says so.
