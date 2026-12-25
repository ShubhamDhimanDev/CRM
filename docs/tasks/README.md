# Task Board

One row per task, grouped by status. Move the row when the task's `status`
changes (see [RULES.md §4-5](../RULES.md#4-status-lifecycles)). Template:
[task.md](../templates/task.md).

Columns: **ID** (linked) · **Title** · **Owner** · **Priority** · **Plan** · **Updated**

Current plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md). TASK files
exist for milestones M0 (TASK-0001 to TASK-0045) and M1 (TASK-0046 to
TASK-0084) and M2 on
2026-12-23 (TASK-0085 to TASK-0117); M3 and M4 tasks are created when each
milestone starts.

## In progress

| ID  | Title | Owner | Priority | Plan | Updated |
| --- | ----- | ----- | -------- | ---- | ------- |

## In review

| ID                                                           | Title                                                                    | Owner              | Priority | Plan                                                | Updated    |
| ------------------------------------------------------------ | ------------------------------------------------------------------------ | ------------------ | -------- | --------------------------------------------------- | ---------- |
| [TASK-0023](TASK-0023-roles-permission-matrix-ui.md)         | Build the roles list and permission matrix UI                            | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0026](TASK-0026-audit-log-viewer-ui.md)                | Build the audit log viewer                                               | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0032](TASK-0032-webhook-pipeline-outbound-http.md)     | Build the inbound webhook pipeline and outbound HTTP handling            | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0034](TASK-0034-notification-centre-ui.md)             | Build the notification centre and preferences page                       | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0042](TASK-0042-shared-ui-kit-data-table.md)           | Build the shared UI kit: data table, filters and saved views             | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0030](TASK-0030-custom-fields-tags-ui.md)              | Build the custom field admin, field components and tag input             | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0035](TASK-0035-pwa-manifest-service-worker.md)        | Make the CRM an installable web app                                      | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0036](TASK-0036-web-push-channel.md)                   | Add the web push notification channel                                    | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0046](TASK-0046-contacts-pipelines-modules-schema.md)  | Create the Contacts and Pipelines modules and their tables               | database-engineer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0047](TASK-0047-leads-activities-import-schema.md)     | Create the Leads and Activities modules and the import and export tables | database-engineer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0048](TASK-0048-list-framework-saved-views.md)         | Build the list framework: list registry, list query and saved views      | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0049](TASK-0049-contacts-backend.md)                   | Build the contacts backend                                               | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0050](TASK-0050-pipelines-stages-backend.md)           | Build the pipelines and stages backend                                   | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0051](TASK-0051-deals-backend.md)                      | Build the deals backend: records, owner and team, custom fields and tags | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0068](TASK-0068-contacts-ui.md)                        | Build the contacts list, contact page and forms                          | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0069](TASK-0069-pipelines-admin-ui.md)                 | Build the pipelines and stages admin pages                               | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0072](TASK-0072-board-page-ui.md)                      | Build the board page: columns, cards and pipeline switcher               | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0073](TASK-0073-board-drag-drop-ui.md)                 | Add drag and drop to the board                                           | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0076](TASK-0076-tasks-ui.md)                           | Build the tasks pages and the task panel                                 | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0056](TASK-0056-won-lost-reopen-lost-reasons.md)       | Build won, lost and reopen, and the lost-reason list                     | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0074](TASK-0074-won-lost-dialogs-lost-reasons-ui.md)   | Build the won, lost and reopen dialogs and the lost-reason admin page    | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0075](TASK-0075-timeline-ui.md)                        | Build the timeline and the note and call-log forms                       | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0058](TASK-0058-attribution-channels-service-areas.md) | Build attribution, channel rules and service areas                       | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0059](TASK-0059-form-capture-endpoint-spam.md)         | Build the public form capture endpoint with spam protection              | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0060](TASK-0060-embed-script-form-sources.md)          | Build the embed script and form source management                        | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0077](TASK-0077-lead-sources-admin-ui.md)              | Build the form sources, channel rules and service areas admin pages      | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0062](TASK-0062-auto-assignment-engine.md)             | Build the auto-assignment engine                                         | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0079](TASK-0079-assignment-rules-ui.md)                | Build the assignment rules admin page                                    | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0067](TASK-0067-new-lead-alert.md)                     | Alert staff to new leads                                                 | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0061](TASK-0061-duplicates-merge.md)                   | Build duplicate detection and contact merge                              | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0078](TASK-0078-merge-ui.md)                           | Build the contact merge page                                             | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0066](TASK-0066-csv-export.md)                         | Build CSV export of the visible deals and contacts                       | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0065](TASK-0065-csv-import.md)                         | Build CSV import of leads and contacts                                   | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0064](TASK-0064-meta-lead-fetch-mapping.md)            | Fetch Meta leads and map them into the CRM                               | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0063](TASK-0063-meta-connection-webhook.md)            | Connect the client's own Meta app and receive lead webhooks              | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0080](TASK-0080-ad-platform-connection-ui.md)          | Build the ad-platform connection and form-mapping pages                  | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0081](TASK-0081-import-export-ui.md)                   | Build the import wizard and the export buttons                           | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0052](TASK-0052-timeline-backend.md)                   | Build the timeline backend: notes, call logs and system entries          | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0053](TASK-0053-tasks-backend.md)                      | Build the tasks backend                                                  | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0054](TASK-0054-lead-capture-manual-entry.md)          | Build lead capture: CaptureLead, manual entry and the LeadCaptured event | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0055](TASK-0055-board-backend-move-stage.md)           | Build the board backend and moving deals between stages                  | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0057](TASK-0057-search-providers-quick-search.md)      | Build quick search and the contact and deal search providers             | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0070](TASK-0070-deals-list-ui.md)                      | Build the deals list page and the top-bar search                         | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0071](TASK-0071-deal-page-forms-ui.md)                 | Build the deal page and the create and edit forms                        | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0085](TASK-0085-communications-catalogue-schema.md)    | Add the Communications and Catalogue modules with their tables           | database-engineer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0086](TASK-0086-quotes-billing-payments-schema.md)     | Add the Quotes, Billing and Payments modules with their tables           | database-engineer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0087](TASK-0087-money-tax-calculator.md)               | Build the money and tax calculator and show amounts in the currency      | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0088](TASK-0088-numbering-service.md)                  | Build the gap-free numbering service                                     | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0089](TASK-0089-pdf-documents-foundation.md)           | Build the PDF foundation with the brand layout                           | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0090](TASK-0090-public-document-links.md)              | Build the public links to documents                                      | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0091](TASK-0091-template-library-backend.md)           | Build the message template library                                       | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0092](TASK-0092-customer-message-sending.md)           | Send templated emails to customers                                       | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0093](TASK-0093-template-editor-ui.md)                 | Build the template library pages                                         | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0094](TASK-0094-catalogue-backend.md)                  | Build the catalogue backend                                              | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0097](TASK-0097-quote-builder-backend.md)              | Build the quote builder backend                                          | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0098](TASK-0098-quote-sending-pdf.md)                  | Send quotes with PDF and acceptance link                                 | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-24 |
| [TASK-0099](TASK-0099-quotes-list-page-ui.md)                | Build the quotes list, the quote page and the panel on the deal          | frontend-developer | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-24 |
| [TASK-0100](TASK-0100-quote-builder-ui.md)                   | Build the quote builder page                                             | frontend-developer | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-24 |
| [TASK-0101](TASK-0101-quote-acceptance-backend.md)           | Build the online acceptance of quotes                                    | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-24 |
| [TASK-0102](TASK-0102-public-quote-page.md)                  | Build the public quote page                                              | frontend-developer | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-24 |
| [TASK-0103](TASK-0103-invoice-generation.md)                 | Create invoices from won deals                                           | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-24 |
| [TASK-0104](TASK-0104-invoice-issue-tax-pdf.md)              | Issue invoices with number and tax invoice PDF                           | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0105](TASK-0105-invoice-send-status-void.md)           | Send, track, void and export invoices                                    | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0106](TASK-0106-payment-recording.md)                  | Record payments and keep the balance right                               | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0107](TASK-0107-payment-gateway-stripe.md)             | Take online payments with Stripe                                         | backend-developer  | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0108](TASK-0108-payment-receipt-email.md)              | Email a receipt for every payment                                        | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0109](TASK-0109-public-invoice-pay-page.md)            | Build the public invoice and pay page                                    | frontend-developer | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0110](TASK-0110-invoices-payments-ui.md)               | Build the invoices and payments pages                                    | frontend-developer | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0111](TASK-0111-overdue-reminders.md)                  | Mark invoices overdue and remind customers                               | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0112](TASK-0112-automation-rules-page.md)              | Build the automation rules page                                          | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0113](TASK-0113-commerce-settings-pages.md)            | Build the numbering, document, quote and invoice settings pages          | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0095](TASK-0095-catalogue-import-bulk-price.md)        | Build the catalogue import and the bulk price update                     | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-26 |

