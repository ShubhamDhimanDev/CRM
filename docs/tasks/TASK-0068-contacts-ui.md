---
id: TASK-0068
title: Build the contacts list, contact page and forms
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [41]
depends_on: [TASK-0030, TASK-0042, TASK-0049]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, contacts, ui]
---

# TASK-0068: Build the contacts list, contact page and forms

## Description

Plan row #41. The first pages that use the M0 list, field and tag components.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #41. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #16.

## Acceptance criteria

- [ ] `/contacts` shows the contacts list with `ListView`: columns, filters, sort, search and saved views.
- [ ] The contact page shows details, custom fields, tags and the contact's deals; the timeline appears there once TASK-0075 is done.
- [ ] Create and edit forms validate on the server and show errors next to fields; custom fields and tags use the M0 inputs.
- [ ] Deleting a contact asks for confirmation and shows the server's message when it is refused.
- [ ] Contacts appears in the navigation; the pages work at 360 px width.

## Implementation notes

- Files/areas: `resources/js/pages/contacts/`.
- Use Wayfinder for routes.
- Depends on: [TASK-0030](TASK-0030-custom-fields-tags-ui.md), [TASK-0042](TASK-0042-shared-ui-kit-data-table.md), [TASK-0049](TASK-0049-contacts-backend.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0030, TASK-0042 and TASK-0049 built (`in-review`); moved to `todo`.

## Outcome
