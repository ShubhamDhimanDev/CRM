---
id: TASK-0001
title: Design the module map and Phase 1 module contents
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [1]
depends_on: []
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0003, ADR-0005, ADR-0006, ADR-0009, DES-0001]
tags: [m0, design, modules, architecture]
---

# TASK-0001: Design the module map and Phase 1 module contents

## Description

Refine the initial module map in ADR-0005 section 6 into a design that every M0-M4 task can follow: which modules exist in Phase 1, what each owns, its public surface, module keys and allowed dependencies. This is the first design gate of [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md); all other designs and the Platform skeleton (TASK-0013) depend on it.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #1. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: all Phase 1 features.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] The DES lists every Phase 1 module with its key (used in permission names and `module:<key>` middleware), owned entities, public surface, core or optional flag, and allowed dependencies; the dependency graph is acyclic.
- [x] Every Phase 1 capability in REQ-0001 (41 SOW features and A1-A4) is mapped to exactly one owning module.
- [x] The DES states the architecture-test rules TASK-0013 implements (internals only used inside their module, allowed dependency list, shared kernel depends only on Platform, no `dd`/`dump`/`ray`).
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only (no code).
- Start from ADR-0005 sections 1, 5 and 6 and ADR-0009 section 5 (module enablement).
- Keep module names generic; no client or industry terms.

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [ ] Schema section by `database-engineer` (when the description says so) - not applicable: DES-0001 has no schema
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - software-architect - started.
- 2026-12-10 - software-architect - draft complete: [DES-0001](../designs/DES-0001-module-map-phase-1.md) (status `draft`), indexed in `docs/designs/README.md`. Covers 15 Phase 1 modules with keys, core/optional flags, owned entities, public surface, H/G/E dependency matrix (acyclic, layered), events published/consumed, ownership of all 41 Phase 1 SOW features + A1-A4, plan rows per module, and the architecture-test rules for TASK-0013. `npm run check:fix` and `npm run check` pass. Moved to `in-review`; `done` requires the user to approve DES-0001.
- 2026-12-10 - main session - the user approved DES-0001 ("Approve DES-0001"); DES-0001 set to `approved`; task `done` (user approval per RULES §4).

## Outcome

Delivered [DES-0001](../designs/DES-0001-module-map-phase-1.md), approved by the user on 2026-12-10. Unblocks TASK-0002, TASK-0003, TASK-0004 and TASK-0013.
