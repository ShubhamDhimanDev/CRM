---
id: TASK-0026
title: Build the audit log viewer
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [23]
depends_on: [TASK-0015, TASK-0021]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0009]
tags: [m0, admin, audit, ui]
---

# TASK-0026: Build the audit log viewer

## Description

Build the admin audit log page with filters by user, record type and date range, and a readable before/after view.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #23. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #65.

## Acceptance criteria

- [ ] Owner and Admin see paginated entries newest first; filters by user, subject type and date work (feature test on the route).
- [ ] An entry shows actor, time, subject and a before/after diff; redacted values show as redacted.
- [ ] There is no edit or delete action.
- [ ] `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/admin/audit/`, `resources/js/components/admin/`.
- Depends on: [TASK-0015](TASK-0015-audit-log-writer.md), [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md).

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
- 2026-12-21 - main session - built: `AuditLogController` and the read-only page `/admin/platform/audit-log`, with filters for user, record type, event and days in the install time zone, a before/after table, and the history of one record. Existing checks: 1563 tests, Larastan, Pint, `vp check`, `tsc` and the build pass, but no test covers the new code and the pages were not opened in a browser. The user postponed new tests, browser checks and QA ("We will QA testing later"), so this waits `in-review` for TASK-0043 and TASK-0045.

## Outcome

Audit log page in the admin panel under System. An entry links to the history of its record, not to the record, because no record has its own page yet. The `EXPLAIN` check on MySQL (DES-0003) waits for TASK-0040. Files are in `resources/js/pages/platform/admin/audit-log.tsx` and `resources/js/components/admin/audit/`.
