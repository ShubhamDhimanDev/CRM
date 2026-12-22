---
id: TASK-0050
title: Build the pipelines and stages backend
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [44]
depends_on: [TASK-0046]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, backend, admin]
---

# TASK-0050: Build the pipelines and stages backend

## Description

Plan row #44. Admin Actions for pipelines and their stages, the stage purpose registry, the pipeline pack section and the pipeline settings. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#pipelines-module-pipelines) and K13.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #44. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #21, #22.

## Acceptance criteria

- [ ] Admins create, rename, reorder and archive pipelines; exactly one pipeline is the default; a pipeline holding open deals cannot be archived.
- [ ] Stages are added, renamed, reordered and archived; each pipeline keeps at least one open stage and exactly one won and one lost stage, which always sort last; a stage holding deals cannot be archived (#22).
- [ ] Stage keys and pipeline keys are generated slugs that never change; `required_fields` accepts only `value` and existing `cf.<key>` fields of deals.
- [ ] `StagePurposeRegistry` lets modules register purposes; a purpose is used by at most one stage per pipeline.
- [ ] The `pipelines` pack section seeds pipelines with stages; settings groups `pipelines.labels` and `pipelines.board` exist with the DES-0007 defaults.
- [ ] All changes need `pipelines.pipeline.update` (settings: `pipelines.settings.update`) and are audited.

## Implementation notes

- Files/areas: `app/Modules/Pipelines/Actions/`, admin controllers and routes under the admin panel.
- Lost reasons are in TASK-0056.
- Depends on: [TASK-0046](TASK-0046-contacts-pipelines-modules-schema.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0046 built (`in-review`); moved to `todo`.

## Outcome
