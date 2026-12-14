---
id: TASK-0027
title: Build crm:install, the crm:upgrade skeleton and the pack loader
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [24]
depends_on: [TASK-0005, TASK-0016, TASK-0017]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0004, ADR-0006, ADR-0008]
tags: [m0, platform, install, upgrade, packs]
---

# TASK-0027: Build crm:install, the crm:upgrade skeleton and the pack loader

## Description

Implement the install and upgrade commands, the stored version and the pack loader from the TASK-0005 DES, plus the Platform-owned part of the first pack (role labels, settings defaults, custom field definitions).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #24. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #21, #22, #35, #53.

## Acceptance criteria

- [ ] `php artisan crm:install` checks the environment, migrates, creates the first Owner, sets brand settings and applies `--pack=<key>`; it runs interactively or fully from flags (feature test with flags).
- [ ] Running `crm:install` twice changes nothing; pack records are matched by slug and admin-edited records are never overwritten (tests).
- [ ] `config/crm.php` holds the version; the installed version is stored in the database; `crm:upgrade` refuses a downgrade or a jump of more than one major (tests).
- [ ] The first pack applies its Platform data; module-owned pack data is registered by modules as they are built (M1-M3).

## Implementation notes

- Files/areas: `app/Modules/Platform/` (commands, pack loader, `Packs/<PackKey>`), `config/crm.php`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0005](TASK-0005-design-install-upgrade-pack-format.md), [TASK-0016](TASK-0016-settings-service-brand-settings.md), [TASK-0017](TASK-0017-install-permissions-registry.md).
- Production seeders and packs never use factories or Faker (ADR-0005).
- No client name anywhere in the pack.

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
