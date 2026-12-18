---
id: LOG-2026-12-10
title: Agent team and documentation system set up
type: log
status: final
owner: main-session
created: 2026-12-10
updated: 2026-12-11
related: [ADR-0001, ADR-0002, ADR-0003]
tags: [setup]
---

# 2026-12-10: Agent team and documentation system set up

## Summary

Researched the fresh Laravel 13 + Inertia v3 + React 19 starter kit, set up
nine role agents, and created the `docs/` system with rules, templates and
indexes. No CRM features exist yet.

## Done

- Agents created in `.claude/agents/`: project-manager, software-architect,
  database-engineer, backend-developer, frontend-developer, tester, qa-lead,
  security-analyst, devops-engineer.
- `docs/` created with `RULES.md`, section indexes and templates.
- Agents and `AGENTS.md` told to follow `docs/RULES.md`.
- Git initialized: initial commit on `main`, `dev` branch created for all work.
  `.gitignore` changed so agents, skills, `AGENTS.md` and Boost config are tracked.
- First client Scope of Work read (2026-11-14 SOW: 12 modules, 70 features, 3 phases).
  The user set a hard constraint: the CRM must stay product-agnostic.
- `software-architect` compared 5 architecture styles and proposed a modular
  monolith in ADR-0003. It is awaiting the user's decision.
- The user accepted ADR-0003 (modular monolith).
- The user answered ADR-0003's questions: one install per brand (not SaaS),
  `app/Modules/{Name}`, MySQL in production on any VPS with manual deploys,
  universal core with room for client custom code. `software-architect`
  recorded these as ADR-0004/0005/0007 (accepted) and ADR-0006 (proposed), and
  amended ADR-0003. `docs/RULES.md` gained an "Amending" rule.
- All 9 agents and `AGENTS.md` updated: multi-tenancy removed, single-brand
  install, record-level access, `app/Modules`, MySQL production.
- The user answered ADR-0006's questions: both extension forms allowed,
  extensions may add their own dependencies, install-wide module switches in
  the admin panel, `extensions/` folder approved, N-2 major support,
  `spatie/laravel-permission` with team/branch visibility, MySQL CI and backup
  tool deferred to Phase 2. `software-architect` accepted ADR-0006, wrote
  ADR-0008 and ADR-0009, and amended ADR-0002/0003/0004/0005/0007.
- Main session added the missing `accounts` (finance) default role to
  ADR-0009, matching the SOW's fifth role.
- Agents and `AGENTS.md` updated for spatie permissions, extensions and the
  versioning policy. Committed to `dev` as `ce356b1`.
- `project-manager` drafted REQ-0001 (70 SOW features as generic
  capabilities: 37 Must, 26 Should, 7 Nice; 42 in Phase 1) and PLAN-0001
  (Phase 1: 42 features + platform foundations, 9 design gates, milestones
  M0-M4, 115 placeholder task rows). Main session checked the Phase 1 count
  against the SOW feature table. Both are `draft`, awaiting the user.
- The user answered the drafts' questions: one Meta app per client; Google
  Workspace first (Microsoft 365 later); email-only first (SMS later);
  recommended packages approved, payments open for Stripe and PayPal;
  invite-only users; leads CSV export and receipt email in Phase 1; Shoulds
  may slip to 1.x; one vendor staging server; backups to Phase 2.
  `project-manager` applied them: Phase 1 is now 41 SOW features + A1-A4,
  120 plan rows, and REQ-0001 lists client sign-off items C1-C6.
- The user approved REQ-0001 and PLAN-0001. `project-manager` created the M0
  tasks TASK-0001 to TASK-0045 (5 large rows split; TASK-0012 package
  approvals `done`).
- `software-architect` wrote DES-0001 (module map, 15 modules, dependency
  matrix, architecture-test rules) for TASK-0001, now `in-review` pending the
  user's approval of DES-0001.
- The user approved DES-0001. TASK-0001 `done`; TASK-0002, TASK-0003,
  TASK-0004 and TASK-0013 unblocked to `todo`. `software-architect` started on
  the TASK-0002 to TASK-0004 designs (DES-0002 to DES-0004).
