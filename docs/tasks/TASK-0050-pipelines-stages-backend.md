---
id: TASK-0050
title: Build the pipelines and stages backend
type: task
status: in-review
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

- [x] Admins create, rename, reorder and archive pipelines; exactly one pipeline is the default; a pipeline holding open deals cannot be archived.
- [x] Stages are added, renamed, reordered and archived; each pipeline keeps at least one open stage and exactly one won and one lost stage, which always sort last; a stage holding deals cannot be archived (#22).
- [x] Stage keys and pipeline keys are generated slugs that never change; `required_fields` accepts only `value` and existing `cf.<key>` fields of deals.
- [x] `StagePurposeRegistry` lets modules register purposes; a purpose is used by at most one stage per pipeline.
- [x] The `pipelines` pack section seeds pipelines with stages; settings groups `pipelines.labels` and `pipelines.board` exist with the DES-0007 defaults.
- [x] All changes need `pipelines.pipeline.update` (settings: `pipelines.settings.update`) and are audited.

## Implementation notes

- Files/areas: `app/Modules/Pipelines/Actions/`, admin controllers and routes under the admin panel.
- Lost reasons are in TASK-0056.
- Depends on: [TASK-0046](TASK-0046-contacts-pipelines-modules-schema.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0046 built (`in-review`); moved to `todo`.
- 2026-12-22 - main session - built the pipelines admin backend: Actions `CreatePipeline` (starting stages New, Won, Lost when none are given; at least one open and exactly one won and one lost stage; the first pipeline is the default), `RenamePipeline`, `SetDefaultPipeline`, `ReorderPipelines`, `ArchivePipeline` (refused for the default pipeline and while it has open deals), `UnarchivePipeline`, `CreateStage` (open only, placed before won and lost), `UpdateStage` (name, purpose, required fields; key and type fixed), `ReorderStages`, `ArchiveStage` (refused for won and lost, the last active open stage and a stage holding deals), `UnarchiveStage` (refused when its purpose was taken meanwhile); shared `PipelineKeys` (generated snake_case slugs with `_2`, `_3`, ...) and `StageRules` (names, purposes, required fields, renumbering with won and lost last). `Contracts\StagePurposeRegistry` with `Data\StagePurpose` (`<module>.<name>` keys; purposes of switched-off modules not offered). Settings groups `pipelines.labels` ("Deal"/"Deals") and `pipelines.board` (30 days). The `pipelines` pack section (`PipelinesSeeder`) and pack files: generic "Sales" (New, Contacted, Proposal sent, Negotiation, Won, Lost) and mobile-service "Retail" and "Fleet / Business", which stay pending until Quotes and Scheduling register their purposes. Permissions `pipelines.pipeline.update` and `pipelines.settings.update` (admin). Admin routes `pipelines.admin.*` under `/admin/pipelines` (12 routes) rendering `pipelines/admin/pipelines`. Reorders are one audit entry each (`pipelines.pipeline.reordered`, `pipelines.stage.reordered`); every other change is audited through `RecordsAudit`. Recorded as a dated amendment to DES-0007. The pack tests' stand-in `pipelines` section (with `RecordingSectionSeeder`) was renamed `testing_records`, because the real seeder now owns `pipelines`. Checked with one throwaway test file (6 tests, 68 checks: keys and default, stage shape, adding and placing stages, purposes and required fields, reorder and its audit, every archive refusal, unarchive with a taken purpose, default switching, pipeline reorder, settings defaults, generic pack seeding, mobile-service pending, admin routes and the 403); deleted. Gate: 1583 tests, Larastan and Pint pass. MySQL not tried. Tests and QA postponed by the user; missing tests listed on TASK-0043.

## Outcome

Files: `app/Modules/Pipelines/` - `Actions/` (the eleven Actions above, `PipelineKeys`, `StageRules`), `Contracts/StagePurposeRegistry.php`, `Data/{StagePurpose,StageDefinition}.php`, `Data/Settings/{PipelineLabelsSettings,PipelineBoardSettings}.php`, `Database/PackSeeders/PipelinesSeeder.php`, `Http/Controllers/Admin/{PipelineController,StageController}.php`, `Http/Requests/{PipelineNameRequest,ReorderRequest,StageRequest}.php`, `routes/web.php`; `app/Modules/Platform/Packs/{generic,mobile-service}/pipelines.php`.

Notes for the next tasks:

- TASK-0069: the page is `resources/js/pages/pipelines/admin/pipelines.tsx` (the `<module>/admin/<page>` convention, not `pages/admin/pipelines/`); props `pipelines` (with `stages`, `openDeals`, per-stage `deals`), `purposes` and `requiredFieldOptions`. Refusals come back as errors keyed `name`, `type`, `purpose`, `required_fields`, `order`, `pipeline` or `stage`. Add the admin navigation item and the settings sections for `pipelines.labels` and `pipelines.board` (permission `pipelines.settings.update`) with the pages; they were left out so the admin menu has no link to a missing page.
- Quotes and Scheduling register their purposes with `callAfterResolving(StagePurposeRegistry::class, ...)`; `AdvanceDealToPurpose` (TASK-0051/0055) ignores archived stages.
- TASK-0051 implements `ContactAccessContributor` and `ContactDeletionGuard` for contacts and uses `Pipeline::where('is_default', true)` for new deals.
- Not built: lost reasons (TASK-0056).
