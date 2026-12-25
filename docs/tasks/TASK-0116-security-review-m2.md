---
id: TASK-0116
title: Security review of M2
type: task
status: backlog
owner: security-analyst
priority: high
plan: PLAN-0001
plan_rows: [88]
depends_on: [TASK-0115]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0009, DES-0011]
tags: [m2, security, review]
---

# TASK-0116: Security review of M2

## Description

Plan row #88. Security review (REV) of the public quote and invoice links, the payment webhook, the handling of money and the PDFs.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #88. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41-#46.

## Acceptance criteria

- [ ] A REV of type `security` covers the public pages, Stripe webhook and keys, amounts sent by the browser, template and PDF injection, bank details, and record access.
- [ ] Every finding has a severity and a fix or an accepted risk.

## Implementation notes

- Files/areas: `docs/reviews/`.
- Depends on: [TASK-0115](TASK-0115-m2-tests.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-25 - main session - to look at: the automation log (TASK-0112) hides stored error messages and the names of records the viewer may not view; `automation_runs.message` still holds the raw text (REV-0011 finding 7).

## Outcome

_Filled in when done or cancelled._
