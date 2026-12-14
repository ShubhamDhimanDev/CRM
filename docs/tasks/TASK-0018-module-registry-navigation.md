---
id: TASK-0018
title: Add the module registry, module enablement and server-built navigation
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [15]
depends_on: [TASK-0016, TASK-0017]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0006, ADR-0009]
tags: [m0, platform, modules, navigation]
---

# TASK-0018: Add the module registry, module enablement and server-built navigation

## Description

Implement module registration and install-wide enablement (ADR-0009 section 5): the registry, `module:<key>` middleware, the disabled-module `Gate::before` rule, and navigation built on the server and shared with Inertia.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #15. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64.

## Acceptance criteria

- [ ] Modules register key, label, dependencies, core flag and navigation items; enablement is stored as a Platform setting and changed only through an audited Action.
- [ ] A disabled module's routes return 404 through `module:<key>`; `Gate::before` denies its permissions and policy abilities before the Owner rule (feature tests, including the Owner).
- [ ] Core modules cannot be disabled; a module others depend on cannot be disabled while they are enabled (tests).
- [ ] Navigation is filtered by enabled modules and permissions and shared with Inertia; the user's permission names are shared as a once prop.

## Implementation notes

- Files/areas: `app/Modules/Platform/`, `app/Http/Middleware/HandleInertiaRequests.php`, `bootstrap/app.php`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0016](TASK-0016-settings-service-brand-settings.md), [TASK-0017](TASK-0017-install-permissions-registry.md).
- Check Inertia v3 once-prop syntax with `search-docs`.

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
