---
id: TASK-0141
title: Check two-factor login under roles and require it per role
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [107]
depends_on: [TASK-0019]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0003]
tags: [m4, auth, security]
---

# TASK-0141: Check two-factor login under roles and require it per role

## Description

Plan row #107. Two-factor login exists. REQ-0001 asks whether some roles have to use it; that question is open since 2026-12-10. See [DES-0003](../designs/DES-0003-authorization-visibility-audit.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #107. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [ ] Two-factor login and passkeys work for every default role.
- [x] If the user decides so: a role can require a second factor; its users set one up before they can go on.
- [x] Only the owner can change that requirement (DES-0003).

## Implementation notes

- Suggestion: a switch on the role, off by default, and a middleware that leads to the security settings. The answer decides whether it is built.
- Depends on: [TASK-0019](TASK-0019-teams-record-visibility.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `todo`.
- 2026-12-26 - main session - `blocked`: waits for the user's answer to the question in REQ-0001.
- 2026-12-26 - main session - the user decided: two-factor login is required for Owner and Admin. Built: `roles.requires_two_factor` (on for both), the middleware `EnsureTwoFactorIsSetUp`, `SetRoleTwoFactor` with its menu item on the roles page for Owners, the notice on the security page and `crm:two-factor:reset`.
- 2026-12-26 - main session - Pint, 1618 tests (7044 assertions), PHPStan, tsc, vp check and the production build pass. Setting it up as Owner and Admin was tried in a throwaway test; the first criterion stays open, because passkeys and the other roles were not tried, nor a browser. Tests are postponed by the user and listed on [TASK-0043](TASK-0043-foundation-test-audit.md); status `in-review`.

## Outcome

Owners and Admins set up two-factor login before they can open any other page, also when they were already signed in. An Owner can require it for more roles or stop requiring it.
