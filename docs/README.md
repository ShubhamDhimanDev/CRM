# CRM Project Documentation

Single source of truth for what we are building, how, why, and where it
stands. **Read [RULES.md](RULES.md) before creating or editing anything in
`docs/`.**

## Current status

_Last updated: 2026-12-22_

- **Phase:** M0 (foundations) build. The Platform module skeleton and the
  module architecture tests are done; no CRM features have been built yet.
- **Branches:** all work goes on `dev`; the user merges `dev` into `main` on
  GitHub and deploys ([ADR-0002](decisions/ADR-0002-dev-main-branching-workflow.md)).
- **First client:** Scope of Work received (mobile service business, dated
  2026-11-14; 12 modules, 70 features, 3 phases). The CRM is to stay
  product-agnostic, and client specifics are handled as configuration or packs.
- **Product model:** universal CRM, one install per brand/client, not SaaS
  ([ADR-0004](decisions/ADR-0004-single-brand-install-deployment.md)).
- **Architecture:** modular monolith
  ([ADR-0003](decisions/ADR-0003-application-architecture-style.md)) in
  `app/Modules/{Name}` ([ADR-0005](decisions/ADR-0005-module-structure-app-modules.md));
  MySQL 8 in production on any VPS, manual deploys, SQLite locally
  ([ADR-0007](decisions/ADR-0007-mysql-production-vps-hosting.md)).
- **Extensibility:** universal core + industry packs + per-client extensions
  (drop-in folder or private Composer package, own dependencies allowed);
  modules switched on/off install-wide in the admin panel
  ([ADR-0006](decisions/ADR-0006-customisation-and-extensibility.md)).
- **Releases:** major versions; current + 2 previous majors supported
  ([ADR-0008](decisions/ADR-0008-release-versioning-support-policy.md)).
- **Access control:** `spatie/laravel-permission` roles and permissions with
  own/team/all visibility over teams/branches
  ([ADR-0009](decisions/ADR-0009-authorization-roles-permissions-visibility.md)).
