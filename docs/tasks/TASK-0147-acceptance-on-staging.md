---
id: TASK-0147
title: Accept Phase 1 on staging
type: task
status: backlog
owner: qa-lead
priority: high
plan: PLAN-0001
plan_rows: [115]
depends_on: [TASK-0040, TASK-0146]
created: 2026-12-26
updated: 2026-12-29
related: [REQ-0001]
tags: [m4, qa, release]
---

# TASK-0147: Accept Phase 1 on staging

## Description

Plan row #115. Every Phase 1 criterion of REQ-0001 checked on staging, with a go or no-go.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #115. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [ ] A REV document has a result for every Phase 1 criterion.
- [ ] The user gave the go for the release.

## Implementation notes

- Depends on: [TASK-0040](TASK-0040-staging-environment-setup.md), [TASK-0146](TASK-0146-final-security-review.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `backlog`.
- 2026-12-29 - user - postponed to the copy of the first client and not tested: a Google mailbox, Stripe and copies of the backups off the server. The phone test and the review link come later too.

## Outcome

_Filled in when done or cancelled._
