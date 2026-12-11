---
id: TASK-0015
title: Build the append-only audit log writer
type: task
status: done
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [17]
depends_on: [TASK-0014]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0006, ADR-0009]
tags: [m0, platform, audit]
---

# TASK-0015: Build the append-only audit log writer

## Description

Build the audit log writer first, so every later Platform Action (settings, roles, teams, modules, invitations) is audited from the start (dependency refined on 2026-12-10). Includes a model trait for record changes and a query for the viewer UI (TASK-0026).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #17. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #65.

## Acceptance criteria

- [x] A Platform Action records actor, subject, event, before/after diff, request metadata and time; there is no update or delete path for entries.
- [x] A model trait records create, update and delete with diffs; hidden and encrypted attributes are redacted.
- [x] A query class filters entries by user, subject type and date range with pagination.
- [x] Feature tests cover a create, an update diff, redaction of a secret attribute, and that entries cannot be changed through the application.

## Implementation notes

- Files/areas: `app/Modules/Platform/Actions/`, `app/Modules/Platform/Models/`, `app/Modules/Platform/Queries/`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0014](TASK-0014-platform-foundation-migrations.md).
- Follow the audit section of the TASK-0003 DES.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed (link REV): [REV-0004](../reviews/REV-0004-task-0015-audit-log-writer.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: TASK-0013 and TASK-0014 done; moved to `todo`.
- 2026-12-11 - backend-developer - started; moved to `in-progress`.
- 2026-12-11 - backend-developer - implemented the audit writer per DES-0003 "Audit log" (A8, A9): `AuditLog` model (append-only; model and builder write paths throw), `ActorType`/`AuditSource`/`ContextKey` enums, `Data\AuditEntry`, `Actions\RecordAudit` (actor/source/request-metadata resolution and the one redaction rule), trait `Contracts\Concerns\RecordsAudit`, `Queries\AuditLogQuery`, `CaptureRequestContext` middleware (appended to the `web` group by the Platform provider), `CaptureWorkerContext` listener (queue source, command/job origin), `AuditLogFactory`. Added a path-scoped `trait.unused` ignore to `phpstan.neon` because no model uses the trait yet (the trait was checked clean at level 7 through a temporary model). No migration changes. Results: `php artisan test --compact tests/Feature/Modules/Platform/RecordAuditTest.php tests/Feature/Modules/Platform/RecordsAuditTest.php tests/Feature/Modules/Platform/AuditLogQueryTest.php` 33 passed; `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; `composer ci:check` passed (vp check, tsc, Pint, PHPStan, 170 tests / 477 assertions). Moved to `in-review`.
- 2026-12-11 - qa-lead - reviewed in [REV-0004](../reviews/REV-0004-task-0015-audit-log-writer.md): verdict NO-GO. Gate green (170 tests / 477 assertions, Larastan 0 errors, Pint, `composer ci:check` passed). Blockers: `AuditLog::query()->updateOrInsert()` still updates an entry (finding 1); `RecordAudit` does not redact inside objects (collections, models, `ArrayObject`), so secrets and decrypted encrypted attributes can be stored (finding 2). Fix both with tests and re-request review. Status left unchanged by request; `project-manager`/main session to move the task back to `in-progress`.
- 2026-12-11 - backend-developer - QA review [REV-0004](../reviews/REV-0004-task-0015-audit-log-writer.md) NO-GO; back to `in-progress` to fix findings 1, 2, 4, 5 and 6.
- 2026-12-11 - backend-developer - fixed REV-0004 findings 1, 2, 4, 5 and 6 (3 and 7-12 left to their owners as asked). #1: `AuditLogBuilder` also blocks `updateOrInsert` and `updateFrom` (the only update/delete methods the Eloquent builder forwards to the base builder); immutability dataset gained `updateOrInsert`, `updateFrom`, `updateOrCreate`, `incrementOrCreate`. #2: `RecordAudit` turns every value into plain JSON data before redacting (models, `Arrayable` incl. collections and `AsArrayObject`, `ArrayObject`, `JsonSerializable`, `Traversable`, dates, enums, `Stringable`); a model value keeps only its attributes, with its own hidden, encrypted-cast and `auditRedact()` names redacted before any value is read; the trait no longer normalises values itself and never reads its redacted attributes. #4: the actor id is no longer captured by `CaptureRequestContext`; new listener `CaptureActorForQueuedWork` (`ContextDehydrating`) adds the signed-in user's id to the job's copy of the Context at dispatch time. #5: `auditLabel()` skips hidden, encrypted-cast, `auditRedact()` and secret-named attributes. #6: `actorId` of a missing user throws even without `actorType`; `event` or morph alias over 100 characters throws `LogicException`. Results: the three audit test files 51 passed / 161 assertions; `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors (trait re-checked clean at level 7 through a temporary model, removed); `composer test` passed (Pint, PHPStan, 188 tests / 530 assertions); `npm run types:check` passed. `composer ci:check` stopped at `vp check` on formatting in `docs/plans/PLAN-0001-phase-1-delivery.md` and `docs/tasks/README.md`, which this task must not edit; everything after that step was run separately and passed. Moved to `in-review`; re-review of findings 1 and 2 requested.
- 2026-12-11 - qa-lead - re-reviewed in [REV-0004](../reviews/REV-0004-task-0015-audit-log-writer.md) ("Re-review"): verdict still NO-GO. Findings 1, 4, 5 and 6 resolved and verified; gate green (188 tests / 530 assertions, Larastan 0 errors, Pint, `composer ci:check` passed). Finding 2 partly fixed: an Eloquent or base collection of models, a paginator or a `JsonResource` passed in `before`/`after`/`context` is converted by its own `toArray()`, so decrypted `encrypted` attributes and `auditRedact()` values are stored (`RecordAudit.php:266-268`). Fix that with a test and re-request review of finding 2 only. Status left unchanged by request.
- 2026-12-11 - main session - fixed the rest of REV-0004 finding 2: `RecordAudit` now walks collections (`Enumerable`), paginators and JSON resources item by item, so each model's own redactions apply and encrypted values are never decrypted. New dataset test covers an Eloquent collection, a plain collection, a length-aware paginator, a cursor paginator and a resource collection; all five fail without the fix. Re-review of finding 2 requested.
- 2026-12-11 - qa-lead - second re-review in [REV-0004](../reviews/REV-0004-task-0015-audit-log-writer.md) ("Second re-review"): finding 2 resolved (collections of models, paginators, resources and nested mixes probed; no secret stored). Verdict GO WITH FOLLOW-UPS; `composer ci:check` passed (193 tests / 540 assertions). Follow-ups 3 and 7-12 open for `project-manager` to place. Status left unchanged by request; ready to move to `done`.
- 2026-12-11 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0004, second re-review). TASK-0016 and TASK-0017 unblocked to `todo`. Findings 3 and 7-12 are follow-ups.

