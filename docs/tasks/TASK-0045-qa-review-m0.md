---
id: TASK-0045
title: QA review and go/no-go for milestone M0
type: task
status: backlog
owner: qa-lead
priority: high
plan: PLAN-0001
plan_rows: [38]
depends_on: [TASK-0044]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0005, ADR-0006]
tags: [m0, review, qa]
---

# TASK-0045: QA review and go/no-go for milestone M0

## Description

Verify milestone M0 on staging against its definition of done: an Owner installs the CRM with a pack, brands it, invites users, edits roles and teams, switches modules and sees the audit log.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #38. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64, #65, #66, #67, A3.

## Acceptance criteria

- [ ] A REV (type `qa`) is written and indexed, with verdict GO, GO WITH FOLLOW-UPS or NO-GO.
- [ ] Each M0 task's acceptance criteria are checked on staging; results are recorded per task.
- [ ] Review checklist: no cross-module writes, no brand or client values in core code, tests cover failure modes, `composer ci:check` passes.
- [ ] M0 tasks move from `in-review` to `done` only with this review's GO.

## Implementation notes

- Files/areas: `docs/reviews/`, `docs/tasks/`.
- Depends on: [TASK-0044](TASK-0044-security-review-m0.md).

## Checklist

- [ ] REV created from `docs/templates/review.md` and indexed
- [ ] Verdict recorded
- [ ] Follow-up tasks requested from `project-manager`

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.

## Outcome

_Filled in when done or cancelled._
