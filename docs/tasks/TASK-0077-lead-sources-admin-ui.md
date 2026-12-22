---
id: TASK-0077
title: Build the form sources, channel rules and service areas admin pages
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [57]
depends_on: [TASK-0058, TASK-0060]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, leads, admin, ui]
---

# TASK-0077: Build the form sources, channel rules and service areas admin pages

## Description

Plan row #57. Admin pages for lead sources and forms, channel rules and service areas.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #57. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2, #5, #6.

## Acceptance criteria

- [ ] Admins create form sources, map form fields to CRM fields, set options (captcha, origins, success page, default tags) and activate, deactivate, archive or rotate the key.
- [ ] Each form source shows its embed snippet ready to copy.
- [ ] Channel rules can be added, ordered and switched on or off; service areas take postcodes, ranges and localities.
- [ ] The inbound log lists recent submissions with status and reason.

## Implementation notes

- Files/areas: `resources/js/pages/admin/leads/`.
- Depends on: [TASK-0058](TASK-0058-attribution-channels-service-areas.md), [TASK-0060](TASK-0060-embed-script-form-sources.md).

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
