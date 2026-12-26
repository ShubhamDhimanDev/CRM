---
id: TASK-0149
title: Design erasing the personal data of a contact
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [126]
depends_on: [TASK-0144]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0003, DES-0013]
tags: [m4, contacts, privacy, design]
---

# TASK-0149: Design erasing the personal data of a contact

## Description

Plan row #126. Somebody may ask a client to erase their data. The user decided on 2026-12-26 that 1.0.0 gets an action for it. Erasing cannot be undone, so the user approves what goes and what stays before anything is built.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #126. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] A DES document lists every kind of personal data in the CRM and what happens to it.
- [x] It says what the CRM cannot erase.
- [x] Open questions for the user are listed with a recommendation each.
- [x] The user approved the design.

## Implementation notes

- Files: [DES-0013](../designs/DES-0013-erase-personal-data.md).
- Depends on: [TASK-0144](TASK-0144-privacy-checklist.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager after the user decided that 1.0.0 erases personal data; status `in-review`.
- 2026-12-26 - main session - wrote [DES-0013](../designs/DES-0013-erase-personal-data.md) as a draft, for software-architect, from the tables and code of every module. Six questions wait for the user; TASK-0150 to TASK-0152 start after the approval.
- 2026-12-26 - main session - the user approved the design with all six recommended answers; status `done`.

## Outcome

DES-0013 is approved. It is built in TASK-0150 to TASK-0152.
