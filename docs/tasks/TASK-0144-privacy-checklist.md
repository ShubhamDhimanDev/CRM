---
id: TASK-0144
title: Write the privacy checklist
type: task
status: in-review
owner: security-analyst
priority: medium
plan: PLAN-0001
plan_rows: [113]
depends_on: [TASK-0066]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0003, DES-0004]
tags: [m4, privacy, docs]
---

# TASK-0144: Write the privacy checklist

## Description

Plan row #113. What a client needs for the privacy notice, and how to answer a request about personal data. See [DES-0003](../designs/DES-0003-authorization-visibility-audit.md), [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #113. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] A list of outside services with what each one gets.
- [x] What is kept and for how long.
- [x] Steps to show, correct and delete the data of a person, with what the CRM cannot do.

## Implementation notes

- File: [privacy-and-personal-data.md](../guides/privacy-and-personal-data.md).
- Depends on: [TASK-0066](TASK-0066-csv-export.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `todo`.
- 2026-12-26 - main session - wrote the guide from the code. Not reviewed by a lawyer; it says so.
- 2026-12-26 - main session - the user answered the open question: 1.0.0 gets an action to erase personal data ([TASK-0149](TASK-0149-design-erase-personal-data.md) to TASK-0152).

## Outcome

- [Privacy and personal data](../guides/privacy-and-personal-data.md).
- Follow-up: erasing the data of a person, [DES-0013](../designs/DES-0013-erase-personal-data.md).
