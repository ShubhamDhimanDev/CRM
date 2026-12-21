# Task Board

One row per task, grouped by status. Move the row when the task's `status`
changes (see [RULES.md §4-5](../RULES.md#4-status-lifecycles)). Template:
[task.md](../templates/task.md).

Columns: **ID** (linked) · **Title** · **Owner** · **Priority** · **Plan** · **Updated**

Current plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md). TASK files
exist for milestone M0 (TASK-0001 to TASK-0045); M1-M4 tasks are created when
each milestone starts.

## In progress

| ID  | Title | Owner | Priority | Plan | Updated |
| --- | ----- | ----- | -------- | ---- | ------- |

## In review

| ID                                                   | Title                                                        | Owner              | Priority | Plan                                                | Updated    |
| ---------------------------------------------------- | ------------------------------------------------------------ | ------------------ | -------- | --------------------------------------------------- | ---------- |
| [TASK-0023](TASK-0023-roles-permission-matrix-ui.md) | Build the roles list and permission matrix UI                | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0026](TASK-0026-audit-log-viewer-ui.md)        | Build the audit log viewer                                   | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0034](TASK-0034-notification-centre-ui.md)     | Build the notification centre and preferences page           | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0042](TASK-0042-shared-ui-kit-data-table.md)   | Build the shared UI kit: data table, filters and saved views | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |

## Blocked

| ID  | Title | Owner | Blocked by | Plan | Updated |
| --- | ----- | ----- | ---------- | ---- | ------- |

## To do

| ID                                                       | Title                                                         | Owner              | Priority | Plan                                                | Updated    |
| -------------------------------------------------------- | ------------------------------------------------------------- | ------------------ | -------- | --------------------------------------------------- | ---------- |
| [TASK-0040](TASK-0040-staging-environment-setup.md)      | Set up the single shared staging environment                  | devops-engineer    | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0030](TASK-0030-custom-fields-tags-ui.md)          | Build the custom field admin, field components and tag input  | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0032](TASK-0032-webhook-pipeline-outbound-http.md) | Build the inbound webhook pipeline and outbound HTTP handling | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0035](TASK-0035-pwa-manifest-service-worker.md)    | Make the CRM an installable web app                           | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-17 |

## Backlog

| ID                                              | Title                                                        | Owner             | Priority | Plan                                                | Updated    |
| ----------------------------------------------- | ------------------------------------------------------------ | ----------------- | -------- | --------------------------------------------------- | ---------- |
| [TASK-0036](TASK-0036-web-push-channel.md)      | Add the web push notification channel                        | backend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0041](TASK-0041-release-flow-guide.md)    | Write the release-flow guide from staging to client installs | devops-engineer   | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0043](TASK-0043-foundation-test-audit.md) | Audit and complete the M0 foundation tests                   | tester            | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0044](TASK-0044-security-review-m0.md)    | Security review of the M0 foundations                        | security-analyst  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0045](TASK-0045-qa-review-m0.md)          | QA review and go/no-go for milestone M0                      | qa-lead           | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |

## Done

| ID                                                                   | Title                                                                         | Owner              | Priority | Plan                                                | Updated    |
| -------------------------------------------------------------------- | ----------------------------------------------------------------------------- | ------------------ | -------- | --------------------------------------------------- | ---------- |
| [TASK-0024](TASK-0024-users-teams-admin-ui.md)                       | Build the users and teams admin UI                                            | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0025](TASK-0025-invitation-acceptance-page.md)                 | Build the invitation acceptance page and remove registration UI               | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0020](TASK-0020-invitation-only-user-admin.md)                 | Build invitation-only user administration                                     | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0027](TASK-0027-crm-install-upgrade-pack-loader.md)            | Build crm:install, the crm:upgrade skeleton and the pack loader               | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0029](TASK-0029-custom-field-filters-tags.md)                  | Add custom field filtering, document fields and tags                          | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0031](TASK-0031-integration-connections-credentials.md)        | Build integration connections with encrypted credentials                      | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0038](TASK-0038-automation-timed-actions-scheduler.md)         | Add timed automation actions and the scheduler                                | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0019](TASK-0019-teams-record-visibility.md)                    | Implement the teams tree and own/team/all record visibility                   | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-17 |
| [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md)              | Build the admin panel shell and settings sections UI                          | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-17 |
| [TASK-0022](TASK-0022-branding-delivery-frontend.md)                 | Deliver brand settings to the frontend                                        | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-17 |
| [TASK-0028](TASK-0028-custom-field-definitions-values.md)            | Build custom field definitions and typed value storage                        | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-17 |
| [TASK-0033](TASK-0033-notifications-backend-preferences.md)          | Build the notifications backend and per-user preferences                      | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-17 |
| [TASK-0037](TASK-0037-automation-rule-registry.md)                   | Build the automation rule registry and run log                                | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-17 |
| [TASK-0018](TASK-0018-module-registry-navigation.md)                 | Add the module registry, module enablement and server-built navigation        | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-14 |
| [TASK-0016](TASK-0016-settings-service-brand-settings.md)            | Build the settings service with brand, locale, tax and numbering settings     | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-14 |
| [TASK-0017](TASK-0017-install-permissions-registry.md)               | Install spatie/laravel-permission and build the permission registry           | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-14 |
| [TASK-0015](TASK-0015-audit-log-writer.md)                           | Build the append-only audit log writer                                        | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-11 |
| [TASK-0014](TASK-0014-platform-foundation-migrations.md)             | Create the Platform foundation migrations                                     | database-engineer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-11 |
| [TASK-0039](TASK-0039-queues-scheduler-operations.md)                | Set up named queues and the scheduler for dev and servers                     | devops-engineer    | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-11 |
| [TASK-0013](TASK-0013-scaffold-platform-module-arch-tests.md)        | Scaffold the Platform module and the first architecture tests                 | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-11 |
| [TASK-0009](TASK-0009-design-invoices-payments-gateways.md)          | Design invoices, payments and the multi-gateway contract                      | software-architect | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0008](TASK-0008-design-catalogue-quotes-tax-numbering.md)      | Design the catalogue, quotes, money, tax and numbering                        | software-architect | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0011](TASK-0011-design-scheduling-bookings.md)                 | Design scheduling: technicians, booking windows and bookings                  | software-architect | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0007](TASK-0007-design-crm-core-domain-schema.md)              | Design the CRM core domain and schema                                         | software-architect | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0010](TASK-0010-design-automation-notifications-timed-jobs.md) | Design automation, notifications, templates and timed jobs                    | software-architect | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0006](TASK-0006-design-custom-fields-tags-views.md)            | Design custom fields, tags and saved views                                    | software-architect | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0005](TASK-0005-design-install-upgrade-pack-format.md)         | Design crm:install, crm:upgrade and the industry pack format                  | software-architect | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0002](TASK-0002-design-platform-settings-admin-panel.md)       | Design platform settings, branding delivery, admin panel and registries       | software-architect | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0004](TASK-0004-design-integration-adapters-webhooks.md)       | Design integration adapters, connections and webhook ingestion                | software-architect | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0001](TASK-0001-design-module-map-phase-1.md)                  | Design the module map and Phase 1 module contents                             | software-architect | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0012](TASK-0012-record-phase-1-package-approvals.md)           | Record the Phase 1 package approvals                                          | user               | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0003](TASK-0003-design-authorization-visibility-audit.md)      | Design authorization, teams, record visibility, invitations and the audit log | software-architect | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |

## Cancelled

| ID  | Title | Reason | Updated |
| --- | ----- | ------ | ------- |
