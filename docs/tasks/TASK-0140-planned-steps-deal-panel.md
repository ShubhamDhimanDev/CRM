---
id: TASK-0140
title: Show the planned automatic steps on the deal page
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [125]
depends_on: [TASK-0112]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0008]
tags: [m4, automation, pipelines]
---

# TASK-0140: Show the planned automatic steps on the deal page

## Description

Plan row #125. DES-0008 has a panel with the steps that wait for a record; the automation log only shows them for all records together. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #125. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] The deal page lists the next 25 steps for the deal and its quotes, invoices and jobs, the first one on top.
- [x] Only with the permission `automation.run.view`; no panel when nothing waits.
- [x] The name of a quote, invoice or job shows only to users who may open it.

## Implementation notes

- Files/areas: `app/Modules/Automation/{Contracts,Queries}/`, `app/Modules/Pipelines/Providers/`.
- Automation does not depend on Pipelines, so Pipelines registers the panel.
- Depends on: [TASK-0112](TASK-0112-automation-rules-page.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `todo`.
- 2026-12-26 - main session - built the panel. Checked with a throwaway test, deleted after it passed. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL and real queue workers. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `Automation/Contracts/RecordSubjects.php`: modules say which of their records belong to a deal; Quotes, Billing and Scheduling do.
- `AutomationLog::waitingFor()`, component `components/automation/scheduled-steps-panel.tsx`.
