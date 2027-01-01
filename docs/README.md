# CRM Project Documentation

Single source of truth for what we are building, how, why, and where it
stands. **Read [RULES.md](RULES.md) before creating or editing anything in
`docs/`.**

## Current status

_Last updated: 2027-01-01_

- **Phase:** M0 and M1 (lead capture and pipeline) are built except the
  staging server, M2 (quotes, invoices, payments) is built, and M3 (automation, bookings,
  mailbox) is built except the mailbox. Their remaining tests, security and QA
  reviews are postponed by the user.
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
  MySQL 8 or MariaDB 10.11 in production on any VPS, manual deploys, SQLite locally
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
- **Deferred to Phase 2:** MySQL CI job.
- **Daily backups (2026-12-28):** built with a tested restore (TASK-0200, in review;
  [guide](guides/backups.md)). [ADR-0011](decisions/ADR-0011-backups-built-into-the-crm.md)
  waits for the user. Copies off the server go to Amazon S3 once an account is connected
  (TASK-0201, in review); not checked with a real one.
- **Lead scoring and incomplete leads (2026-12-28):** built, in review (TASK-0210,
  TASK-0211). [DES-0021](designs/DES-0021-lead-scoring-incomplete-leads.md) approved.
- **Follow-up emails (2026-12-29):** review requests, email sequences, win-back emails
  and unsubscribe built, in review (TASK-0250 to TASK-0253).
  [DES-0025](designs/DES-0025-follow-up-emails.md) waits for the user.
