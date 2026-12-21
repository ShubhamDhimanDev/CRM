---
id: TASK-0025
title: Build the invitation acceptance page and remove registration UI
type: task
status: done
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [119]
depends_on: [TASK-0020]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0009]
tags: [m0, auth, invitations, ui]
---

# TASK-0025: Build the invitation acceptance page and remove registration UI

## Description

Build the page an invited person opens from the email to set their password, and remove the register page and every "sign up" link from the starter kit.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #119. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: A3.

## Acceptance criteria

- [x] A valid invitation link shows the invited email and a set-password form; submitting logs the user in (feature test through the backend route).
- [x] Expired, revoked or used links show a clear message and no form.
- [x] `resources/js/pages/auth/register.tsx` and all links to registration are removed; the login page shows no sign-up link.
- [x] `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/auth/`, `resources/js/components/`, auth layouts.
- Depends on: [TASK-0020](TASK-0020-invitation-only-user-admin.md).
- Plan row #119 was added on 2026-12-10.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed ([REV-0019](../reviews/REV-0019-task-0025-invitation-acceptance-page.md))

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-21 - main session - built `resources/js/pages/auth/accept-invitation.tsx`: brand name in the title, read-only email, name filled in when the inviter gave one, password twice; a link that can't be used shows the reason and no form. The register page and links were already removed by TASK-0020; searched again, none left. `AcceptInvitationTest` now requires the page to exist and uses the real Vite manifest.
- 2026-12-21 - main session - checked in the browser on a scratch database: open and expired links, mismatched passwords, an email that already has an account, and a full acceptance that ends on the dashboard; light, dark and phone width; no console errors. Noted: the `invitations` limit (10 requests a minute per IP) counts a failed submit twice (POST and the reload), so five failed tries, or several people joining from one office at once, get a 429.
- 2026-12-21 - main session - moved to `in-review`.
- 2026-12-21 - qa-lead - REV-0019: GO WITH FOLLOW-UPS, six minor findings.
- 2026-12-21 - main session - fixed findings 2-6 and the page part of 1; reran the gate. Moved to `done`. Open: the size of the rate limit (finding 1) and what a signed-in visitor should see.
- 2026-12-21 - main session - the user raised the `invitations` limit from 10 to 30 requests a minute; code, test and DES-0003 updated, REV-0019 resolved.

## Outcome

_Filled in when done or cancelled._
