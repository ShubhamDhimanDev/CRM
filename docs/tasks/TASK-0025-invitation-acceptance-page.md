---
id: TASK-0025
title: Build the invitation acceptance page and remove registration UI
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [119]
depends_on: [TASK-0020]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0009]
tags: [m0, auth, invitations, ui]
---

# TASK-0025: Build the invitation acceptance page and remove registration UI

## Description

Build the page an invited person opens from the email to set their password, and remove the register page and every "sign up" link from the starter kit.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #119. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: A3.

## Acceptance criteria

- [ ] A valid invitation link shows the invited email and a set-password form; submitting logs the user in (feature test through the backend route).
- [ ] Expired, revoked or used links show a clear message and no form.
- [ ] `resources/js/pages/auth/register.tsx` and all links to registration are removed; the login page shows no sign-up link.
- [ ] `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/auth/`, `resources/js/components/`, auth layouts.
- Depends on: [TASK-0020](TASK-0020-invitation-only-user-admin.md).
- Plan row #119 was added on 2026-12-10.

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