## Outcome

Files (all new unless marked):

- `app/Modules/Platform/Models/AuditLog.php`, `app/Modules/Platform/Models/Builders/AuditLogBuilder.php`
- `app/Modules/Platform/Enums/ActorType.php`, `AuditSource.php`, `ContextKey.php`
- `app/Modules/Platform/Data/AuditEntry.php`
- `app/Modules/Platform/Actions/RecordAudit.php`
- `app/Modules/Platform/Contracts/Concerns/RecordsAudit.php`
- `app/Modules/Platform/Queries/AuditLogQuery.php`
- `app/Modules/Platform/Http/Middleware/CaptureRequestContext.php`
- `app/Modules/Platform/Listeners/CaptureWorkerContext.php`
- `app/Modules/Platform/Listeners/CaptureActorForQueuedWork.php` (REV-0004 #4)
- `app/Modules/Platform/Database/Factories/AuditLogFactory.php`
- `app/Modules/Platform/Providers/PlatformServiceProvider.php` (changed: appends `CaptureRequestContext` to the `web` group)
- `phpstan.neon` (changed: `trait.unused` ignore for the audit trait until the first audited model exists)

Routes: none. Inertia props: none (the viewer is TASK-0026).

Behaviour:

- Redaction (one rule, in `RecordAudit`, applied to `diff` and `context`): every value is first turned into plain JSON data (models, collections and other `Arrayable`, `ArrayObject`, `JsonSerializable`, `Traversable`, dates as ISO 8601, enums, `Stringable`). A value is then stored as the string `[redacted]` when its key is in the subject's `$hidden`, has an `encrypted*` or `AsEncrypted*` cast, is listed by the model's `auditRedact()`, or its name contains `password`, `secret`, `token`, `api_key` or `credentials` (case-insensitive, at every depth); a model passed as a value is reduced to its attributes with its own hidden, encrypted and `auditRedact()` names redacted, without decrypting them. Other strings over 1,000 characters keep the first 1,000 plus `…`. Labels never use an attribute this rule hides.
- Immutability: `AuditLog::save()` on an existing row, `delete()`, `increment`/`decrement`, and the builder's `update`, `updateOrInsert`, `updateFrom`, `upsert`, `touch`, `increment*`, `decrement*`, `delete`, `forceDelete` and `truncate` throw `LogicException` (so `updateOrCreate` and `incrementOrCreate` on an existing row throw too). Raw `DB::table('audit_logs')` writes are only blocked by the optional DB-grant hardening (DES-0003 "Audit growth").
- Trait: events are `<morph-alias>.created|updated|deleted|restored`; diffs leave out the key and the created/updated/deleted timestamps; a timestamp-only update (`touch()`, the save inside `restore()`) records nothing; a soft delete records no diff, a permanent delete records the full `before`.
- Actor: the entry's actor, else the signed-in user, else the user id in the job's Context (added at dispatch time by `CaptureActorForQueuedWork`, so a sign-in or sign-out during the request is respected), else the system labelled with the command or job name. An `actorId` of a user that does not exist throws.
- Subjects must have a morph alias (A9); `RecordAudit` throws otherwise, and also when the event or the alias is longer than its 100-character column. The global `Relation::enforceMorphMap()` and the User alias are not set here.
- Query: `AuditLogQuery::paginate(actorId, subjectType, subjectId, event, from, until, perPage, cursor)`, newest first, cursor on `id`; date bounds compared in UTC with milliseconds.

Tests: `tests/Feature/Modules/Platform/RecordAuditTest.php`, `RecordsAuditTest.php`, `AuditLogQueryTest.php` (51 tests, 161 assertions).