- DES-0002 (settings/branding/admin panel/registries), DES-0003
  (authorization/teams/visibility/invitations/audit) and DES-0004
  (integrations/webhooks) drafted; TASK-0002 to TASK-0004 `in-review`.
- The user approved DES-0002, DES-0003 and DES-0004. TASK-0002 and TASK-0004
  `done`; TASK-0003 stays `in-review` until `database-engineer` reviews its
  schema section, which gates TASK-0005, TASK-0006, TASK-0007 and TASK-0014.
- `database-engineer` reviewed the DES-0003 schema: passed with
  non-behavioural corrections (restrict-on-delete foreign keys, audit column
  renamed to `diff`, extra indexes, SQLite/MySQL portability notes, audit
  growth notes). TASK-0003 `done`; TASK-0005 and TASK-0006 `todo`.
- `software-architect` drafted DES-0005 (custom fields with typed value rows,
  tags, saved views, list registry) and DES-0006 (`crm:install`,
  `crm:upgrade`, version store, PHP-array industry packs seeded once per item);
  TASK-0005 and TASK-0006 `in-review`. `database-engineer` reviewed the
  DES-0005 schema: passed with non-behavioural corrections (fewer value
  indexes, binary collation for tag names on MySQL, date/number/sort notes);
  one question for the user on where empty custom-field values sort.
- The user approved DES-0005 and DES-0006 and decided that records without a
  value sort last in both directions (added to DES-0005). TASK-0005 and
  TASK-0006 `done`; TASK-0007 and TASK-0010 unblocked to `todo`.
- (2026-12-11) `software-architect` drafted DES-0007 (CRM core domain and
  schema; D3 decided as one record for lead and deal) and DES-0008
  (automation, notifications, templates, timed jobs via a `scheduled_actions`
  table); TASK-0007 and TASK-0010 `in-review`. `database-engineer` reviewed
  the DES-0007 schema: passed with non-behavioural corrections and raised 5
  behaviour questions (note deletion, board card order, inactive lead
  sources, deal value precision, re-creating deleted automation tasks).
- (2026-12-11) The user approved DES-0007 and DES-0008 with the recommended
  answers: notes and call logs soft-deleted and audited; board ordered by time
  in stage (no manual order); lead sources get an on/off switch; deal value
  follows TASK-0008's money rule (3-decimal currencies supported); deleted
  automation tasks are not re-created. The architect applied them to DES-0007
  (K16-K20). TASK-0007 and TASK-0010 `done`; TASK-0008, TASK-0011 and
  TASK-0039 unblocked to `todo`.
- (2026-12-11) `software-architect` drafted DES-0009 (install-wide money rule
  on `decimal(19,4)` and `BcMath\Number`, tax, catalogue, quotes, gap-free
  numbering, PDFs, public links) and DES-0010 (scheduling and bookings);
  TASK-0008 and TASK-0011 `in-review`. `database-engineer` reviewed both
  schemas: passed with non-behavioural corrections; 3 behaviour questions for
  the user.
- (2026-12-11) The user approved DES-0009 and DES-0010 with the recommended
  answers: case-insensitive SKUs (`sku_normalized`), checkpointed bulk price
  change runs, and deleting a deal cancels its scheduled bookings (new
  `DealDeleted` event). The architect also made Quotes cancel a deleted deal's
  open quotes and revoke their links. Amendment notes written in DES-0001,
  0002, 0006, 0007 and 0008. TASK-0008 and TASK-0011 `done`; TASK-0009
  unblocked to `todo`.
- (2026-12-11) The user approved requiring `ext-bcmath` and `ext-intl` in
  `composer.json`. Added `ext-bcmath` (lock refreshed with
  `composer update --lock`; no package versions changed; 42 tests pass).
  `ext-intl` is held: the local PHP has `php_intl.dll` but `;extension=intl`
  is commented out in `C:\php\php.ini`, so Composer's platform check would
  stop the app.
- (2026-12-11) With the user's OK, enabled `extension=intl` in
  `C:\php\php.ini` (backup `C:\php\php.ini.bak-2026-12-11`) and added
  `ext-intl` to `composer.json`; lock refreshed, no package versions changed,
  42 tests pass.