## Blocked

| ID  | Title | Owner | Blocked by | Plan | Updated |
| --- | ----- | ----- | ---------- | ---- | ------- |

## To do

| ID                                                  | Title                                                             | Owner              | Priority | Plan                                                | Updated    |
| --------------------------------------------------- | ----------------------------------------------------------------- | ------------------ | -------- | --------------------------------------------------- | ---------- |
| [TASK-0040](TASK-0040-staging-environment-setup.md) | Set up the single shared staging environment                      | devops-engineer    | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0096](TASK-0096-catalogue-ui.md)              | Build the catalogue pages                                         | frontend-developer | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-26 |
| [TASK-0114](TASK-0114-staff-deal-task-alerts.md)    | Alert staff about won deals, handed-over deals and assigned tasks | backend-developer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |

## Backlog

| ID                                              | Title                                                                 | Owner            | Priority | Plan                                                | Updated    |
| ----------------------------------------------- | --------------------------------------------------------------------- | ---------------- | -------- | --------------------------------------------------- | ---------- |
| [TASK-0041](TASK-0041-release-flow-guide.md)    | Write the release-flow guide from staging to client installs          | devops-engineer  | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-21 |
| [TASK-0043](TASK-0043-foundation-test-audit.md) | Audit and complete the M0 foundation tests                            | tester           | medium   | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-25 |
| [TASK-0044](TASK-0044-security-review-m0.md)    | Security review of the M0 foundations                                 | security-analyst | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0045](TASK-0045-qa-review-m0.md)          | QA review and go/no-go for milestone M0                               | qa-lead          | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-10 |
| [TASK-0082](TASK-0082-m1-tests.md)              | Write the M1 tests: visibility, dedupe and assignment edge cases      | tester           | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0083](TASK-0083-security-review-m1.md)    | Security review of M1                                                 | security-analyst | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0084](TASK-0084-qa-review-m1.md)          | QA review and go/no-go for milestone M1                               | qa-lead          | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-22 |
| [TASK-0115](TASK-0115-m2-tests.md)              | Write the M2 tests: totals, numbering, webhooks, links and visibility | tester           | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0116](TASK-0116-security-review-m2.md)    | Security review of M2                                                 | security-analyst | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |
| [TASK-0117](TASK-0117-qa-review-m2.md)          | QA review and go/no-go for milestone M2                               | qa-lead          | high     | [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) | 2026-12-23 |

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
