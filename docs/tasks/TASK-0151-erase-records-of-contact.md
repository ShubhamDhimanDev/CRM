---
id: TASK-0151
title: Erase the records other modules keep about a contact
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [128]
depends_on: [TASK-0150]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0003, DES-0013]
tags: [m4, contacts, privacy, backend]
---

# TASK-0151: Erase the records other modules keep about a contact

## Description

Plan row #128. One participant per module: Payments, Billing, Quotes, Scheduling, Leads, Communications, Activities and Pipelines, with planned steps and alerts. See the table "What goes and what stays" in [DES-0013](../designs/DES-0013-erase-personal-data.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #128. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] Each row of the table "What goes and what stays" is true after erasing.
- [x] Erasing is refused while business is open, with a link to each record.
- [x] Accepted quotes and issued invoices still open with their PDF.
- [x] The numbers on the dashboard are the same before and after.
- [x] A Meta lead of the person is not imported again.

## Implementation notes

- Files/areas: `Access` and `Actions` of the named modules, like the participants of a merge.
- Depends on: [TASK-0150](TASK-0150-erase-contact-core.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager after the user decided that 1.0.0 erases personal data; status `backlog`.
- 2026-12-26 - main session - built one participant each in Pipelines, Quotes, Billing, Payments, Scheduling, Leads, Communications (messages and conversations) and Activities, and what Automation, Notifications, Activities and Communications hold about any erased record. Payments now depends on Contacts.
- 2026-12-26 - main session - in the throwaway test only the accepted quote, the paid invoice and their audit entries still had the name; their pages open. Three criteria stay open because they were not tried as a whole: the PDF download afterwards, the figures of the dashboard, and reading the same Meta lead again (its number is kept). Pint, 1618 tests (7112 assertions), PHPStan, tsc, vp check and the production build pass. Tests are postponed by the user and listed on [TASK-0043](TASK-0043-foundation-test-audit.md); status `in-review`.
- 2026-12-26 - main session - tried the three open criteria in a second throwaway test: the PDFs of the accepted quote and the paid invoice open after erasing, the dashboard shows the same figures, and the same Meta lead (faked platform) creates no new submission or deal.

## Outcome

Every module erases its own records and says what has to be finished first. Accepted quotes, issued invoices and payments stay.