- (2026-12-11) `software-architect` drafted DES-0011 (invoices, payments,
  receipts, gateway contract; invoice trigger defaults to deal won and
  automatic invoices default to drafts); TASK-0009 `in-review`.
  `database-engineer` reviewed its schema: passed with non-behavioural
  corrections (lock order, payment deadlock fix, dashboard index) and 3
  behaviour questions.
- (2026-12-11) The user approved DES-0011 with the recommended answers:
  discarded automatic drafts kept as `discarded` tombstones, gateway refunds
  stored in `payment_refunds` (new permission `payments.refund.acknowledge`),
  and voiding expires open checkouts (`expireCheckout` on the gateway
  contract). Amendment notes written in DES-0002, DES-0007 and DES-0008.
  TASK-0009 `done`: all M0 design gates (TASK-0001 to TASK-0011) are complete.
  No further tasks unblocked; all M0 build tasks chain from TASK-0013.
- (2026-12-11) `backend-developer` built TASK-0013: the Platform module
  skeleton (`PlatformModule`, `ModuleDefinition` contract, `DependencyKind`
  enum, `PlatformServiceProvider` registered first among module providers),
  listener discovery in `app/Modules/*/Listeners`, and architecture tests for
  DES-0001 rules 1-6 driven by each module's definition class. Each rule was
  shown to fail with temporary fixture modules, since removed. The run was
  interrupted twice (network error, usage limit) and resumed from disk. The
  main session reran the gate: 66 tests pass, Larastan 0 errors,
  `composer ci:check` passes. TASK-0013 `in-review`.
- (2026-12-11) `qa-lead` reviewed TASK-0013 in REV-0001: GO WITH FOLLOW-UPS,
  six Minor findings, every rule shown to fail on a real violation. The main
  session fixed finding 1 (rules 2-3 no longer exempt a module's definition
  class) and proved it with a fixture. TASK-0013 `done`; TASK-0014 unblocked
  to `todo`. Committed on `dev`.
- (2026-12-11) The user started TASK-0014 and TASK-0039 in parallel.
  `database-engineer` wrote 12 Platform migrations (DES-0002/0003/0005) with
  a schema test of tables, 34 indexes and 16 foreign keys; migrate, rollback
  and re-migrate pass on SQLite. MySQL 8 not run (Docker daemon off, no Sail;
  nothing installed). Deviation: `settings.updated_by` is restrict, not
  DES-0002's `nullOnDelete`, per DES-0003; DES-0002 needs an amendment.
  Install/upgrade and pack tables left to TASK-0027. `devops-engineer` added
  the queue worker (all seven named queues by priority) and the scheduler to
  `php artisan dev` through Laravel 13's dev-command registry (composer.json
  unchanged), a `QueueName` enum, daily `queue:prune-failed`, a failed-job
  listener that logs and optionally emails `QUEUE_FAILED_ALERT_MAIL_TO`
  (throttled; to become an Owner/Admin notification after TASK-0017), and
  the `queue-workers-and-scheduler` guide. The main session limited the
  dev-process registration to console runs and reran the gate: 137 tests
  pass, Larastan 0 errors, `composer ci:check` passes. Both `in-review`.
- (2026-12-11) `qa-lead` reviewed both: REV-0002 (TASK-0014) and REV-0003
  (TASK-0039), GO WITH FOLLOW-UPS each. The only Major, no MySQL 8 run yet,
  is recorded as a release condition for TASK-0040. The main session fixed
  REV-0003 findings 1, 2 and 5 (alert throttle released on send failure;
  alert email carries the exception class and failed job ID, not the
  message, which can hold record data; guide notes on `retry_after`) and
  added DES-0002's amendment note for `settings.updated_by`. TASK-0014 and
  TASK-0039 `done`; TASK-0015 unblocked to `todo`. Committed on `dev`.