- **Deferred to Phase 2:** MySQL CI job, daily backups (#68) and backup tool
  choice.
- **Requirements:**
  [REQ-0001](requirements/REQ-0001-universal-crm-baseline.md) universal CRM
  baseline (70 capabilities), approved 2026-12-10.
- **Client sign-off needed:** SOW deviations C1-C6 in REQ-0001 (backups to
  Phase 2, email instead of SMS for now, Shoulds may slip to 1.x, Google
  Workspace only in Phase 1, client-owned Meta/Google apps).
- **Environments:** one vendor staging server; every feature is verified on
  staging before release to client installs.
- **Active plan:** [PLAN-0001](plans/PLAN-0001-phase-1-delivery.md) Phase 1
  (41 SOW features + A1-A4 + foundations, M0-M4, release 1.0.0), approved
  2026-12-10. Milestone **M0 (foundations)** in progress: TASK-0001 to
  TASK-0045 on the [task board](tasks/README.md).
- **Approved designs (2026-12-10/11):**
  [DES-0001](designs/DES-0001-module-map-phase-1.md) module map,
  [DES-0002](designs/DES-0002-platform-settings-admin-registries.md)
  settings/branding/admin panel,
  [DES-0003](designs/DES-0003-authorization-visibility-audit.md)
  authorization/teams/visibility/invitations/audit,
  [DES-0004](designs/DES-0004-integration-adapters-webhooks.md)
  integrations/webhooks,
  [DES-0005](designs/DES-0005-custom-fields-tags-saved-views.md) custom
  fields/tags/saved views/list registry (empty values sort last),
  [DES-0006](designs/DES-0006-install-upgrade-pack-format.md) `crm:install`,
  `crm:upgrade`, version store and pack format,
  [DES-0007](designs/DES-0007-crm-core-domain-schema.md) CRM core domain and
  schema (a lead is a deal),
  [DES-0008](designs/DES-0008-automation-notifications-templates-timed-jobs.md)
  automation, notifications, templates and timed jobs,
  [DES-0009](designs/DES-0009-money-tax-catalogue-quotes-numbering.md) money
  rule, tax, catalogue, quotes, numbering,
  [DES-0010](designs/DES-0010-scheduling-bookings.md) scheduling and bookings,
  [DES-0011](designs/DES-0011-invoices-payments-gateways.md) invoices,
  payments, receipts and gateway contract. DES-0001, 0002, 0006, 0007 and
  0008 carry amendment notes from DES-0009 to DES-0011.
- **M0 design gates complete (2026-12-11):** TASK-0001 to TASK-0011 and
  TASK-0012 (package approvals) are `done`; every design schema was reviewed
  by `database-engineer`.
- **Done (2026-12-11):** TASK-0013 (Platform module scaffold, listener
  discovery in modules, architecture tests for DES-0001 rules 1-6), QA
  [REV-0001](reviews/REV-0001-task-0013-platform-module-scaffold.md) GO WITH
  FOLLOW-UPS.
- **Done (2026-12-11):** TASK-0014 (12 Platform foundation migrations,
  [REV-0002](reviews/REV-0002-task-0014-platform-foundation-migrations.md))
  and TASK-0039 (named queues and scheduler in `composer run dev`, failed-job
  log and email alert, server guide,
  [REV-0003](reviews/REV-0003-task-0039-queues-scheduler-operations.md)),
  both GO WITH FOLLOW-UPS.
- **Release condition:** the Platform migrations must pass `migrate:fresh`,
  rollback and re-migrate on MySQL 8 before the first staging or production
  deploy (TASK-0040); the queue setup is verified on a server there too.
- **Done (2026-12-11):** TASK-0015 (append-only audit log writer: `RecordAudit`
  action, `RecordsAudit` trait, `AuditLogQuery`, request metadata via
  Context). QA [REV-0004](reviews/REV-0004-task-0015-audit-log-writer.md):
  NO-GO, two blockers fixed, then GO WITH FOLLOW-UPS.
- **Done (2026-12-14):** TASK-0016 (settings service: brand, business,
  regional, email, tax and payment terms; cached reads with a version token;
  audited `UpdateSettings`; money locks; Owners' bank-details email;
  [REV-0005](reviews/REV-0005-task-0016-settings-service.md)) and TASK-0017
  (`spatie/laravel-permission` 8.6, permission registry and sync, audited role
  Actions, Owner via `Gate::before`, six role templates, enforced morph map,
  workers reload changed permissions;
  [REV-0006](reviews/REV-0006-task-0017-permissions-registry.md)). Both GO
  WITH FOLLOW-UPS. DES-0002 amended: Platform owns tax and payment terms
  (user decision 2026-12-14); numbering stays in M2.
- **Done (2026-12-14):** TASK-0018 (module registry, audited module
  switching with core and hard-dependency rules, `module:<key>` 404
  middleware, disabled-module gate step, server-built navigation and
  permission names shared with Inertia;
  [REV-0007](reviews/REV-0007-task-0018-module-registry-navigation.md), GO
  WITH FOLLOW-UPS). REV-0006 finding 1 closed: DES-0003 "Delegation limits"
  approved by the user and built (only the Owner manages Admins and
  access-management permissions; others grant only what they hold; no
  self-changes; fixed role keys; one lock with fresh reads). Invitation
  checks (D6) land with TASK-0020.
- **Done (2026-12-17):** TASK-0019 (teams tree, own/team/all record visibility,
  `visibleTo` scope; [REV-0008](reviews/REV-0008-task-0019-teams-record-visibility.md)),
  TASK-0021 (admin panel shell, six settings sections, module switches;
  [REV-0012](reviews/REV-0012-task-0021-admin-panel-settings-ui.md)),
  TASK-0022 (brand name, logo, colours and icons on every page; uploads;
  [REV-0013](reviews/REV-0013-task-0022-brand-delivery-frontend.md)),
  TASK-0028 (custom field definitions and typed values;
  [REV-0009](reviews/REV-0009-task-0028-custom-field-definitions.md)),
  TASK-0033 (Notifications module: types, preferences, endpoints, branded
  mail; [REV-0010](reviews/REV-0010-task-0033-notifications-backend.md)) and
  TASK-0037 (Automation module: registries, rules, idempotent runs, run log;
  [REV-0011](reviews/REV-0011-task-0037-automation-rule-registry.md)). All GO
  WITH FOLLOW-UPS; every major finding fixed. Designs amended 2026-12-17
  (DES-0001/0003/0005/0008); the user decided that `platform.user.update`
  governs a user's teams.
- **Done (2026-12-21):** TASK-0020 (invitation-only users, deactivation; no
  public sign-up; [REV-0014](reviews/REV-0014-task-0020-invitation-only-users.md)),
  TASK-0027 (`crm:install`, `crm:upgrade`, pack loader, three packs;
  [REV-0015](reviews/REV-0015-task-0027-install-upgrade-packs.md)), TASK-0029
  (custom field filters and sorting, document fields, tags;
  [REV-0016](reviews/REV-0016-task-0029-custom-field-filters-tags.md)),
  TASK-0031 (Integrations module, encrypted credentials, connections page;
  [REV-0017](reviews/REV-0017-task-0031-integration-connections.md)) and
  TASK-0038 (timed automation, `Clock`, recurring triggers, rule-failed alert;
  [REV-0018](reviews/REV-0018-task-0038-automation-timed-actions.md)). All GO
  WITH FOLLOW-UPS; every major finding fixed.
- **First user:** created with `php artisan crm:install`, also on a developer
  machine.
- **Done (2026-12-21, later):** TASK-0025 (invitation acceptance page;
  [REV-0019](reviews/REV-0019-task-0025-invitation-acceptance-page.md), GO
  WITH FOLLOW-UPS).
- **Done (2026-12-21, later):** TASK-0024 (users and teams admin pages;
  [REV-0020](reviews/REV-0020-task-0024-users-teams-admin-ui.md), GO WITH
  FOLLOW-UPS, all eight minor findings fixed). Every invitation now needs a
  role, and a non-Owner invites people into, adds people to and moves only
  their own teams and sub-teams (user decisions 2026-12-21, DES-0003 D9).
- **Built, not tested (`in-review`, 2026-12-21):** TASK-0023 (roles and
  permission matrix), TASK-0026 (audit log viewer), TASK-0030 (custom fields
  page, field and tag inputs), TASK-0032 (webhooks and calls to outside services), TASK-0034 (notification centre and
  preferences), TASK-0035 (installable app), TASK-0036 (push notifications) and TASK-0042 (shared list components: table, filters,
  saved-view picker). The field, tag and list components get their first
  pages in M1. The user chose to go on building and do tests, browser checks
  and QA later: TASK-0043 and TASK-0045.
- **Before M1:** the four code fixes are done (2026-12-22: REV-0007 findings 1, 2
  and 5, REV-0009 finding 7).
- **M1 planned (2026-12-22):** 39 task files, TASK-0046 to TASK-0084, from the
  31 plan rows (big rows split in two).
- **Built, not tested (`in-review`, 2026-12-22):** TASK-0046 (Contacts and
  Pipelines modules, their tables, models and the money type), TASK-0047
  (Leads and Activities modules and the import and export tables),
  TASK-0048 (list framework and saved views), TASK-0049 (contacts
  backend), TASK-0050 (pipelines and stages) and TASK-0051 (deals backend).
- **Ready to start (`todo`):** TASK-0040, TASK-0052 (timeline backend),
  TASK-0053 (tasks backend), TASK-0057 (quick search), TASK-0066 (CSV
  export), TASK-0068 (contacts pages) and TASK-0069 (pipelines admin pages).
- **User decisions pending:** overdue automation steps all or latest only.
- **Open blockers:** none
- **Client decisions pending:** invoice trigger and auto mode (defaulted in
  settings: deal won, draft), PayPal needed, 2FA per role, SOW changes C1-C6.
- **Server extensions:** `composer.json` requires `ext-bcmath` and `ext-intl`
  (approved 2026-12-11); every install server needs both.
- **Next step:** the other `todo` tasks; widen the audit secret-name list (REV-0004 finding 3) before the
  first integration; `project-manager` turns the review follow-ups into
  tasks; `software-architect` updates the designs (see the
  [2026-12-22 log](progress/2026-12-22-fixes-before-m1.md)).

## Sections

| Section      | What it holds                                | Index                                   |
| ------------ | -------------------------------------------- | --------------------------------------- |
| Requirements | What the business/user wants (`REQ`)         | [requirements/](requirements/README.md) |
| Plans        | How requirements are delivered (`PLAN`)      | [plans/](plans/README.md)               |
| Tasks        | Units of work with owner and status (`TASK`) | [tasks/](tasks/README.md) (task board)  |
| Decisions    | Architecture decision records (`ADR`)        | [decisions/](decisions/README.md)       |
| Designs      | Technical designs (`DES`)                    | [designs/](designs/README.md)           |
| Reviews      | QA and security reports (`REV`)              | [reviews/](reviews/README.md)           |
| Progress     | Dated session logs (`LOG`)                   | [progress/](progress/README.md)         |
| Guides       | Developer how-tos (`GUIDE`)                  | [guides/](guides/README.md)             |
| Templates    | Starting point for every document type       | [templates/](templates/)                |

## Tech stack (summary)

Laravel 13 · PHP 8.4 · Fortify auth (2FA, passkeys) · Inertia v3 · React 19 ·
TypeScript · Tailwind CSS v4 · shadcn/ui · Wayfinder · Pest 5 · Larastan
level 7 · Pint · vite-plus. Binding coding rules live in `AGENTS.md` (and
`.ai/rules/` once it exists).

## Agent team

Defined in `.claude/agents/`: `project-manager`, `software-architect`,
`database-engineer`, `backend-developer`, `frontend-developer`, `tester`,
`qa-lead`, `security-analyst`, `devops-engineer`. Who writes which
document is listed in [RULES.md §6](RULES.md#6-who-writes-what).
