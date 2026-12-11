---
id: TASK-0016
title: Build the settings service with brand, locale, tax and numbering settings
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [13]
depends_on: [TASK-0014, TASK-0015]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0004, ADR-0006]
tags: [m0, platform, settings, branding]
---

# TASK-0016: Build the settings service with brand, locale, tax and numbering settings

## Description

Implement the typed settings service from the TASK-0002 DES: read through one service, cached, invalidated on write, written only through audited Platform Actions.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #13. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #44, #64.

## Acceptance criteria

- [ ] Typed settings exist for brand (name, logo, favicon, colours), locale, timezone, date/number formats, currency, tax rates with inclusive flag, business identifiers (labelled list), numbering patterns, payment terms and bank details.
- [ ] Reads are cached; a write invalidates the cache so the next request sees the new value (feature test).
- [ ] Every write goes through a Platform Action that writes an audit entry (TASK-0015).
- [ ] No brand value is read from `config()` in new code; `APP_NAME` is only the fallback when no brand name is set (test).

## Implementation notes

- Files/areas: `app/Modules/Platform/` (settings classes, service, Actions), `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0014](TASK-0014-platform-foundation-migrations.md), [TASK-0015](TASK-0015-audit-log-writer.md).
- Validation limits match column lengths (ADR-0007 strict mode).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: all dependencies `done` (TASK-0015 done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