- (2026-12-11) `backend-developer` built TASK-0015: `AuditLog` model and
  builder that refuse updates and deletes, `ActorType`/`AuditSource`/
  `ContextKey` enums, `AuditEntry` data, the `RecordAudit` action (one
  redaction rule: hidden, encrypted, model-listed and secret-named keys stored
  as `[redacted]`; long strings cut at 1,000 characters), the `RecordsAudit`
  trait (changed keys only, timestamps excluded), `AuditLogQuery` (actor,
  subject, event and date filters, cursor pagination), a web middleware and a
  worker listener that put request id, IP, user agent, actor and source in
  hidden Context. Added a narrow `trait.unused` ignore in `phpstan.neon` until
  the first audited model exists. The main session reran the gate: 170 tests
  pass, Larastan 0 errors, `composer ci:check` passes. TASK-0015 `in-review`.
- (2026-12-11) `qa-lead` reviewed TASK-0015 in REV-0004: NO-GO on two
  blockers (`updateOrInsert` could change an entry; objects in diffs and
  context were stored unredacted, a model even with its encrypted value
  decrypted). `backend-developer` fixed both plus findings 4-6 (actor
  captured at dispatch, labels skip redacted fields, unknown actor and
  over-long event/alias throw). The re-review found lists of models still
  leaking; the main session made `RecordAudit` walk collections, paginators
  and resources item by item, proven by a test that fails without the fix.
  Second re-review: GO WITH FOLLOW-UPS. TASK-0015 `done`; TASK-0016 and
  TASK-0017 unblocked to `todo`. 193 tests pass. Committed on `dev`.
- (2026-12-14) The user started TASK-0016 and TASK-0017 in parallel
  (`backend-developer` each). TASK-0016: typed settings service
  (`Contracts\Settings`, cached forever under one key, scoped memo per
  request/job, cleared after commit), audited `UpdateSettings` Action
  (changed keys only, `SettingsUpdated` event), groups `platform.brand`,
  `platform.business`, `platform.regional`, `platform.email`, `Data\Currency`
  (ISO 4217), brand applied to the framework by a web middleware and a queue
  listener, `APP_NAME` kept only as the fallback, and an architecture test
  against brand values read from `config()`. Not built, pending a decision:
  tax (`catalogue.tax`) and payment terms/bank details (`billing.payment_terms`),
  owned by modules that don't exist yet per DES-0002, and numbering patterns
  (DES-0009 `number_sequences`, a new migration). TASK-0017:
  `spatie/laravel-permission` 8.6.1 (teams off, its gate hook off), its
  migration moved into Platform plus `label`/`description`/`is_system` on
  `roles`, a permission registry with name validation, `crm:permissions:sync`
  (creates, never deletes; six role templates), audited role Actions with
  Owner/system-role/last-Owner rules, one `Gate::before` rule (active Owner
  passes; only declared permissions count), `Relation::enforceMorphMap()` with
  `platform.user`/`role`/`permission`/`setting`. The main session reran the
  gate on the combined work: 345 tests pass, Larastan 0 errors, Pint clean,
  `composer audit` clean, `migrate:fresh` and sync twice (12 permissions, 6
  roles, then no changes). Both `in-review`; not committed. MySQL 8 not run.
- (2026-12-14) The user chose option (a): Platform owns tax and payment terms.
  `software-architect` amended DES-0001/0002/0003/0006/0009/0011
  (`platform.tax` with rates as a settings list whose percentages never
  change, `platform.payment_terms` with unencrypted bank details, permission
  `platform.commerce_settings.update`, numbering kept in M2). The user
  approved it and decided: `prices_include_tax` locks once money is stored
  (DES-0002 P9, money-value registry), and every active Owner is emailed when
  bank details change (P10, masked values, queued). `backend-developer` built
  both groups, the guard hook, the money locks and the alert.
- (2026-12-14) `qa-lead` reviewed both: REV-0005 (TASK-0016) and REV-0006
  (TASK-0017), GO WITH FOLLOW-UPS. Fixed before commit: settings cache could
  keep rolled-back or stale values (now written after commit with a version
  token); a repeated bank-details label hid changes (labels distinct, alert
  matches robustly); a set currency could be cleared; the brand `config()`
  scan missed `config()->string(...)` (`FailedJobAlert` now reads the brand
  from settings); queue workers kept revoked permissions (version-checked
  reload per job). Both agents paused once at the usage limit and resumed.
  The main session reran the gate: 423 tests pass, Larastan 0 errors,
  `composer ci:check` passes. TASK-0016 and TASK-0017 `done`; TASK-0018,
  0019, 0022, 0027, 0028 and 0033 unblocked to `todo`.
