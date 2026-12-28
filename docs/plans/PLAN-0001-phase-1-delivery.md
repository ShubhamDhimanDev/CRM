---
id: PLAN-0001
title: Phase 1 delivery - platform foundations and lead-to-cash core (release 1.0.0)
type: plan
status: approved
owner: project-manager
created: 2026-12-10
updated: 2026-12-26
related:
    [
        REQ-0001,
        ADR-0003,
        ADR-0004,
        ADR-0005,
        ADR-0006,
        ADR-0007,
        ADR-0008,
        ADR-0009,
    ]
tags:
    [
        phase-1,
        foundations,
        leads,
        pipeline,
        quotes,
        invoicing,
        scheduling,
        release,
    ]
---

# PLAN-0001: Phase 1 delivery - platform foundations and lead-to-cash core (release 1.0.0)

## Goal

Ship release **1.0.0** of the universal CRM: the platform foundations the
ADRs require, plus every SOW feature marked Phase 1 in
[REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md) (41 SOW
features: 36 Must and 5 Should) and the additions A1-A4. Every feature is
verified on the shared staging environment with the first client's industry
pack; release 1.0.0 then goes to the first client's production install.
Deviations from the SOW that need the client's sign-off are listed once, in
[REQ-0001 "Changes from the SOW requiring client sign-off"](../requirements/REQ-0001-universal-crm-baseline.md#changes-from-the-sow-requiring-client-sign-off)
(C1-C6).

## Assumptions

- REQ-0001 and this plan were approved by the user on 2026-12-10. Later
  changes are handled as a re-plan (dated progress note).
- **TASK files are created per milestone.** The `#` column is the plan row
  number. M0 and M1 rows link to their TASK files (TASK-0001 to TASK-0084); rows in
  M2-M4 get TASK files from `project-manager` when each milestone starts,
  with acceptance criteria taken from REQ-0001 and the relevant DES. Each
  TASK records its plan row(s) in the `plan_rows` front matter field.
- Sizes: **S** = part of a session, **M** = one working session, **L** = more
  than one session. Per [RULES.md](../RULES.md) tasks must fit one session,
  so every **L** row is split into several TASK files when they are created.
- No calendar dates yet; ordering and dependencies only.
- SOW acceptance: a phase is accepted when every **Must** feature works. The
  five Phase 1 **Should** features (#6, #26, #30, #42, #49) are planned, and
  **may move to a 1.x minor release if Phase 1 runs long** (user decision
  2026-12-10; client sign-off C3).
- Already in the starter kit and reused, not rebuilt: login, email
  verification, password reset, TOTP 2FA with recovery codes and passkeys
  (#66), profile/security/appearance settings, the sidebar layout.
- **Invitation only** (user decision 2026-12-10, REQ-0001 A3): public
  self-registration (currently enabled in `config/fortify.php`) is switched
  off; the first Owner comes from `crm:install`, everyone else joins by
  invitation (#18, #119).
- CSV **export** of visible leads/contacts (A1) and a simple **receipt
  email** (A2) are in Phase 1 (user decision 2026-12-10).
- **Backups (#68) move to Phase 2** (user decision 2026-12-10; client
  sign-off C1). This plan has no backup tasks; the interim measure is agreed
  with the client. Per the
  [ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md) note the
  MySQL CI job also stays in Phase 2; Phase 1 uses manual MySQL test runs
  (Laravel Sail, already installed) as milestone gates.
- **Environments and release flow** (user decision 2026-12-10): exactly one
  staging environment, on the vendor's own server, with test data only.
  Every feature is verified there first. Flow: `dev` -> staging
  verification -> the user merges to `main` and tags the release
  ([ADR-0002](../decisions/ADR-0002-dev-main-branching-workflow.md),
  [ADR-0008](../decisions/ADR-0008-release-versioning-support-policy.md)) ->
  client production installs (#34, #120, #111).
- **SMS** (user decision 2026-12-10; C2): Phase 1 is email-only for customer
  messages. The SMS `MessageChannel` contract ships (#91) so an SMS adapter
  can be added without changing callers; a provider adapter is an optional
  row (#118), otherwise Phase 2.
- **Mailbox** (user decision 2026-12-10): Google Workspace (Gmail) adapter in
  Phase 1; the contract stays open for Microsoft 365, whose adapter (#93)
  moves out of Phase 1. Assumption: the Google OAuth app is **client-owned
  per install**, like the Meta app, created as an internal app in the
  client's Workspace (avoids Google's restricted-scope verification).
- **Meta** (user decision 2026-12-10): one Meta app per client, owned by the
  client, with its own App Review and business verification.
- **Payments** (user decision 2026-12-10): the `PaymentGateway` contract is
  open for Stripe and PayPal. Stripe adapter in Phase 1 (#83); PayPal
  adapter (#116) only if the client needs it, otherwise 1.x.
- The extension composition tooling (ADR-0006 `crm:extensions:compose`) is
  not built in Phase 1 unless the first client needs an extension. The core
  registries Phase 1 needs (modules, permissions, navigation, settings
  sections, custom field types, automation triggers/actions, PDF/email
  templates) are built as part of the foundations.
- Scale level S1 ([ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md)):
  database queue and cache, one VPS, named queues from day one. No Redis,
  Horizon, Reverb or Scout.

## Scope

**In (41 SOW features + additions):**

| Area                     | SOW features                                                                 |
| ------------------------ | ---------------------------------------------------------------------------- |
| Lead capture             | #1, #2, #5, #6, #7, #8, #9, #14                                              |
| Lead management          | #16, #17, #19, #20                                                           |
| Pipeline and won/lost    | #21, #22, #34, #35, #37                                                      |
| Notifications            | #24, #26, #27                                                                |
| Tasks and reminders      | #28, #29, #30, #31                                                           |
| Catalogue and quotes     | #38, #41, #42                                                                |
| Invoicing and payments   | #43, #44, #45, #46, #48, #49                                                 |
| Email                    | #52, #53                                                                     |
| Scheduling and reporting | #58, #61                                                                     |
| Platform                 | #64, #65, #66 (verify), #67                                                  |
| Additions (REQ-0001)     | A1 export, A2 receipt email, A3 invitation-only users, A4 PayPal (if needed) |

**In (foundations the ADRs require, not listed in the SOW):** module
scaffolding and boundary architecture tests (ADR-0005); install-wide
settings, branding, admin panel and module on/off (ADR-0004, ADR-0006);
`spatie/laravel-permission`, permission registry, teams/branches tree and
`visibleTo` (ADR-0009); audit log; `crm:install` / `crm:upgrade` skeleton,
version store and the first industry pack (ADR-0004, ADR-0006, ADR-0008);
integration adapter and webhook ingestion foundation; notification channels
(in-app, mail, web push; SMS contract only); automation engine with scheduler
and named queues; custom fields and tags; template library; PDF rendering;
the shared staging environment, release-flow guide and the first production
install.

**Out - Phase 2 (22 features):** #68 daily backups (Must, moved from
Phase 1 by the user on 2026-12-10; client sign-off C1), #3 product-finder capture, #4 abandoned
form capture, #10 ad-conversion events, #11 messaging inbox (WhatsApp),
#12 click-to-call and call logging, #18 lead scoring, #23 company accounts
with assets and credit terms, #25 SMS/email alert for hot leads, #32
"technician on the way" SMS, #39 stock levels, #40 promotions engine, #47
card-reader payments, #50 receipts, credit notes and refunds, #51 accounting
sync, #54 email sequences, #55 open tracking and unsubscribe, #57 review
request, #59 dispatch and route map, #60 field technician mobile view, #62
source and ROI reports, #63 report export and scheduled reports.

**Out - Phase 3 (7 features):** #13 missed-call leads, #15 further
lead-source adapters, #33 lifecycle reminders, #36 win-back sequence, #56
bulk campaigns, #69 customer portal, #70 AI assistant.

**Out - adapters later:** SMS provider adapter (Phase 2 unless optional row
#118 is triggered), Microsoft 365 mailbox adapter (#93, 1.x or Phase 2),
PayPal adapter if the client does not need it (#116, 1.x).

**Out - infrastructure deferred:** MySQL CI job, backups and backup tool
(Phase 2),
extension composition tooling (when first needed), Redis/Horizon/Scout (S2+),
transactional outbox (when events leave the process).

## Design gates (architect and database-engineer first)

No build task starts before the design that gates it is `approved` by the
user. `software-architect` owns each DES; `database-engineer` writes the
schema section of the DES marked "+ DB" and owns the migration tasks.

| DES task | Design                                                                                                                                           | + DB | Gates tasks                            |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ---- | -------------------------------------- |
| #1       | Module map and Phase 1 module contents (refines ADR-0005 map)                                                                                    |      | #11 and every module task              |
| #2       | Platform settings, branding delivery, admin panel, module/navigation registries                                                                  |      | #12, #13, #15, #19, #20, #30           |
| #3       | Authorization and audit (permission registry, matrix, teams, visibility, audit log)                                                              | yes  | #12, #14, #16, #17, #18                |
| #4       | Install/upgrade commands, version store, pack format, first pack contents                                                                        |      | #24                                    |
| #5       | Integration adapters, encrypted connections, webhook pipeline, OAuth flow                                                                        |      | #27, #62, #83, #91, #92, #116, #118    |
| #6       | CRM core domain and schema (contacts, lead vs deal, pipelines, sources, assignment, activities, tasks, custom fields, tags, saved views, search) | yes  | #12 (custom fields), #39 and all of M1 |
| #7       | Commerce domain and schema (catalogue, quotes, invoices, payments, money, tax, numbering, PDFs, signed links)                                    | yes  | #70 and all of M2                      |
| #8       | Automation, notifications and timed jobs (rule registry, scheduler, queues, timezone/DST, idempotency, channels)                                 |      | #28, #32, #33, #70 (templates)         |
| #9       | Scheduling (technician resources, booking windows, bookings, calendar)                                                                           | yes  | #90, #99                               |

Designs #1-#5 gate M0 and are written first. #6-#9 are written in parallel
with M0 build work and gate their milestones.

## Milestones

Each milestone is a thin vertical slice that works end to end and ends with a
security review and a QA review.

- [ ] **M0 - Foundations (40 rows).** Designs, Platform module, settings and
      branding, admin panel, roles/permissions/teams/visibility, audit log,
      invitation-only users, `crm:install` with the first pack, custom
      fields and tags, integration and webhook foundation, notifications
      (in-app, mail, push), PWA, automation engine, queues/scheduler, the
      shared staging environment and release flow, shared UI kit. Done when
      an Owner can install the CRM with a pack on staging, brand it, invite
      users, edit roles and teams, switch modules, and see the audit log.
- [ ] **M1 - Lead capture -> lead management -> pipeline (31 rows).**
      Contacts, leads/deals, pipelines and Kanban, won/lost/reopen,
      timeline, tasks, search and saved views, attribution, web forms with
      spam protection, service areas, dedupe and merge, auto-assignment,
      Meta lead ads (client's own app), CSV import/export, staff new-lead
      alerts. Done when a website or Meta lead arrives on staging, is
      deduplicated, assigned and alerted, and is worked through the board
      to won or lost.
- [ ] **M2 - Quote -> won -> invoice -> payment (24 rows + 1 conditional).**
      Template library, catalogue, tax and numbering, PDFs, quote builder,
      online acceptance, invoice generation, sending, status tracking,
      Stripe payments, receipt email, overdue reminders; PayPal only if
      needed. Done when, on staging, a quote is accepted online, the deal is
      won, the invoice is emailed and paid by card, the status updates and
      the receipt is sent.
- [ ] **M3 - Scheduling, communications, notifications and reminders (14
      rows + 1 optional; 1 moved out).** SMS channel contract (email
      fallback), Google Workspace mailbox, customer acknowledgement,
      escalation, quote follow-ups, daily agenda, bookings and calendar,
      booking confirmations and reminders by email. Done when a booked job
      triggers email confirmations and reminders on time and Gmail
      conversations appear on the record.
- [ ] **M4 - Dashboard, hardening and release 1.0.0 (10 rows; 1 moved
      out).** Sales dashboard, 2FA check, performance pass, MySQL run,
      release notes, privacy checklist, final security review, acceptance on
      staging, then production install. Done when QA gives GO on staging,
      the user tags `v1.0.0` and the first client's install runs it.

**Phase 1 Should features may slip to 1.x** (user decision 2026-12-10): if
Phase 1 runs long, the rows that deliver #6 (part of #55, #57), #26 (#96),
#30 (#98), #42 (#79, #80) and #49 (#86) move to a 1.x minor release with a
dated progress note; Must rows are never deferred this way.

**Critical path:** #1 -> #3 -> #6 -> #12 -> #13/#14 -> #16 -> #39 -> #40 ->
#42 -> #46 -> #48 -> #81 -> #82 -> #83 -> M2 reviews -> M4 -> #115 -> #111, with a
second branch #7 -> #70 -> #73/#75 -> #77 -> #81. DES #6 should deliver its
custom-fields section first, because #12 needs it. Tasks #28-#32 can run in
parallel with early M1 work; M3 scheduling (#90, #99-#101) can start once
#46 and #81 exist.

## Task breakdown

Plan row numbers; M0 rows link to TASK files, later milestones get TASK files when they start. Owner is the
single accountable agent; "+ DB" in a design row means `database-engineer`
writes the schema section. Rows #116-#120 were added on 2026-12-10 and keep
new numbers so existing references stay valid. Rows marked **Moved out** stay
in the table for history but are not Phase 1 work; rows marked
**Conditional** or **Optional** are built only when their condition is met.

### M0 - Foundations

TASK files for M0 were created 2026-12-10 and for M1 on 2026-12-22. Rows in M2-M4 get TASK files when each milestone starts.

| #   | Task                                                                                                                                                                                                                                                             | Owner              | Depends on (plan rows) | Size             | SOW refs                                           | Status    |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------ | ---------------------- | ---------------- | -------------------------------------------------- | --------- |
| 1   | [TASK-0001](../tasks/TASK-0001-design-module-map-phase-1.md) Design the module map and Phase 1 module contents                                                                                                                                                   | software-architect | -                      | S                | all                                                | done      |
| 2   | [TASK-0002](../tasks/TASK-0002-design-platform-settings-admin-panel.md) Design platform settings, branding delivery, admin panel and registries                                                                                                                  | software-architect | 1                      | M                | #64, #67                                           | done      |
| 3   | [TASK-0003](../tasks/TASK-0003-design-authorization-visibility-audit.md) Design authorization, teams, record visibility, invitations and the audit log                                                                                                           | software-architect | 1                      | M                | #64, #65                                           | done      |
| 4   | [TASK-0005](../tasks/TASK-0005-design-install-upgrade-pack-format.md) Design crm:install, crm:upgrade and the industry pack format                                                                                                                               | software-architect | 2, 3                   | M                | #21, #22, #35, #53                                 | done      |
| 5   | [TASK-0004](../tasks/TASK-0004-design-integration-adapters-webhooks.md) Design integration adapters, connections and webhook ingestion                                                                                                                           | software-architect | 1                      | M                | #1, #2, #8, #46, #52                               | done      |
| 6   | [TASK-0006](../tasks/TASK-0006-design-custom-fields-tags-views.md) Design custom fields, tags and saved views; [TASK-0007](../tasks/TASK-0007-design-crm-core-domain-schema.md) Design the CRM core domain and schema                                            | software-architect | 1, 3                   | L (split into 2) | #5, #9, #14, #16, #17, #19-#22, #28, #34, #35, #37 | done      |
| 7   | [TASK-0008](../tasks/TASK-0008-design-catalogue-quotes-tax-numbering.md) Design the catalogue, quotes, money, tax and numbering; [TASK-0009](../tasks/TASK-0009-design-invoices-payments-gateways.md) Design invoices, payments and the multi-gateway contract   | software-architect | 6                      | L (split into 2) | #38, #41-#46, #48, #49                             | done      |
| 8   | [TASK-0010](../tasks/TASK-0010-design-automation-notifications-timed-jobs.md) Design automation, notifications, templates and timed jobs                                                                                                                         | software-architect | 2, 5                   | M                | #24, #26, #27, #29-#31, #49                        | done      |
| 9   | [TASK-0011](../tasks/TASK-0011-design-scheduling-bookings.md) Design scheduling: technicians, booking windows and bookings                                                                                                                                       | software-architect | 6                      | M                | #31, #58                                           | done      |
| 10  | [TASK-0012](../tasks/TASK-0012-record-phase-1-package-approvals.md) Record the Phase 1 package approvals                                                                                                                                                         | user               | -                      | S                | -                                                  | done      |
| 11  | [TASK-0013](../tasks/TASK-0013-scaffold-platform-module-arch-tests.md) Scaffold the Platform module and the first architecture tests                                                                                                                             | backend-developer  | 1                      | M                | -                                                  | done      |
| 12  | [TASK-0014](../tasks/TASK-0014-platform-foundation-migrations.md) Create the Platform foundation migrations                                                                                                                                                      | database-engineer  | 2, 3, 6, 11            | M                | #20, #64, #65                                      | done      |
| 13  | [TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md) Build the settings service with brand, locale, tax and numbering settings                                                                                                                     | backend-developer  | 11, 12, 17             | M                | #44, #64                                           | done      |
| 14  | [TASK-0017](../tasks/TASK-0017-install-permissions-registry.md) Install spatie/laravel-permission and build the permission registry                                                                                                                              | backend-developer  | 11, 17                 | M                | #64                                                | done      |
| 15  | [TASK-0018](../tasks/TASK-0018-module-registry-navigation.md) Add the module registry, module enablement and server-built navigation                                                                                                                             | backend-developer  | 13, 14                 | M                | #64                                                | done      |
| 16  | [TASK-0019](../tasks/TASK-0019-teams-record-visibility.md) Implement the teams tree and own/team/all record visibility                                                                                                                                           | backend-developer  | 12, 14, 17             | M                | #64                                                | done      |
| 17  | [TASK-0015](../tasks/TASK-0015-audit-log-writer.md) Build the append-only audit log writer                                                                                                                                                                       | backend-developer  | 12                     | M                | #65                                                | done      |
| 18  | [TASK-0020](../tasks/TASK-0020-invitation-only-user-admin.md) Build invitation-only user administration                                                                                                                                                          | backend-developer  | 14, 16, 17             | M                | #64, A3                                            | done      |
| 19  | [TASK-0021](../tasks/TASK-0021-admin-panel-shell-settings-ui.md) Build the admin panel shell and settings sections UI                                                                                                                                            | frontend-developer | 13, 15                 | M                | #64                                                | done      |
| 20  | [TASK-0022](../tasks/TASK-0022-branding-delivery-frontend.md) Deliver brand settings to the frontend                                                                                                                                                             | frontend-developer | 13                     | S                | #67                                                | done      |
| 21  | [TASK-0023](../tasks/TASK-0023-roles-permission-matrix-ui.md) Build the roles list and permission matrix UI                                                                                                                                                      | frontend-developer | 14, 19                 | M                | #64                                                | in-review |
| 22  | [TASK-0024](../tasks/TASK-0024-users-teams-admin-ui.md) Build the users and teams admin UI                                                                                                                                                                       | frontend-developer | 16, 18, 19             | M                | #64, A3                                            | done      |
| 119 | [TASK-0025](../tasks/TASK-0025-invitation-acceptance-page.md) Build the invitation acceptance page and remove registration UI                                                                                                                                    | frontend-developer | 18                     | S                | A3                                                 | done      |
| 23  | [TASK-0026](../tasks/TASK-0026-audit-log-viewer-ui.md) Build the audit log viewer                                                                                                                                                                                | frontend-developer | 17, 19                 | S                | #65                                                | in-review |
| 24  | [TASK-0027](../tasks/TASK-0027-crm-install-upgrade-pack-loader.md) Build crm:install, the crm:upgrade skeleton and the pack loader                                                                                                                               | backend-developer  | 4, 13, 14              | M                | #21, #22, #35, #53                                 | done      |
| 25  | [TASK-0028](../tasks/TASK-0028-custom-field-definitions-values.md) Build custom field definitions and typed value storage; [TASK-0029](../tasks/TASK-0029-custom-field-filters-tags.md) Add custom field filtering, document fields and tags                     | backend-developer  | 12, 13                 | L (split into 2) | #20                                                | done      |
| 26  | [TASK-0030](../tasks/TASK-0030-custom-fields-tags-ui.md) Build the custom field admin, field components and tag input                                                                                                                                            | frontend-developer | 19, 25                 | M                | #20                                                | in-review |
| 27  | [TASK-0031](../tasks/TASK-0031-integration-connections-credentials.md) Build integration connections with encrypted credentials; [TASK-0032](../tasks/TASK-0032-webhook-pipeline-outbound-http.md) Build the inbound webhook pipeline and outbound HTTP handling | backend-developer  | 5, 15                  | L (split into 2) | #1, #2, #8, #46, #52                               | in-review |
| 28  | [TASK-0033](../tasks/TASK-0033-notifications-backend-preferences.md) Build the notifications backend and per-user preferences                                                                                                                                    | backend-developer  | 8, 13                  | M                | #24, #27                                           | done      |
| 29  | [TASK-0034](../tasks/TASK-0034-notification-centre-ui.md) Build the notification centre and preferences page                                                                                                                                                     | frontend-developer | 28                     | M                | #27                                                | in-review |
| 30  | [TASK-0035](../tasks/TASK-0035-pwa-manifest-service-worker.md) Make the CRM an installable web app                                                                                                                                                               | frontend-developer | 20                     | M                | #67                                                | in-review |
| 31  | [TASK-0036](../tasks/TASK-0036-web-push-channel.md) Add the web push notification channel                                                                                                                                                                        | backend-developer  | 10, 28, 30             | M                | #24                                                | in-review |
| 32  | [TASK-0037](../tasks/TASK-0037-automation-rule-registry.md) Build the automation rule registry and run log; [TASK-0038](../tasks/TASK-0038-automation-timed-actions-scheduler.md) Add timed automation actions and the scheduler                                 | backend-developer  | 8, 15                  | L (split into 2) | #26, #29-#31, #49                                  | done      |
| 33  | [TASK-0039](../tasks/TASK-0039-queues-scheduler-operations.md) Set up named queues and the scheduler for dev and servers                                                                                                                                         | devops-engineer    | 8                      | S                | -                                                  | done      |
| 34  | [TASK-0040](../tasks/TASK-0040-staging-environment-setup.md) Set up the single shared staging environment                                                                                                                                                        | devops-engineer    | 24, 33                 | M                | -                                                  | todo      |
| 120 | [TASK-0041](../tasks/TASK-0041-release-flow-guide.md) Write the release-flow guide from staging to client installs                                                                                                                                               | devops-engineer    | 34                     | S                | -                                                  | in-review |
| 35  | [TASK-0042](../tasks/TASK-0042-shared-ui-kit-data-table.md) Build the shared UI kit: data table, filters and saved views                                                                                                                                         | frontend-developer | 10, 19                 | M                | #20                                                | in-review |
| 36  | [TASK-0043](../tasks/TASK-0043-foundation-test-audit.md) Audit and complete the M0 foundation tests                                                                                                                                                              | tester             | 14-18, 119             | M                | #64, #65, A3                                       | backlog   |
| 37  | [TASK-0044](../tasks/TASK-0044-security-review-m0.md) Security review of the M0 foundations                                                                                                                                                                      | security-analyst   | 11-36, 119, 120        | M                | #64, #65, A3                                       | in-review |
| 38  | [TASK-0045](../tasks/TASK-0045-qa-review-m0.md) QA review and go/no-go for milestone M0                                                                                                                                                                          | qa-lead            | 37                     | S                | -                                                  | backlog   |

### M1 - Lead capture -> lead management -> pipeline

TASK files created 2026-12-22 (TASK-0046 to TASK-0084). Every **L** row is split in
two, and row 54 too: its list framework (TASK-0048) has no M1 dependency and
every M1 list needs it, so it comes first and contacts (row 40) wait for it;
search (TASK-0057) follows contacts and deals. Other order changes from the
rows below: deals (TASK-0051) also wait for pipelines (row 44); lead capture
(TASK-0054) and the board backend (TASK-0055) wait for the timeline (row 50);
won and lost (TASK-0056) wait for tasks (row 52) to close open tasks; Meta
(row 62) needs staging (row 34) only for its live check (TASK-0064).

| #   | Task                                                                                                                                                                                                                                                                        | Owner              | Depends on (plan rows) | Size | SOW refs              | Status    |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------ | ---------------------- | ---- | --------------------- | --------- |
| 39  | [TASK-0046](../tasks/TASK-0046-contacts-pipelines-modules-schema.md) Create the Contacts and Pipelines modules and their tables; [TASK-0047](../tasks/TASK-0047-leads-activities-import-schema.md) Create the Leads and Activities modules and the import and export tables | database-engineer  | 6, 12                  | L    | #5, #14, #16-#22, #28 | in-review |
| 40  | [TASK-0049](../tasks/TASK-0049-contacts-backend.md) Build the contacts backend                                                                                                                                                                                              | backend-developer  | 16, 25, 39             | M    | #16, #19              | in-review |
| 41  | [TASK-0068](../tasks/TASK-0068-contacts-ui.md) Build the contacts list, contact page and forms                                                                                                                                                                              | frontend-developer | 26, 35, 40             | M    | #16                   | in-review |
| 42  | [TASK-0051](../tasks/TASK-0051-deals-backend.md) Build the deals backend: records, owner and team, custom fields and tags; [TASK-0054](../tasks/TASK-0054-lead-capture-manual-entry.md) Build lead capture: CaptureLead, manual entry and the LeadCaptured event            | backend-developer  | 40                     | L    | #14, #20              | in-review |
| 43  | [TASK-0070](../tasks/TASK-0070-deals-list-ui.md) Build the deals list page and the top-bar search; [TASK-0071](../tasks/TASK-0071-deal-page-forms-ui.md) Build the deal page and the create and edit forms                                                                  | frontend-developer | 35, 42                 | L    | #14, #20              | in-review |
| 44  | [TASK-0050](../tasks/TASK-0050-pipelines-stages-backend.md) Build the pipelines and stages backend                                                                                                                                                                          | backend-developer  | 39                     | M    | #21, #22              | in-review |
| 45  | [TASK-0069](../tasks/TASK-0069-pipelines-admin-ui.md) Build the pipelines and stages admin pages                                                                                                                                                                            | frontend-developer | 19, 44                 | S    | #22                   | in-review |
| 46  | [TASK-0055](../tasks/TASK-0055-board-backend-move-stage.md) Build the board backend and moving deals between stages                                                                                                                                                         | backend-developer  | 42, 44                 | M    | #21                   | in-review |
| 47  | [TASK-0072](../tasks/TASK-0072-board-page-ui.md) Build the board page: columns, cards and pipeline switcher; [TASK-0073](../tasks/TASK-0073-board-drag-drop-ui.md) Add drag and drop to the board                                                                           | frontend-developer | 10, 46                 | L    | #21                   | in-review |
| 48  | [TASK-0056](../tasks/TASK-0056-won-lost-reopen-lost-reasons.md) Build won, lost and reopen, and the lost-reason list                                                                                                                                                        | backend-developer  | 46                     | M    | #34, #35, #37         | in-review |
| 49  | [TASK-0074](../tasks/TASK-0074-won-lost-dialogs-lost-reasons-ui.md) Build the won, lost and reopen dialogs and the lost-reason admin page                                                                                                                                   | frontend-developer | 47, 48                 | S    | #34, #35, #37         | in-review |
| 50  | [TASK-0052](../tasks/TASK-0052-timeline-backend.md) Build the timeline backend: notes, call logs and system entries                                                                                                                                                         | backend-developer  | 42                     | M    | #19, #26, #61         | in-review |
| 51  | [TASK-0075](../tasks/TASK-0075-timeline-ui.md) Build the timeline and the note and call-log forms                                                                                                                                                                           | frontend-developer | 50                     | M    | #19                   | in-review |
| 52  | [TASK-0053](../tasks/TASK-0053-tasks-backend.md) Build the tasks backend                                                                                                                                                                                                    | backend-developer  | 42                     | M    | #28                   | in-review |
| 53  | [TASK-0076](../tasks/TASK-0076-tasks-ui.md) Build the tasks pages and the task panel                                                                                                                                                                                        | frontend-developer | 52                     | M    | #28                   | in-review |
| 54  | [TASK-0048](../tasks/TASK-0048-list-framework-saved-views.md) Build the list framework: list registry, list query and saved views; [TASK-0057](../tasks/TASK-0057-search-providers-quick-search.md) Build quick search and the contact and deal search providers            | backend-developer  | 42                     | M    | #20                   | in-review |
| 55  | [TASK-0058](../tasks/TASK-0058-attribution-channels-service-areas.md) Build attribution, channel rules and service areas                                                                                                                                                    | backend-developer  | 42                     | M    | #5, #6, #9            | in-review |
| 56  | [TASK-0059](../tasks/TASK-0059-form-capture-endpoint-spam.md) Build the public form capture endpoint with spam protection; [TASK-0060](../tasks/TASK-0060-embed-script-form-sources.md) Build the embed script and form source management                                   | backend-developer  | 27, 55                 | L    | #1, #2, #5, #7        | in-review |
| 57  | [TASK-0077](../tasks/TASK-0077-lead-sources-admin-ui.md) Build the form sources, channel rules and service areas admin pages                                                                                                                                                | frontend-developer | 55, 56                 | M    | #1, #2, #5, #6        | in-review |
| 58  | [TASK-0061](../tasks/TASK-0061-duplicates-merge.md) Build duplicate detection and contact merge                                                                                                                                                                             | backend-developer  | 40, 42                 | M    | #16                   | in-review |
| 59  | [TASK-0078](../tasks/TASK-0078-merge-ui.md) Build the contact merge page                                                                                                                                                                                                    | frontend-developer | 58                     | S    | #16                   | in-review |
| 60  | [TASK-0062](../tasks/TASK-0062-auto-assignment-engine.md) Build the auto-assignment engine                                                                                                                                                                                  | backend-developer  | 16, 55                 | M    | #17                   | in-review |
| 61  | [TASK-0079](../tasks/TASK-0079-assignment-rules-ui.md) Build the assignment rules admin page                                                                                                                                                                                | frontend-developer | 60                     | S    | #17                   | in-review |
| 62  | [TASK-0063](../tasks/TASK-0063-meta-connection-webhook.md) Connect the client's own Meta app and receive lead webhooks; [TASK-0064](../tasks/TASK-0064-meta-lead-fetch-mapping.md) Fetch Meta leads and map them into the CRM                                               | backend-developer  | 27, 34, 56             | L    | #8, #9                | in-review |
| 63  | [TASK-0080](../tasks/TASK-0080-ad-platform-connection-ui.md) Build the ad-platform connection and form-mapping pages                                                                                                                                                        | frontend-developer | 62                     | M    | #8, #9                | in-review |
| 64  | [TASK-0065](../tasks/TASK-0065-csv-import.md) Build CSV import of leads and contacts; [TASK-0066](../tasks/TASK-0066-csv-export.md) Build CSV export of the visible deals and contacts                                                                                      | backend-developer  | 58                     | L    | #14, A1               | in-review |
| 65  | [TASK-0081](../tasks/TASK-0081-import-export-ui.md) Build the import wizard and the export buttons                                                                                                                                                                          | frontend-developer | 64                     | M    | #14, A1               | in-review |
| 66  | [TASK-0067](../tasks/TASK-0067-new-lead-alert.md) Alert staff to new leads                                                                                                                                                                                                  | backend-developer  | 28, 31, 42             | S    | #24                   | in-review |
| 67  | [TASK-0082](../tasks/TASK-0082-m1-tests.md) Write the M1 tests: visibility, dedupe and assignment edge cases                                                                                                                                                                | tester             | 40-66                  | M    | #16, #17, #64         | backlog   |
| 68  | [TASK-0083](../tasks/TASK-0083-security-review-m1.md) Security review of M1                                                                                                                                                                                                 | security-analyst   | 67                     | M    | #1, #2, #7, #8, #14   | in-review |
| 69  | [TASK-0084](../tasks/TASK-0084-qa-review-m1.md) QA review and go/no-go for milestone M1                                                                                                                                                                                     | qa-lead            | 68                     | S    | -                     | backlog   |

### M2 - Quote -> won -> invoice -> payment

TASK files created 2026-12-23 (TASK-0085 to TASK-0117), before M1 is tested,
because the user postponed tests and QA. Every **L** row is split in two, and
rows 71, 75 and 76 too: sending customer messages (TASK-0092), numbering
(TASK-0088) and public links (TASK-0090) are pieces of their own that several
tasks wait for. Row 83 records payments first (TASK-0106) and adds Stripe
after that (TASK-0107). Rows 121 to 123 are new: the designs have these pages
and alerts, but no row covered them. Row 116 (PayPal) gets a TASK file only if
the client needs PayPal. The order to build: TASK-0085 to TASK-0092, then the
catalogue, quotes, invoices, payments and reminders.

| #   | Task                                                                                                                                                                                                                                                                | Owner              | Depends on (plan rows) | Size | SOW refs          | Status      |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------ | ---------------------- | ---- | ----------------- | ----------- |
| 70  | [TASK-0085](../tasks/TASK-0085-communications-catalogue-schema.md) Add the Communications and Catalogue modules with their tables; [TASK-0086](../tasks/TASK-0086-quotes-billing-payments-schema.md) Add the Quotes, Billing and Payments modules with their tables | database-engineer  | 7, 8, 39               | L    | #38, #41-#49, #53 | in-review   |
| 71  | [TASK-0091](../tasks/TASK-0091-template-library-backend.md) Build the message template library; [TASK-0092](../tasks/TASK-0092-customer-message-sending.md) Send templated emails to customers                                                                      | backend-developer  | 24, 70                 | M    | #53               | in-review   |
| 72  | [TASK-0093](../tasks/TASK-0093-template-editor-ui.md) Build the template library pages                                                                                                                                                                              | frontend-developer | 71                     | M    | #53               | in-review   |
| 73  | [TASK-0094](../tasks/TASK-0094-catalogue-backend.md) Build the catalogue backend; [TASK-0095](../tasks/TASK-0095-catalogue-import-bulk-price.md) Build the catalogue import and the bulk price update                                                               | backend-developer  | 25, 70                 | L    | #38               | in-review   |
| 74  | [TASK-0096](../tasks/TASK-0096-catalogue-ui.md) Build the catalogue pages                                                                                                                                                                                           | frontend-developer | 73                     | M    | #38               | in-review   |
| 75  | [TASK-0087](../tasks/TASK-0087-money-tax-calculator.md) Build the money and tax calculator and show amounts in the currency; [TASK-0088](../tasks/TASK-0088-numbering-service.md) Build the gap-free numbering service                                              | backend-developer  | 70                     | M    | #41, #44          | in-review   |
| 76  | [TASK-0089](../tasks/TASK-0089-pdf-documents-foundation.md) Build the PDF foundation with the brand layout; [TASK-0090](../tasks/TASK-0090-public-document-links.md) Build the public links to documents                                                            | backend-developer  | 10, 13                 | M    | #41, #44, #45     | in-review   |
| 77  | [TASK-0097](../tasks/TASK-0097-quote-builder-backend.md) Build the quote builder backend; [TASK-0098](../tasks/TASK-0098-quote-sending-pdf.md) Send quotes with PDF and acceptance link                                                                             | backend-developer  | 71, 73, 75, 76         | L    | #41               | in-review   |
| 78  | [TASK-0099](../tasks/TASK-0099-quotes-list-page-ui.md) Build the quotes list, the quote page and the panel on the deal; [TASK-0100](../tasks/TASK-0100-quote-builder-ui.md) Build the quote builder page                                                            | frontend-developer | 77                     | L    | #41               | in-review   |
| 79  | [TASK-0101](../tasks/TASK-0101-quote-acceptance-backend.md) Build the online acceptance of quotes                                                                                                                                                                   | backend-developer  | 28, 77                 | M    | #42               | in-review   |
| 80  | [TASK-0102](../tasks/TASK-0102-public-quote-page.md) Build the public quote page                                                                                                                                                                                    | frontend-developer | 79                     | S    | #42               | in-review   |
| 81  | [TASK-0103](../tasks/TASK-0103-invoice-generation.md) Create invoices from won deals; [TASK-0104](../tasks/TASK-0104-invoice-issue-tax-pdf.md) Issue invoices with number and tax invoice PDF                                                                       | backend-developer  | 48, 77                 | L    | #43, #44          | in-review   |
| 82  | [TASK-0105](../tasks/TASK-0105-invoice-send-status-void.md) Send, track, void and export invoices                                                                                                                                                                   | backend-developer  | 71, 81                 | M    | #45, #48          | in-review   |
| 83  | [TASK-0106](../tasks/TASK-0106-payment-recording.md) Record payments and keep the balance right; [TASK-0107](../tasks/TASK-0107-payment-gateway-stripe.md) Take online payments with Stripe                                                                         | backend-developer  | 10, 27, 82             | L    | #46, #48          | in-review   |
| 116 | **Conditional** (if the client needs PayPal, otherwise 1.x): PayPal adapter for `PaymentGateway`; PayPal SDK `paypal/paypal-server-sdk` needs separate approval, or use the HTTP client against PayPal's REST API                                                   | backend-developer  | 83                     | L    | #46, A4           | not started |
| 117 | [TASK-0108](../tasks/TASK-0108-payment-receipt-email.md) Email a receipt for every payment                                                                                                                                                                          | backend-developer  | 71, 83                 | S    | A2 (part of #50)  | in-review   |
| 84  | [TASK-0109](../tasks/TASK-0109-public-invoice-pay-page.md) Build the public invoice and pay page                                                                                                                                                                    | frontend-developer | 82, 83                 | S    | #45, #46          | in-review   |
| 85  | [TASK-0110](../tasks/TASK-0110-invoices-payments-ui.md) Build the invoices and payments pages                                                                                                                                                                       | frontend-developer | 82                     | M    | #48               | in-review   |
| 86  | [TASK-0111](../tasks/TASK-0111-overdue-reminders.md) Mark invoices overdue and remind customers                                                                                                                                                                     | backend-developer  | 32, 82                 | S    | #49               | in-review   |
| 121 | [TASK-0112](../tasks/TASK-0112-automation-rules-page.md) Build the automation rules page                                                                                                                                                                            | frontend-developer | 32                     | M    | #49               | in-review   |
| 122 | [TASK-0113](../tasks/TASK-0113-commerce-settings-pages.md) Build the numbering, document, quote and invoice settings pages                                                                                                                                          | frontend-developer | 75, 76, 77, 81, 83     | M    | #41, #44, #46     | in-review   |
| 123 | [TASK-0114](../tasks/TASK-0114-staff-deal-task-alerts.md) Alert staff about won deals, handed-over deals and assigned tasks                                                                                                                                         | backend-developer  | 31, 48, 52             | S    | #34               | in-review   |
| 87  | [TASK-0115](../tasks/TASK-0115-m2-tests.md) Write the M2 tests: totals, numbering, webhooks, links and visibility                                                                                                                                                   | tester             | 71-86, 117             | M    | #41-#49, A2       | backlog     |
| 88  | [TASK-0116](../tasks/TASK-0116-security-review-m2.md) Security review of M2                                                                                                                                                                                         | security-analyst   | 87                     | M    | #41-#46           | in-review   |
| 89  | [TASK-0117](../tasks/TASK-0117-qa-review-m2.md) QA review and go/no-go for milestone M2                                                                                                                                                                             | qa-lead            | 88                     | S    | -                 | backlog     |

### M3 - Scheduling, communications, notifications and reminders

| #   | Task                                                                                                                                                                                                                                                                                                                                     | Owner              | Depends on  | Size | SOW refs               | Status      |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------ | ----------- | ---- | ---------------------- | ----------- |
| 90  | [TASK-0118](../tasks/TASK-0118-scheduling-schema.md) M3 migrations per DES #5, #8, #9 (technicians, booking windows, bookings, mailbox connections, synced messages, SMS log)                                                                                                                                                            | database-engineer  | 5, 8, 9, 39 | M    | #31, #52, #58          | in-review   |
| 91  | [TASK-0119](../tasks/TASK-0119-sms-channel-contract.md) SMS `MessageChannel` contract, channel selection with email fallback, delivery log (no provider adapter in Phase 1)                                                                                                                                                              | backend-developer  | 27, 71, 90  | S    | #31                    | in-review   |
| 92  | [TASK-0120](../tasks/TASK-0120-design-mailbox-two-way-email.md), [TASK-0121](../tasks/TASK-0121-mailbox-google-connection-sending.md), [TASK-0122](../tasks/TASK-0122-mailbox-inbound-sync.md) Google Workspace mailbox adapter (client-owned OAuth app): send as user, inbound sync, match to contacts, timeline logging, token refresh | backend-developer  | 27, 50, 90  | L    | #52                    | in-review   |
| 93  | **Moved out** (1.x or Phase 2, user decision 2026-12-10): Microsoft 365 mailbox adapter (same contract)                                                                                                                                                                                                                                  | backend-developer  | 92          | M    | #52                    | moved out   |
| 94  | [TASK-0123](../tasks/TASK-0123-mailbox-pages-composer.md) Mailbox connection UI and email composer on records                                                                                                                                                                                                                            | frontend-developer | 92          | M    | #52                    | in-review   |
| 95  | [TASK-0124](../tasks/TASK-0124-lead-acknowledgement-email.md) Customer acknowledgement on new lead (email; SMS when an SMS adapter is configured)                                                                                                                                                                                        | backend-developer  | 32, 71, 91  | S    | #24, #53               | in-review   |
| 96  | [TASK-0125](../tasks/TASK-0125-response-time-escalation.md) Response-time escalation and reassignment rule                                                                                                                                                                                                                               | backend-developer  | 32, 50, 60  | M    | #26                    | in-review   |
| 97  | [TASK-0126](../tasks/TASK-0126-quote-follow-up-tasks.md) Quote follow-up task rule (default day 1, 3, 7)                                                                                                                                                                                                                                 | backend-developer  | 32, 52, 77  | S    | #29                    | in-review   |
| 98  | [TASK-0127](../tasks/TASK-0127-daily-agenda-email.md) Daily agenda email at configured local time on business days                                                                                                                                                                                                                       | backend-developer  | 32, 52      | S    | #30                    | in-review   |
| 99  | [TASK-0128](../tasks/TASK-0128-technicians-hours-windows.md), [TASK-0129](../tasks/TASK-0129-bookings-backend.md) Bookings backend: technicians, windows and hours, booking from deal, stage move, cancel/reschedule, job-completed Action                                                                                               | backend-developer  | 46, 81, 90  | L    | #43, #58               | in-review   |
| 100 | [TASK-0130](../tasks/TASK-0130-scheduling-settings-pages.md), [TASK-0131](../tasks/TASK-0131-booking-calendar.md), [TASK-0132](../tasks/TASK-0132-booking-dialog-page-my-jobs.md) Booking calendar UI: day, week, by technician; create booking from deal                                                                                | frontend-developer | 99          | L    | #58                    | in-review   |
| 101 | [TASK-0133](../tasks/TASK-0133-booking-messages-reminders.md) Booking confirmation, 24h and 2h reminders (email; SMS when an SMS adapter is configured), technician next-day list                                                                                                                                                        | backend-developer  | 91, 99      | M    | #31                    | in-review   |
| 118 | **Optional** (only if the client chooses an SMS provider during Phase 1, otherwise Phase 2): SMS provider adapter for `MessageChannel`                                                                                                                                                                                                   | backend-developer  | 91          | M    | #31                    | not started |
| 102 | [TASK-0134](../tasks/TASK-0134-m3-tests.md) M3 tests: DST and timezone scheduling, idempotent timed actions, mailbox and SMS-channel fakes (email fallback), visibility                                                                                                                                                                  | tester             | 91-101      | M    | #26, #29-#31, #52, #58 | backlog     |
| 103 | [TASK-0135](../tasks/TASK-0135-security-review-m3.md) Security review M3 (REV): OAuth token storage, inbound email HTML and attachments, SMS channel contract                                                                                                                                                                            | security-analyst   | 102         | M    | #31, #52               | in-review   |
| 104 | [TASK-0136](../tasks/TASK-0136-qa-review-m3.md) QA review M3 (REV) and milestone go/no-go, verified on staging; MySQL test run via Sail                                                                                                                                                                                                  | qa-lead            | 103         | S    | -                      | backlog     |

### M4 - Dashboard, hardening and release 1.0.0

| #   | Task                                                                                                                                                                                      | Owner              | Depends on        | Size | SOW refs |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------ | ----------------- | ---- | -------- |
| 105 | [TASK-0137](../tasks/TASK-0137-sales-dashboard-backend.md) Reporting query classes and sales dashboard backend (visibility-scoped, install timezone)                                      | backend-developer  | 46, 50, 81        | M    | #61      |
| 106 | [TASK-0138](../tasks/TASK-0138-dashboard-page.md) Dashboard UI (deferred props with skeletons, charts)                                                                                    | frontend-developer | 10, 105           | M    | #61      |
| 107 | [TASK-0141](../tasks/TASK-0141-two-factor-per-role.md) 2FA verification under roles; per-role enforcement if the user decides so                                                          | backend-developer  | 18                | S    | #66      |
| 108 | [TASK-0142](../tasks/TASK-0142-mysql-performance-pass.md) Performance pass at S1 reference volumes on MySQL: indexes, N+1, board and list timings                                         | database-engineer  | 105               | M    | NFR      |
| 109 | [TASK-0143](../tasks/TASK-0143-mysql-full-test-run.md) Full test suite on MySQL 8 via Sail (manual; CI job stays Phase 2)                                                                 | devops-engineer    | 108               | S    | NFR      |
| 110 | **Moved out** (Phase 2, user decision 2026-12-10; REQ-0001 C1): backups - daily DB and files, encrypted off-server storage in the install region, retention, restore test, GUIDE          | devops-engineer    | -                 | M    | #68      |
| 111 | [TASK-0148](../tasks/TASK-0148-first-client-install.md) Production install for the first client (region per ADR-0007) from the tagged release verified on staging; final deploy checklist | devops-engineer    | 115, 120          | M    | -        |
| 112 | [TASK-0145](../tasks/TASK-0145-release-preparation-1-0-0.md) Release preparation: `config/crm.php` 1.0.0, `docs/guides/changelog.md`, upgrade notes                                       | devops-engineer    | 109               | S    | -        |
| 113 | [TASK-0144](../tasks/TASK-0144-privacy-checklist.md) Privacy checklist: third-party processor list for the client's disclosure, data access/correction path                               | security-analyst   | 64                | S    | NFR      |
| 114 | [TASK-0146](../tasks/TASK-0146-final-security-review.md) Final security review (REV) with `composer audit` and `npm audit`                                                                | security-analyst   | 105-109, 112, 113 | M    | all      |
| 115 | [TASK-0147](../tasks/TASK-0147-acceptance-on-staging.md) Acceptance verification on staging against REQ-0001 Phase 1 criteria; release go/no-go (REV)                                     | qa-lead            | 114               | M    | all      |
| 124 | [TASK-0139](../tasks/TASK-0139-lead-task-settings-pages.md) Build the settings pages for repeat leads, channels and task types                                                            | frontend-developer | 46, 60            | S    | #2, #7   |
| 125 | [TASK-0140](../tasks/TASK-0140-planned-steps-deal-panel.md) Show the planned automatic steps on the deal page                                                                             | backend-developer  | 121               | S    | #28      |
| 126 | [TASK-0149](../tasks/TASK-0149-design-erase-personal-data.md) Design erasing the personal data of a contact                                                                               | software-architect | 113               | S    | NFR      |
| 127 | [TASK-0150](../tasks/TASK-0150-erase-contact-core.md) Build the erasing of a contact and its audit entries                                                                                | backend-developer  | 126               | M    | NFR      |
| 128 | [TASK-0151](../tasks/TASK-0151-erase-records-of-contact.md) Erase the records other modules keep about a contact                                                                          | backend-developer  | 127               | L    | NFR      |
| 129 | [TASK-0152](../tasks/TASK-0152-erase-contact-page.md) Build the page to erase a contact                                                                                                   | frontend-developer | 128               | M    | NFR      |
| 130 | [TASK-0153](../tasks/TASK-0153-pack-saved-views.md) Add the ready-made list views of the industry pack                                                                                    | backend-developer  | 54, 55            | S    | #20      |

**Row count (2026-12-10):** 120 rows (#1-#120).

| Milestone | Phase 1 rows | Conditional / optional | Moved out | Total rows |
| --------- | ------------ | ---------------------- | --------- | ---------- |
| M0        | 40           | -                      | -         | 40         |
| M1        | 31           | -                      | -         | 31         |
| M2        | 21           | 1 (#116 PayPal)        | -         | 22         |
| M3        | 14           | 1 (#118 SMS adapter)   | 1 (#93)   | 16         |
| M4        | 10           | -                      | 1 (#110)  | 11         |
| **Total** | **116**      | **2**                  | **2**     | **120**    |

Phase 1 rows include 9 designs and 1 approval row. L rows will be split when
TASK files are created, so the final TASK count will be higher.

## Risks & mitigations

| Risk                                                                                                                                                             | Impact | Mitigation                                                                                                                                                                                                    |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **No automated backup at Phase 1 go-live** (#68 moved to Phase 2)                                                                                                | high   | Client sign-off C1 before go-live. Suggestion only, for agreement with the client: hosting-provider snapshots or a documented manual `mysqldump` routine until Phase 2; schedule Phase 2 backups first        |
| **One Meta app per client**: every new client needs its own Meta app, App Review and business verification - weeks of lead time per client, on the client's side | high   | Start the client's app setup and review at contract start (M0); give the client a setup checklist; build against Meta's test-lead tool on staging; the M1 slice works without Meta (forms, manual entry, CSV) |
| Phase 1 ships customer messages by email only although #31 (Must) mentions SMS                                                                                   | high   | Client sign-off C2; SMS contract (#91) ready so an adapter (#118) can be added without touching callers                                                                                                       |
| Client-owned Google OAuth app per install: the client must create it and grant admin consent; Microsoft 365 not in Phase 1                                       | med    | Internal Workspace app avoids Google's restricted-scope verification; setup checklist; mailbox work in M3, off the critical path; Microsoft adapter later on the same contract (C4)                           |
| Client accounts and business details arrive late (Stripe, Meta app, Google app, DNS, price list, templates)                                                      | high   | Request everything in the list below now; use test/sandbox modes on staging; track as blockers on tasks                                                                                                       |
| Phase 1 is large (41 features + additions + foundations); risk of a wide half-built system                                                                       | high   | Thin milestones each ending in QA go/no-go on staging; Must before Should; Phase 1 Shoulds may move to 1.x (user decision, C3)                                                                                |
| Record visibility leak (agent sees others' leads, invoices)                                                                                                      | high   | ADR-0009 `visibleTo` + policies; a visibility test per list/search/export (#36, #67, #87, #102); security review per milestone                                                                                |
| One shared staging environment for all clients: pack differences, leftover data, client test sessions colliding                                                  | med    | Test data only, never real customer data; reseed per pack and release (#120); schedule client acceptance sessions; per-client production settings checked in the deploy checklist                             |
| Brand or industry values leak into core code                                                                                                                     | med    | All defaults in the pack (#24); QA checklist item and a grep for client terms in `app/` and `resources/js` at each review                                                                                     |
| SQLite vs MySQL differences hidden until production (locks, FULLTEXT, collation)                                                                                 | med    | ADR-0007 portability rules; manual Sail MySQL runs at each milestone QA (#69, #89, #104, #109); numbering and round-robin locks tested on MySQL                                                               |
| Timezone and DST errors in reminders, agenda and dashboard                                                                                                       | med    | UTC storage, install timezone setting, DST boundary tests (#102), one scheduling helper in the automation engine (#32)                                                                                        |
| PDF generation quality and performance (fonts, layout, Unicode)                                                                                                  | med    | Pure-PHP renderer (approved `barryvdh/laravel-dompdf`) that needs no browser on the VPS; simple table layouts; PDF foundation (#76) proves it before quotes and invoices                                      |
| Payment webhooks: duplicate or out-of-order events, partial payments, a second gateway (PayPal)                                                                  | med    | Webhook pipeline idempotent by event ID (#27); payment state derived from recorded payments; the contract is designed for two gateways from the start (#7, #83); test mode end to end on staging              |
| Public endpoints abused (forms, invitations, quote accept, pay links)                                                                                            | med    | Captcha, honeypot, rate limits, signed expiring URLs, no PII in URLs; security reviews #37, #68 and #88                                                                                                       |
| Inbound email content (HTML, attachments) enables XSS or fills storage                                                                                           | med    | Sanitised HTML rendering, attachment size limits, `Storage` disks; security review #103                                                                                                                       |
| Queue worker or cron not running in production delays alerts and reminders                                                                                       | med    | Supervisor/systemd templates and failed-job alert (#33); scheduler heartbeat check in the deploy checklist                                                                                                    |
| Web push on iOS works only for installed PWAs                                                                                                                    | low    | Set expectation with the client; in-app and email alerts always on                                                                                                                                            |
| Disabling self-registration breaks existing auth tests                                                                                                           | low    | Update `tests/Feature/Auth/RegistrationTest.php` deliberately in #18/#119; keep all other Fortify tests green                                                                                                 |
| Optional packages (Socialite, PayPal SDK, mail transport, `vite-plugin-pwa`) not yet approved                                                                    | low    | Default to the HTTP client or native code; ask for approval only when a task needs one                                                                                                                        |

## Third-party accounts and inputs needed

**From the client** (SOW section 7 client responsibilities, plus what the
plan needs; new responsibilities are listed in REQ-0001 C5):

| Item                                                                                                                                                          | Needed by                   | For            |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------- | -------------- |
| Business details: legal name, business identifier, address, bank details, logo, colours, payment terms, invoice and quote number format                       | M0 (#24)                    | #44, branding  |
| **The client's own Meta app** in their Business Manager, Meta App Review for lead access and business verification; Facebook page admin and ad account access | M0 start (review lead time) | #8, #9         |
| Website admin/developer access to add form posts or the embed script                                                                                          | M1 (#56)                    | #1, #2, #5, #7 |
| Captcha site/secret keys (Turnstile or reCAPTCHA) for the website domain                                                                                      | M1 (#56)                    | #7             |
| Existing customer data CSV (single import)                                                                                                                    | M1 (#64)                    | #14            |
| Service areas (postcodes/localities and zones) and assignment rules                                                                                           | M1                          | #6, #17        |
| Price list CSV (products and services), current tax settings                                                                                                  | M2 (#73)                    | #38            |
| Stripe account (verified, live and test keys, webhook endpoint)                                                                                               | M2 (#83)                    | #46            |
| PayPal business account - only if PayPal is needed (A4)                                                                                                       | M2 (#116)                   | #46, A4        |
| Template approvals (email templates, quote and invoice PDFs) within 3 business days per draft                                                                 | M2-M3                       | #41, #44, #53  |
| **Google Workspace admin**: create the client-owned internal OAuth app in their Google Cloud project and grant consent (assumption: per client, like Meta)    | M3 (#92)                    | #52            |
| SMS provider account and sender ID - only when the client wants SMS                                                                                           | optional (#118) or Phase 2  | #31            |
| Transactional email provider account and DNS access for SPF, DKIM, DMARC for their domain                                                                     | M4 (#111)                   | all email      |
| Domain/subdomain and DNS for the CRM; VPS in the client's region                                                                                              | M4 (#111)                   | #67            |
| Named contact for testing on staging and phase sign-off; written sign-off on REQ-0001 C1-C6                                                                   | M1                          | acceptance     |

**From the user (vendor):** the staging server (vendor's own, #34) with a
mail-sending setup for test data; optional package approvals when a task
needs one.

## Packages

`spatie/laravel-permission` was approved earlier (ADR-0009). The user
approved the recommended batch on 2026-12-10. Nothing is installed yet; each
package is installed by the task that first needs it.

| Package                                                                                                                               | Purpose                                                     | Needed by           | Status                                                                                                                                                       |
| ------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------- | ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `barryvdh/laravel-dompdf`                                                                                                             | Quote and invoice PDFs, pure PHP (no browser on the VPS)    | #76                 | **Approved** 2026-12-10; installed 2026-12-23 (TASK-0089)                                                                                                    |
| `stripe/stripe-php`                                                                                                                   | Stripe checkout sessions and webhook signature verification | #83                 | **Approved** 2026-12-10                                                                                                                                      |
| `giggsey/libphonenumber-for-php`                                                                                                      | E.164 phone normalisation for dedupe (ADR-0007 rule)        | #40                 | **Approved** 2026-12-10                                                                                                                                      |
| `minishlink/web-push`                                                                                                                 | Web push with VAPID                                         | #31                 | **Approved** 2026-12-10 as "the web-push package" (assumed `minishlink/web-push`; the `laravel-notification-channels/webpush` wrapper would need confirming) |
| `@dnd-kit/core`, `@dnd-kit/sortable`                                                                                                  | Kanban drag and drop (accessible, keyboard support)         | #47                 | **Approved** 2026-12-10                                                                                                                                      |
| `@tanstack/react-table`                                                                                                               | Headless data table (shadcn data-table pattern)             | #35                 | **Approved** 2026-12-10                                                                                                                                      |
| `recharts`                                                                                                                            | Dashboard charts (shadcn chart component)                   | #106                | **Approved** 2026-12-10                                                                                                                                      |
| `date-fns`, `@date-fns/tz`                                                                                                            | Date formatting and timezone handling in the UI             | #35, #100           | **Approved** 2026-12-10                                                                                                                                      |
| shadcn/ui component batch (`react-day-picker`, `cmdk`, `@radix-ui/react-popover`, `-tabs`, `-switch`, `-radio-group`, `-scroll-area`) | Date picker, combobox, tabs, switches                       | #19, #35            | **Approved** 2026-12-10                                                                                                                                      |
| `paypal/paypal-server-sdk` (PayPal's official PHP SDK)                                                                                | PayPal adapter                                              | #116                | Needs approval when PayPal is chosen; alternative: HTTP client against PayPal's REST API                                                                     |
| `laravel/socialite` (+ `socialiteproviders/microsoft`)                                                                                | OAuth for mailbox connections                               | #92 (and later #93) | Needs approval when needed; Phase 1 default is plain OAuth with the HTTP client                                                                              |
| Mail transport for the chosen provider (`symfony/postmark-mailer`, `aws/aws-sdk-php` for SES, ...)                                    | Transactional email                                         | #111                | Needs approval when needed; not needed over SMTP                                                                                                             |
| `vite-plugin-pwa`                                                                                                                     | Service worker generation                                   | #30                 | Needs approval when needed; Phase 1 default is a small hand-written service worker                                                                           |
| `google/apiclient`, `microsoft/microsoft-graph`, SMS provider SDKs (for example `twilio/sdk`)                                         | Provider SDKs                                               | #92, #93, #118      | Not recommended; HTTP client adapters                                                                                                                        |
| FullCalendar resource views                                                                                                           | Technician calendar                                         | #100                | Not recommended: resource views need a commercial licence; build a custom grid                                                                               |

## Open questions for the user

All nine questions from the first draft were answered by the user on
2026-12-10 (Meta app per client; Google Workspace first; email-only SMS;
packages approved; invitation only; export and receipt email in Phase 1;
Shoulds may slip to 1.x; one vendor staging; backups to Phase 2).

Remaining:

1. Confirm `minishlink/web-push` as the approved web-push package (rather than the `laravel-notification-channels/webpush` wrapper). _Settled 2026-12-21: TASK-0036 uses `minishlink/web-push`._

Client-facing questions (PayPal need, invoice trigger, auto-issue vs draft
invoices, 2FA enforcement, interim backup approach, SMS provider when wanted)
and sign-off items C1-C6 are in
[REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Definition of done

- [ ] All Phase 1 rows `done` with tests passing (`php artisan test --compact <paths>`); conditional/optional rows done or explicitly deferred
- [ ] `vendor/bin/pint --dirty --format agent` and `composer types:check` clean
- [ ] `npm run check` and `npm run types:check` clean for frontend changes
- [ ] `composer ci:check` passes; full suite also passes on MySQL 8 via Sail (#109)
- [ ] Every list, search and export has own/team visibility tests (ADR-0009)
- [ ] **Every feature verified on the shared staging environment** before release; every Phase 1 Must acceptance criterion in REQ-0001 verified on staging (#115)
- [ ] Security reviews (REV) for M0-M3 and the final review with verdict GO
- [ ] QA reviews (REV) for M0-M3 and the release review with verdict GO
- [ ] Client written sign-off on REQ-0001 C1-C6 (including the backup deviation and the interim measure)
- [ ] `config/crm.php` version 1.0.0, changelog and upgrade notes in `docs/guides/` (#112); release-flow GUIDE in place (#120)
- [ ] Release 1.0.0 tagged by the user and installed on the first client's production install (#111)
- [ ] No brand- or client-specific values in core code; client defaults live in the pack
- [ ] REQ-0001 marked `delivered` for its Phase 1 scope

## Progress notes

- 2026-12-10 - created by project-manager from REQ-0001 (draft) and ADR-0003 to ADR-0009. TASK files will be created after the user approves this plan.
- 2026-12-10 - re-planned after the user answered the open questions (plan stays `draft`). Phase 1 is now 41 SOW features (#68 backups moved to Phase 2) plus additions A1-A4. Added rows #116 PayPal adapter (conditional), #117 receipt email, #118 SMS provider adapter (optional), #119 invitation acceptance page, #120 release-flow guide. Marked #93 Microsoft mailbox and #110 backups as moved out. #91 is now the SMS contract with email fallback; #95 and #101 are email-first. #34 is the single vendor staging environment; #111 now follows acceptance on staging (#115). Recommended packages marked approved. Sign-off items are kept in REQ-0001 (C1-C6).
- 2026-12-10 - approved by the user; TASK files are created per milestone, starting with M0. Created TASK-0001 to TASK-0045 for M0: L rows #6, #7, #25, #27 and #32 were each split into two tasks; row #10 is recorded as TASK-0012 (`done`, packages approved by the user). Dependencies refined: the audit log writer (#17) now comes before settings (#13), permissions (#14) and teams (#16) so every Platform Action is audited from the start, and the Platform migrations (#12) need the module skeleton (#11). Only TASK-0001 is `todo`; the rest wait in `backlog` on their dependencies.
- 2026-12-23 - main session - M2 planned: 33 TASK files, TASK-0085 to TASK-0117. Rows #121 (automation rules page), #122 (numbering, document, quote, invoice and payment settings pages) and #123 (alerts for won deals, handed-over deals and assigned tasks) added, because the approved designs have them and no row did. `todo`: TASK-0085, TASK-0089, TASK-0112 and TASK-0114.
- 2026-12-26 - main session - M3 planned: 19 TASK files, TASK-0118 to TASK-0136. Rows #90, #92, #99 and #100 are split into several tasks. Two-way email had a provider contract but no design of its tables and rules, so TASK-0120 writes one, which the user approves before TASK-0121 starts. Row #118 (SMS adapter) stays optional and has no task.
- 2026-12-26 - main session - M4 planned: 12 TASK files, TASK-0137 to TASK-0148. Rows #124 (settings pages for repeat leads, channels and task types) and #125 (planned automatic steps on the deal page) added, because the approved designs have them and no row did. Row #107 waits for the user's answer about two-factor login per role.
- 2026-12-26 - main session - the user approved DES-0012 (two-way email) with the recommended answers; rows #92 and #94 are built and in review.
- 2026-12-26 - main session - the user decided that Owner and Admin must use two-factor login; row #107 is built and in review.
- 2026-12-26 - main session - the user decided that 1.0.0 can erase the personal data of a contact. Rows #126 to #129 added (TASK-0149 to TASK-0152); the release (#114, #115, #111) waits for them. DES-0013 is a draft for the user to approve.
- 2026-12-26 - main session - the user approved DES-0013; rows #126 to #129 are built (TASK-0149 done, TASK-0150 to TASK-0152 in review).
- 2026-12-26 - main session - row #130 (ready-made list views of the industry pack, TASK-0153) added and built, because DES-0006 has it and no row did. Row #120 (release guide) is written; it is tried when staging exists.
