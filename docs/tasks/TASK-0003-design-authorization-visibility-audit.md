---
id: TASK-0003
title: Design authorization, teams, record visibility, invitations and the audit log
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [3]
depends_on: [TASK-0001]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0004, ADR-0007, ADR-0009, DES-0003]
tags: [m0, design, authorization, teams, audit, invitations]
---

# TASK-0003: Design authorization, teams, record visibility, invitations and the audit log

## Description

Design the Platform authorization model from ADR-0009 (permission registry, role templates, permission matrix, teams tree, `RecordVisibility` and `visibleTo`), invitation-only user onboarding (REQ-0001 A3) and the append-only audit log. `database-engineer` writes the schema section (teams, memberships, invitations, audit log).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #3. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64, #65, A3.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Defines the permission registry API, naming rule `<module-key>.<resource>.<ability>[.<scope>]`, the sync step and role-only granting; widest scope wins across roles.
- [x] Defines `RecordVisibility`, the `visibleTo($user, $permission)` scope contract (owner and team columns), visible-team-id caching and invalidation, and the `Gate::before` order (module disabled first, then Owner).
- [x] Defines invitation-only onboarding: signed expiring invitations, acceptance, first Owner via `crm:install` only, last-Owner guard.
- [x] Schema section by `database-engineer`: teams (tree), team memberships with primary team, invitations, audit log (actor, subject, event, before/after, request metadata, time) with indexes; portable to SQLite and MySQL (ADR-0007). _Drafted by software-architect in DES-0003; reviewed and corrected by `database-engineer` on 2026-12-10._
- [x] Defines which secrets/attributes are redacted from audit diffs and the architecture test that allows spatie write APIs only in Platform.
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0001](TASK-0001-design-module-map-phase-1.md).
- `database-engineer` contributes the schema section; `software-architect` owns the document.

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [x] Schema section by `database-engineer` (when the description says so) - drafted by software-architect, reviewed by `database-engineer` 2026-12-10
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - main session - unblocked: TASK-0001 done (DES-0001 approved); moved to `todo`.
- 2026-12-10 - software-architect - started. The task assigns the schema section to `database-engineer`; software-architect writes it as a clearly marked draft in the DES for `database-engineer` review (instruction from the main session, 2026-12-10).
- 2026-12-10 - software-architect - draft complete: [DES-0003](../designs/DES-0003-authorization-visibility-audit.md) (status `draft`), indexed in `docs/designs/README.md`. Covers the single Gate::before order, permission registry and sync, roles and guards (last Owner, no self-escalation), teams tree with visible-team caching, visibleTo/RecordVisibility, invitation-only onboarding, the append-only audit log with redaction rules, and the spatie architecture tests. The schema section (spatie additions, teams, team_user, users columns, invitations, audit_logs) is written by software-architect as a marked draft for `database-engineer` review. Moved to `in-review`; `done` requires that review and the user's approval of DES-0003.
- 2026-12-10 - main session - the user approved DES-0003 ("Approve all three"); DES-0003 `approved`. Task stays `in-review` until `database-engineer` reviews the schema section (acceptance criterion).
- 2026-12-10 - database-engineer - schema section reviewed in DES-0003: passes with non-behavioural corrections applied in place and a dated review note added (draft marker removed). Changes: FKs to `teams`, and FKs to `users` outside the `team_user` pivot, made `restrictOnDelete` (`users.primary_team_id`, `invitations.primary_team_id`, `invitations.accepted_user_id`, `audit_logs.actor_id` were `nullOnDelete`); `audit_logs.changes` renamed `diff` (Eloquent `$changes` collision); added audit index (`subject_type`, `id`) for the record-type filter; `team_user` user index widened to (`user_id`, `team_id`); explicit FK indexes for SQLite; `roles.label` `default('')` for SQLite ALTER; added index map, portability rules (TIMESTAMP 2038 range, UTC, millisecond `$dateFormat`) and audit growth/archival notes (no MySQL partitioning). No behavioural changes; no open questions. Last remaining acceptance criterion met and the user approved DES-0003 on 2026-12-10, so moved to `done` (design task; gate per the main session's instruction).

## Outcome

Approved design: [DES-0003](../designs/DES-0003-authorization-visibility-audit.md) (status `approved`, user approval 2026-12-10). Schema section (spatie `roles` additions, `teams`, `team_user`, `users.primary_team_id`/`deactivated_at`, `invitations`, `audit_logs` with index map and growth notes) reviewed by `database-engineer` on 2026-12-10; migrations follow in [TASK-0014](TASK-0014-platform-foundation-migrations.md). Files: `docs/designs/DES-0003-authorization-visibility-audit.md`. No routes or tests (design task).