- (2026-12-14) Committed TASK-0016/0017 on `dev` (b5747be) on the user's
  go-ahead. `software-architect` amended DES-0003 with "Delegation limits"
  (D1-D8) for REV-0006 finding 1; the user approved it and chose the
  recommended answer to all four questions (only the Owner manages Admins;
  only the Owner hands out all four access-management permissions; role keys
  fixed for every role; resend makes the resender the inviter).
  `backend-developer` built D1-D5, D7 and D8 (`AccessRules`, `HeldGrants`,
  `EscalationPathsTest`); D6 waits for TASK-0020. In parallel another
  `backend-developer` built TASK-0018 (module registry, module switching,
  `module:` middleware, gate step 1, navigation and permission props).
- (2026-12-14) `qa-lead`: REV-0007 (TASK-0018) GO WITH FOLLOW-UPS, six minor
  findings; REV-0006 re-review of finding 1 GO WITH FOLLOW-UPS (R1-R3
  minor). Main session reran the gate: 534 tests pass, Larastan 0 errors,
  `composer ci:check` passes, `composer audit` clean. TASK-0018 `done`;
  TASK-0021, 0031 and 0037 unblocked to `todo`.
- (2026-12-17) The user asked for build progress (about 7% of Phase 1 code, 15%
  with designs; M0 code about 27%) and to start the next M0 tasks in
  parallel. Six developers built TASK-0019, 0021, 0022, 0028, 0033 and 0037
  (TASK-0027 and 0031 held: they build on this batch). All six paused at the
  usage limit and resumed. Three `qa-lead`s reviewed: REV-0008 to REV-0013,
  all GO WITH FOLLOW-UPS, five majors (team cache race, notification lock
  kept after rollback, lost automation trigger on a planning error, missing
  storage link for brand images, plus the custom-field and admin minors),
  all fixed with failing-first tests. `software-architect` amended
  DES-0001/0003/0005/0008 (Automation -> Notifications hard edge and the
  rule-failed alert; `/settings/<key>` personal pages and three-part route
  names; scheduler entries on UTC; definition audit in Actions; per-user
  member version in the team cache). The user decided `platform.user.update`
  governs a user's teams. Main session reran the gate: 1003 tests,
  Larastan 0 errors, `composer ci:check` passes. `composer audit` now
  reports 35 advisories published 2026-12-16/17 against existing Symfony
  8.2.0 and Guzzle 8.6.5 packages; patch updates are available; the user chose not to
  apply them yet (2026-12-17). Six tasks `done`; TASK-0020, 0023, 0026, 0029, 0034, 0035, 0038
  and 0042 unblocked.

## Status changes