- **Email campaigns (2026-12-30):** one email to filtered customers who agreed to marketing
  emails (#56, TASK-0330 and TASK-0331, in review).
  Consent beforehand is a user decision (2026-12-30).
  [DES-0033](designs/DES-0033-email-campaigns.md) approved.
- **SMS and phone calls (2026-12-30):** click-to-call, leads from missed calls, SMS to
  customers and staff and SMS campaigns through Twilio, the user's choice (#12, #13, #25, #32,
  #56, TASK-0340 to TASK-0344, in review). Off until an account is connected; not checked with a
  real one. [DES-0034](designs/DES-0034-sms-and-phone-calls.md) waits for the user.
- **WhatsApp chats and conversion events (2026-12-30):** #11 and #10 built, in review
  (TASK-0360 to TASK-0363), tried with simulated messages only. Conversion events send
  customer data to Meta and stay off until the user decides.
  [DES-0036](designs/DES-0036-whatsapp-chats-meta-conversions.md) waits for the user.
- **Delivered and bounced emails (2026-12-31):** the open part of #55, through Postmark
  (TASK-0390, in review). Off until an account is connected; tried with simulated reports only.
  Postmark is not confirmed by the user. [DES-0039](designs/DES-0039-email-delivery-tracking.md)
  waits for the user.
- **More lead sources (2026-12-31):** #15 built, in review (TASK-0420, TASK-0421): lead forms
  of Google Ads, and Messenger chats, which Google's Chat button on the business listing can
  open. Off until connected; tried with simulated calls only.
  [DES-0042](designs/DES-0042-more-lead-sources.md) waits for the user.
- **Accounting sync (2026-12-30):** invoices, credit notes, payments and refunds go to Xero
  (#51, TASK-0350 and TASK-0351, in review). Xero is a user decision (2026-12-30). Built with
  simulated answers; a real account has to be connected to check it.
  [DES-0035](designs/DES-0035-accounting-sync-xero.md) waits for the user.
- **AI summaries (2026-12-31):** Claude sums up deals and drafts answers to chats and emails (#70,
  TASK-0450 and TASK-0451, in review). Off until an account is connected; tried with simulated
  answers only. It sends customer data to Anthropic.
  [DES-0045](designs/DES-0045-ai-summaries-reply-drafts.md) waits for the user.
- **Card reader payments (2027-01-01):** staff take a card payment in person from an invoice
  (#47, TASK-0400 and TASK-0401, in review), on the readers of Stripe. Built with simulated
  answers and off until a reader is chosen; a real account and reader have to check it.
  [DES-0040](designs/DES-0040-card-reader-payments.md) waits for the user.
- **Map of the jobs (2026-12-31):** the dispatch board on a Google map (#59, TASK-0410, in
  review), built with simulated answers. Off until a Google account is connected.
  [DES-0041](designs/DES-0041-dispatch-map.md) waits for the user.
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
  2026-12-10. Everything of milestone **M3** is built and in review. Next: the
  checks and the release of **M4**; see the [task board](tasks/README.md).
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
- **Built, not tested (`in-review`, 2026-12-23):** TASK-0046 (Contacts and
  Pipelines modules, their tables, models and the money type), TASK-0047
  (Leads and Activities modules and the import and export tables),
  TASK-0048 (list framework and saved views), TASK-0049 (contacts
  backend), TASK-0050 (pipelines and stages), TASK-0051 (deals backend),
  TASK-0068 (contacts pages), TASK-0069 (pipelines admin pages), TASK-0052
  (timeline backend), TASK-0054 (lead capture), TASK-0055 (board
  backend), TASK-0072 (board page), TASK-0073 (board drag and drop),
  TASK-0057 (quick search), TASK-0070 (deals list and top-bar search),
  TASK-0071 (deal page and forms), TASK-0053 (tasks backend), TASK-0076
  (tasks pages), TASK-0056 (won, lost and reopen, backend), TASK-0074
  (won, lost and reopen dialogs), TASK-0075 (timeline, notes and call
  logs), TASK-0058 (attribution, channel rules and service areas),
  TASK-0059 (form capture and spam protection), TASK-0060 (embed script
  and form sources), TASK-0077 (form, rule and area admin pages),
  TASK-0062 (auto-assignment), TASK-0079 (assignment rules page),
  TASK-0067 (new-lead alert), TASK-0061 (duplicates and merge, backend),
  TASK-0078 (merge page), TASK-0066 (CSV export, backend), TASK-0065
  (CSV import, backend), TASK-0081 (import pages and export buttons),
  TASK-0063 (Meta connection and lead webhooks, backend), TASK-0064
  (reading Meta leads, backend) and TASK-0080 (Meta setup and form pages).
- **M2 planned (2026-12-23):** 33 task files, TASK-0085 to TASK-0117, with three
  new plan rows (automation rules page, settings pages, staff alerts).
- **M2 built so far (in review):** TASK-0085 (Communications and Catalogue
  modules with their tables, number sequences and public links), TASK-0086
  (Quotes, Billing and Payments modules with their tables), TASK-0087 (totals
  and tax calculator; amounts shown in the currency), TASK-0088 (gap-free
  document numbers), TASK-0089 (PDF foundation with the brand layout),
  TASK-0090 (public links to documents), TASK-0091 (message templates),
  TASK-0092 (sending emails to customers), TASK-0093 (template pages), TASK-0094 (catalogue backend),
  TASK-0097 (quote builder backend), TASK-0100 (quote builder page), TASK-0098 (sending quotes), TASK-0099
  (quotes list and quote page), TASK-0101 (online acceptance, backend),
  TASK-0102 (the customer's quote page), TASK-0103 (invoices from won deals,
  backend), TASK-0104 (issuing invoices with their PDF, backend), TASK-0105
  (sending, voiding and exporting invoices, backend), TASK-0106 (recording payments,
  backend), TASK-0107 (online payments with Stripe, not yet
  tried with the real Stripe), TASK-0108 (payment receipts), TASK-0109 (the
  customer's invoice and pay page), TASK-0110 (invoice and payment pages),
  TASK-0111 (overdue invoices and reminders), TASK-0112 (automation rules page
  and log), TASK-0113 (commerce settings pages), TASK-0095 (catalogue import and
  bulk prices, backend), TASK-0096 (catalogue pages) and TASK-0114 (staff
  alerts). The tests (TASK-0115) and the
  security review (TASK-0116) are in review. The remaining checks
  (TASK-0160) are in review too. Left of M2: real Stripe and mail (TASK-0161)
  and QA (TASK-0117).
- **M3 planned (2026-12-26):** 19 task files, TASK-0118 to TASK-0136.
- **M3 built so far (in review):** TASK-0118 (Scheduling module and tables),
  TASK-0119 (SMS contract, no provider yet), TASK-0124 (acknowledging leads),
  TASK-0125 (escalating leads nobody contacted), TASK-0126 (follow-up tasks for
  quotes), TASK-0127 (daily agenda), TASK-0128 to TASK-0133 (technicians, free
  times, bookings, calendar, My jobs, booking messages and reminders).
- **M4 planned (2026-12-26):** 12 task files, TASK-0137 to TASK-0148.
- **M4 built so far (in review):** TASK-0137 and TASK-0138 (dashboard), TASK-0139
  (settings pages for repeat leads, channels and task types), TASK-0140 (planned
  steps on the deal page), TASK-0144 (privacy guide). TASK-0145 (release
  preparation) has a draft of the changelog; TASK-0142 (speed) has example data
  and a first round on SQLite, which found and fixed a slow contacts list.
- **Release guide (2026-12-26):** [Release flow](guides/release-flow.md) written
  (TASK-0041, in review); to be tried when staging exists.
- **Pack views (2026-12-26):** the ready-made list view of the mobile-service pack,
  missing until now, is built (TASK-0153, in review).
- **In progress:** TASK-0040 (staging): the automatic deploy is written, the server is not set up yet.
- **Mailbox (2026-12-26):** [DES-0012](designs/DES-0012-mailbox-two-way-email.md)
  (two-way email with Google) approved and built (TASK-0121 to TASK-0123, in
  review). Not tried with a real Google account yet.
- **Two-factor login (user decision 2026-12-26):** required for Owner and Admin
  (TASK-0141, in review).
- **Erasing personal data (2026-12-26):**
  [DES-0013](designs/DES-0013-erase-personal-data.md) approved and built (TASK-0150
  to TASK-0152, in review).
- **Claude in the admin panel (2026-12-28):** an MCP server for every admin setting is
  built (TASK-0154, in review) and extended to the everyday records (TASK-0156, in
  review). New routes need a line for it: [guide](guides/add-an-action-for-claude.md).
- **Phase 2, technicians (2026-12-28):** the job sheet with checklist, photos and
  signature (#60, TASK-0220) and dispatch with vehicles and routes (#59, TASK-0221),
  both in review.
- **Security reviews (2026-12-28):** M0 to M3, the Claude connection and the deploy
  (REV-0021 to REV-0025, tasks in review). One design choice and the
  new deploy key on the server wait for the user.
- **Final security review (2026-12-30):** REV-0030, in review (TASK-0146). Six findings
  fixed. Stripe, Meta, Google and real email wait for real accounts.
- **Phase 1 checks (2026-12-29):** speed, the whole suite on MariaDB and MySQL, and QA
  reviews of M0 to M3 (REV-0026 to REV-0029). M0 and M1: go with follow-ups. M2 and M3
  wait for real Stripe, mail and a Google mailbox (TASK-0161, TASK-0147).
- **Credit notes and refunds (2026-12-28):** built (TASK-0230, TASK-0231, in review);
  [DES-0023](designs/DES-0023-credit-notes-refunds.md) approved.
- **Ad spend (2026-12-29):** entered by hand or imported, with the cost per lead and the
  return in the source report (TASK-0280, in review). [DES-0024](designs/DES-0024-reports-exports-email.md)
  waits for the user.
- **Stock levels and promotions (2026-12-29):** built (TASK-0270, TASK-0271, in review);
  [DES-0027](designs/DES-0027-stock-levels-promotions.md) approved.
- **Company accounts (2026-12-29):** companies with vehicles, payment terms and a credit
  limit (#23, TASK-0260, TASK-0261, in review);
  [DES-0026](designs/DES-0026-company-accounts-assets-credit-terms.md) waits for the user.
- **Postponed by the user (2026-12-29), not tested:** a mail provider, copies of the
  backups off the server, Stripe and Gmail until the copy of the first client (TASK-0148);
  the phone test (TASK-0220) and the review link (TASK-0251) until later.
- **Service reminders (2026-12-29):** an email and a task before and after the next service
  of a vehicle is due (#33, TASK-0291, TASK-0292, in review);
  [DES-0028](designs/DES-0028-service-reminders.md) waits for the user.
- **Technician on the way (2026-12-29):** an email to the customer when the technician sets
  off (#32, TASK-0300, in review); the SMS came with TASK-0343.
  [DES-0029](designs/DES-0029-technician-on-the-way.md) waits for the user.
- **Product finder (2026-12-30):** visitors of the website look for products above a form,
  and the lead says which they want (#3, TASK-0320, in review).
  [DES-0032](designs/DES-0032-product-finder-leads.md) waits for the user; the client's own
  website needs access to it.
- **Customer portal (2026-12-30):** customers sign in with a link by email and see their
  quotes, invoices and bookings (#69, TASK-0310, TASK-0311, in review); it needs a working
  mail server. Contacts with the same address share one account (user decision 2026-12-30).
  [DES-0031](designs/DES-0031-customer-portal.md) approved.
- **User decisions pending:** [DES-0014](designs/DES-0014-claude-admin-mcp-server.md)
  with the packages `laravel/mcp` and `laravel/passport`
- **Open blockers:** none
- **Client decisions pending:** invoice trigger and auto mode (defaulted in
  settings: deal won, draft), PayPal needed, SOW changes C1-C6.
- **Server extensions:** `composer.json` requires `ext-bcmath` and `ext-intl`
  (approved 2026-12-11); every install server needs both.
- **Next step:** the other `todo` tasks; `project-manager` turns the review follow-ups into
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

Laravel 13 · PHP 8.3+ · Fortify auth (2FA, passkeys) · Inertia v3 · React 19 ·
TypeScript · Tailwind CSS v4 · shadcn/ui · Wayfinder · Pest 5 · Larastan
level 7 · Pint · vite-plus. Binding coding rules live in `AGENTS.md` (and
`.ai/rules/` once it exists).

## Agent team

Defined in `.claude/agents/`: `project-manager`, `software-architect`,
`database-engineer`, `backend-developer`, `frontend-developer`, `tester`,
`qa-lead`, `security-analyst`, `devops-engineer`. Who writes which
document is listed in [RULES.md §6](RULES.md#6-who-writes-what).
