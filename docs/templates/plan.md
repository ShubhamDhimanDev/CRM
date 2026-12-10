---
id: PLAN-0000
title: <Feature / epic name>
type: plan
status: draft # draft | approved | in-progress | completed | cancelled | superseded
owner: project-manager
created: YYYY-MM-DD
updated: YYYY-MM-DD
related: [] # REQ-xxxx, ADR-xxxx, DES-xxxx
tags: []
---

# PLAN-0000: <Title>

## Goal

<One or two sentences. Link the requirement: [REQ-xxxx](../requirements/...).>

## Assumptions

- <Stated assumption.>

## Scope

- **In:** <...>
- **Out:** <...>

## Task breakdown

| #   | Task                                            | Owner             | Depends on | Status |
| --- | ----------------------------------------------- | ----------------- | ---------- | ------ |
| 1   | [TASK-xxxx](../tasks/TASK-xxxx-slug.md) <title> | backend-developer | -          | todo   |

## Milestones

- [ ] M1 - <vertical slice that works end to end>

## Risks & mitigations

| Risk  | Impact       | Mitigation |
| ----- | ------------ | ---------- |
| <...> | high/med/low | <...>      |

## Definition of done

- [ ] All tasks `done` with tests passing
- [ ] `composer ci:check` passes
- [ ] Security review (REV) and QA review (REV) with verdict GO
- [ ] Requirement marked `delivered`

## Progress notes

- YYYY-MM-DD - <what changed in the plan and why>.