| ID                                           | From        | To                                   |
| -------------------------------------------- | ----------- | ------------------------------------ |
| ADR-0001                                     | -           | accepted                             |
| ADR-0002                                     | -           | accepted                             |
| ADR-0003                                     | -           | proposed                             |
| ADR-0003                                     | proposed    | accepted                             |
| ADR-0004                                     | -           | accepted                             |
| ADR-0005                                     | -           | accepted                             |
| ADR-0006                                     | -           | proposed                             |
| ADR-0007                                     | -           | accepted                             |
| ADR-0006                                     | proposed    | accepted                             |
| ADR-0008                                     | -           | accepted                             |
| ADR-0009                                     | -           | accepted                             |
| REQ-0001                                     | -           | draft                                |
| PLAN-0001                                    | -           | draft                                |
| REQ-0001                                     | draft       | approved                             |
| PLAN-0001                                    | draft       | approved                             |
| TASK-0001..0045                              | -           | created (1 todo, 1 done, 43 backlog) |
| TASK-0001                                    | todo        | in-review                            |
| DES-0001                                     | -           | draft                                |
| DES-0001                                     | draft       | approved                             |
| TASK-0001                                    | in-review   | done                                 |
| TASK-0002/0003/0004/0013                     | backlog     | todo                                 |
| TASK-0002/0003/0004                          | todo        | in-review                            |
| DES-0002/0003/0004                           | -           | draft                                |
| DES-0002/0003/0004                           | draft       | approved                             |
| TASK-0002/0004                               | in-review   | done                                 |
| TASK-0003                                    | in-review   | done                                 |
| TASK-0005/0006                               | backlog     | todo                                 |
| TASK-0005/0006                               | todo        | in-review                            |
| DES-0005/0006                                | -           | draft                                |
| DES-0005/0006                                | draft       | approved                             |
| TASK-0005/0006                               | in-review   | done                                 |
| TASK-0007/0010                               | backlog     | todo                                 |
| TASK-0007/0010                               | todo        | in-review                            |
| DES-0007/0008                                | -           | draft                                |
| DES-0007/0008                                | draft       | approved                             |
| TASK-0007/0010                               | in-review   | done                                 |
| TASK-0008/0011/0039                          | backlog     | todo                                 |
| TASK-0008/0011                               | todo        | in-review                            |
| DES-0009/0010                                | -           | draft                                |
| DES-0009/0010                                | draft       | approved                             |
| TASK-0008/0011                               | in-review   | done                                 |
| TASK-0009                                    | backlog     | todo                                 |
| TASK-0009                                    | todo        | in-review                            |
| DES-0011                                     | -           | draft                                |
| DES-0011                                     | draft       | approved                             |
| TASK-0009                                    | in-review   | done                                 |
| TASK-0013                                    | todo        | in-progress                          |
| TASK-0013                                    | in-progress | in-review                            |
| REV-0001                                     | -           | open (GO WITH FOLLOW-UPS)            |
| TASK-0013                                    | in-review   | done                                 |
| TASK-0014                                    | backlog     | todo                                 |
| TASK-0014/0039                               | todo        | in-progress                          |
| TASK-0014/0039                               | in-progress | in-review                            |
| REV-0002/0003                                | -           | open (GO WITH FOLLOW-UPS)            |
| TASK-0014/0039                               | in-review   | done                                 |
| TASK-0015                                    | backlog     | todo                                 |
| TASK-0015                                    | todo        | in-progress                          |
| TASK-0015                                    | in-progress | in-review                            |
| REV-0004                                     | -           | open (NO-GO)                         |
| TASK-0015                                    | in-review   | in-progress                          |
| TASK-0015                                    | in-progress | in-review                            |
| REV-0004                                     | NO-GO       | GO WITH FOLLOW-UPS (still open)      |
| TASK-0015                                    | in-review   | done                                 |
| TASK-0016/0017                               | backlog     | todo                                 |
| TASK-0016/0017                               | todo        | in-progress                          |
| TASK-0016/0017                               | in-progress | in-review                            |
| REV-0005/0006                                | -           | open (GO WITH FOLLOW-UPS)            |
| TASK-0016/0017                               | in-review   | done                                 |
| TASK-0018/0019/0022/0027/0028/0033           | backlog     | todo                                 |
| DES-0003 (delegation limits)                 | -           | approved                             |
| REV-0007                                     | -           | open (GO WITH FOLLOW-UPS)            |
| TASK-0018                                    | todo        | done                                 |
| TASK-0021/0031/0037                          | backlog     | todo                                 |
| REV-0008 to REV-0013                         | -           | open (GO WITH FOLLOW-UPS)            |
| TASK-0019/0021/0022/0028/0033/0037           | todo        | done                                 |
| TASK-0020/0023/0026/0029/0034/0035/0038/0042 | backlog     | todo                                 |

## Decisions made

- [ADR-0001](../decisions/ADR-0001-record-decisions-and-work-in-docs.md) -
  record decisions and work in `docs/`.
- [ADR-0002](../decisions/ADR-0002-dev-main-branching-workflow.md) -
  work on `dev`; the user merges `dev` into `main` on GitHub and deploys.
- [ADR-0003](../decisions/ADR-0003-application-architecture-style.md) -
  build the CRM as a modular monolith in the existing Laravel/Inertia app.
- [ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md) -
  one install per brand, no multi-tenancy, not SaaS.
