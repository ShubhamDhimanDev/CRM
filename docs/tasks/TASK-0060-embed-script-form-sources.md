---
id: TASK-0060
title: Build the embed script and form source management
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [56]
depends_on: [TASK-0059]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, leads, forms, backend]
---

# TASK-0060: Build the embed script and form source management

## Description

Part 2 of 2 of plan row #56 (size L). The script a website includes to show a form, and the Actions behind the form sources admin. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9) and K18.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #56. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2.

## Acceptance criteria

- [ ] `GET /capture/{publicKey}/embed.js` renders the mapped form fields, the honeypot and the captcha widget, and posts to the capture endpoint; for an unknown, inactive or archived key it renders nothing.
- [ ] Admins (`leads.source.update`) create form sources, edit the field map (`contact.*`, `deal.title`, `cf.<key>`, `attribution.*`, `message`) and options, rotate the public key, and activate, deactivate or archive a source; all of it is audited.
- [ ] A `form` or `ad_platform` source cannot be activated with an empty field map.
- [ ] The inbound log (`leads.submission.view`) lists submissions with status and rejection reason.

## Implementation notes

- Files/areas: `app/Modules/Leads/`.
- The admin pages come in TASK-0077.
- Depends on: [TASK-0059](TASK-0059-form-capture-endpoint-spam.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.

## Outcome
