---
id: TASK-0020
title: Build invitation-only user administration
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [18]
depends_on: [TASK-0017, TASK-0019]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0009]
tags: [m0, platform, users, invitations, auth]
---

# TASK-0020: Build invitation-only user administration

## Description

Switch off public self-registration and build user administration by invitation (REQ-0001 A3): invite, resend, revoke, deactivate, assign roles and teams, and protect the last Owner.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #18. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64, A3.

## Acceptance criteria

- [ ] `Features::registration()` is removed from `config/fortify.php`; `GET /register` returns 404; `tests/Feature/Auth/RegistrationTest.php` is updated to assert this.
- [ ] An Owner or Admin invites a person by email with roles and teams; the invitation is a signed, expiring link; expired, revoked or used links are rejected (tests).
- [ ] Accepting an invitation creates the user with a verified email and the invited roles and teams; invites, acceptances, deactivations and role changes are audited.
- [ ] Deactivated users cannot log in; the last active Owner cannot be removed, deactivated or demoted (tests).

## Implementation notes

- Files/areas: `config/fortify.php`, `app/Modules/Platform/`, `tests/Feature/Auth/`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0017](TASK-0017-install-permissions-registry.md), [TASK-0019](TASK-0019-teams-record-visibility.md).
- The acceptance page UI is TASK-0025; the admin UI is TASK-0024.
- Read the `fortify-development` skill before changing Fortify features.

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