- [ADR-0005](../decisions/ADR-0005-module-structure-app-modules.md) -
  modules in `app/Modules/{Name}`.
- [ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md) -
  MySQL 8 in production, any VPS, manual deploys; SQLite locally.
- [ADR-0006](../decisions/ADR-0006-customisation-and-extensibility.md) -
  universal core, packs, per-client extensions (folder or Composer package).
- [ADR-0008](../decisions/ADR-0008-release-versioning-support-policy.md) -
  major versions, current + 2 previous supported.
- [ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md) -
  `spatie/laravel-permission`, own/team/all visibility over teams/branches.

## Blockers / risks

- No GitHub remote is configured yet, so nothing has been pushed.
- Deferred to Phase 2: MySQL CI job and backup tool choice (daily backups are
  still required).

## Next steps

- Open questions for the user: release cadence for majors; whether client
  contracts state that the vendor owns extension code and licenses it.
- Open: 35 advisories (2026-12-16/17) against Symfony 8.2.0 and Guzzle
  8.6.5; patch updates to 8.2.2 / 8.8.1 deferred by the user on 2026-12-17.
  Apply before any client install.
- Start the next M0 batch: TASK-0027, 0031 and the newly unblocked TASK-0020,
  0023, 0026, 0029, 0034, 0035, 0038, 0042.
- `backend-developer`: build the `automation.rule_failed` alert per the
  DES-0001/0008 amendment before the first rule ships.
- `backend-developer`: fix REV-0007 findings 1, 2 and 5 before M1; REV-0006
  R1 (nested lock) with TASK-0020.
- `software-architect`: decide REV-0007 finding 3 (stored module states that
  break hard dependencies after an upgrade).
- `project-manager`: remove "numbering" from TASK-0016's title and TASK-0021;
  place REV-0005/0006 follow-ups; place the M2 numbering admin page.
- `database-engineer`: confirm the `tax_rate_key` columns before plan row 70.
- `software-architect`: confirm that sync recreating a deleted non-system
  role template (for example `field_technician`) is intended (TASK-0017).
- `software-architect` with `security-analyst`: widen the audit secret-name
  list in DES-0003 (REV-0004 finding 3) before the first integration.
- `project-manager`: place REV-0004 follow-ups 7-12 (raw-write hardening and
  an architecture test, trusted proxies, per-entry user lookup in jobs,
  Fortify login/logout/2FA audit listeners, test gaps, global test classes).
- Turn on the global morph map (`Relation::enforceMorphMap()`) with a `User`
  alias before or with TASK-0017/TASK-0020; audited models need aliases
  (DES-0003 A9). Fortify login/logout auditing is still to be assigned.
- Release condition: run the Platform migrations on MySQL 8 (TASK-0014
  criterion 1) and verify the queue setup on a server, both in TASK-0040.
- `project-manager`: turn REV-0002/0003 follow-ups into tasks: an automated
  `down()` check, owners for DES-0009's `number_sequences` and `public_links`
  tables, a `FailedJobAlert` mail test, the in-app Owner/Admin failed-job
  alert (TASK-0033 or a new task), and moving global test helpers (with
  REV-0001 finding 6).
- `security-analyst` (TASK-0044): confirm the failed-job alert email content.
- `software-architect`: consider a second S1 worker for `imports,reports` so long jobs don't delay
  alerts; align `utf8mb4_bin` on `invitations.token_hash` with DES-0009.
- TASK-0020: replace the starter kit's self-service account deletion, which
  restrict foreign keys to `users` will block.
- `project-manager`: turn REV-0001 findings into tasks: behavioural test for
  listener discovery (4), a route test with the first Platform route (5),
  move global test helpers into `ModuleBoundaries` (6).
- Architect to decide, from TASK-0013: whether `App\Console` and
  `App\Listeners` join the shared-kernel list for rule 4; how the root
  `DatabaseSeeder` may call module seeders (internal under rule 1); and when
  the boundary rules cover client extensions (ADR-0006).
- Optional later minor release: country presets for `crm:install`.
- Client signs off C1-C6.
- Confirm the web-push package (`minishlink/web-push` assumed) before TASK-0036.
