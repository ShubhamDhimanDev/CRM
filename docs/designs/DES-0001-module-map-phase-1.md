---
id: DES-0001
title: Module map and Phase 1 module contents
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-10
updated: 2026-12-26
related:
    [
        TASK-0001,
        TASK-0016,
        REQ-0001,
        PLAN-0001,
        ADR-0003,
        ADR-0004,
        ADR-0005,
        ADR-0006,
        ADR-0009,
        REV-0010,
        REV-0011,
    ]
amended_by:
    [DES-0009, TASK-0016, REV-0011, REV-0010, TASK-0032, TASK-0137, DES-0035]
superseded_by:
tags: [modules, architecture, boundaries, phase-1]
---

# DES-0001: Module map and Phase 1 module contents

> **Amended 2026-12-30 by [DES-0035](DES-0035-accounting-sync-xero.md):** new optional module
> Accounting (`accounting`), which depends hard on Platform, Notifications, Contacts, Billing
> and Payments. It holds the accounting contract that was planned in Billing.

> **Amended 2026-12-11 by [DES-0009](DES-0009-money-tax-catalogue-quotes-numbering.md):**
> Platform's public surface gains `Data\Money`, `Data\Currency`,
> `Data\Casts\AsMoney`, `Contracts\Concerns\MoneyRules`,
> `Contracts\MoneyFormatter` and the number-sequence, document and
> public-link registries, all inside existing public folders.

> **Amended 2026-12-14 by [TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md)
> (user decision 2026-12-14; details in
> [DES-0002, amendment 2026-12-14](DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering)):**
> D11 changes: Catalogue keeps the money/tax calculator, but tax rates and
> the tax and payment-terms settings belong to Platform (`platform.tax`,
> `platform.payment_terms`); Catalogue no longer owns tax rates or offers a
> "tax rates" query. Platform's public surface gains
> `Data\Settings\TaxSettings`, `Data\Settings\PaymentTermsSettings`,
> `Enums\TaxRounding` and `Contracts\GuardsSettingsChanges`, inside existing
> public folders. The dependency matrix is unchanged: Pipelines, Catalogue,
> Quotes and Billing already depend on Platform (H).

> **Amended 2026-12-17 by [REV-0011](../reviews/REV-0011-task-0037-automation-rule-registry.md)
> (finding 2):** new hard edge `automation -> notifications`, so Automation
> registers and sends its own `automation.rule_failed` alert; Automation
> moves one layer above Notifications. Details:
> [Amendment 2026-12-17: Automation sends its own failure alert](#amendment-2026-12-17-automation-sends-its-own-failure-alert).

> **Amended 2026-12-17 by [REV-0010](../reviews/REV-0010-task-0033-notifications-backend.md)
> (finding 7):** a recorded exception to the `/<key>/...` URL rule for a
> module's personal settings page (`/settings/<key>`), and the final
> Notifications route names. Details:
> [Amendment 2026-12-17: Personal settings pages and route names](#amendment-2026-12-17-personal-settings-pages-and-route-names).

> **Amended 2026-12-30 by [DES-0031](DES-0031-customer-portal.md) (customer portal):** a new
> optional module `portal` depends on `platform`, `notifications` and `contacts` (H) and on
> `quotes`, `scheduling` and `billing` (G). Nothing depends on it.

> **Amended 2026-12-26 by [TASK-0137](../tasks/TASK-0137-sales-dashboard-backend.md)
> (Reporting built):** `reporting` depends on `platform`, `automation`,
> `pipelines` and `leads` (H), and on nothing else: won revenue is the value of
> won deals, so it reads no invoices. Platform's public surface gains
> `Contracts\DashboardRegistry` and `Data\DashboardSection`; the dashboard page
> belongs to Platform and any module can add a section.

> **Amended 2026-12-21 by [TASK-0032](../tasks/TASK-0032-webhook-pipeline-outbound-http.md)
> (user decision 2026-12-21):** Integrations is optional, not core; D12 below.

## Context & goals

Refines the initial module map in
[ADR-0005 section 6](../decisions/ADR-0005-module-structure-app-modules.md)
into the map every Phase 1 task follows
([PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md), plan row #1;
[TASK-0001](../tasks/TASK-0001-design-module-map-phase-1.md)). It fixes, for
each Phase 1 module: its key, what it owns, its public surface, whether it
can be switched off, which modules it may depend on, which
[REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md) capabilities
and plan rows it delivers, and which events it publishes and consumes. It
also fixes the architecture-test rules that TASK-0013 implements.

Out of scope here: schemas, class-by-class APIs and UI. Those belong to the
later designs listed in [Deferred to later designs](#deferred-to-later-designs).

## Decisions made in this design

| #   | Decision                                                                                                                                                                                                                                                                                                                                                                         | Why                                                                                                                    |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| D1  | **All 15 modules of ADR-0005 exist in Phase 1**, with the same names. Keys are the lower-case module name.                                                                                                                                                                                                                                                                       | Every one of them owns at least one Phase 1 capability; no new modules needed.                                         |
| D2  | **Leads owns intake, Pipelines owns the worked record.** Leads owns sources, forms, attribution, spam protection, assignment rules, service areas and imports. Anything with a pipeline stage (the deal: owner, team, stage, value, won/lost) belongs to Pipelines. Leads creates and reassigns deals only through Pipelines Actions.                                            | Keeps stage changes and won/lost in one module without cross-module writes, and holds whatever TASK-0007 decides (D3). |
| D3  | **Recommended for TASK-0007:** no separate lead table in Phase 1. A captured lead is a deal in the first open stage of its pipeline (the SOW board starts with "New Lead"). The UI may label early-stage deals "leads". If TASK-0007 decides on a separate pre-pipeline lead entity instead, it lives in Leads and conversion calls a Pipelines Action; the map does not change. | One record, one board, one visibility rule; matches the SOW.                                                           |
| D4  | **Automation and Notifications are engines, not owners of business behaviour.** Modules register their own triggers, conditions and actions (Automation) and notification types (Notifications) and send through them. A capability is owned by the module whose domain it is about.                                                                                             | Keeps both engines at the bottom of the dependency graph, so no cycles.                                                |
| D5  | **Cross-module "write-backs" go through contracts the lower module owns**, never through the higher module writing tables: contact merge (`ContactMergeParticipant`), list columns/filters and record-page panels (Platform registries), timeline entries (Activities Action), customer messages (Communications Action), merge fields (Communications registry).                | Enforces "no cross-module table writes" (ADR-0005 section 5) for the flows that cross every module.                    |
| D6  | **Three kinds of dependency:** **H** hard (calls Actions/Queries/uses Models; the target must stay enabled), **G** guarded (uses the target only after checking it is enabled), **E** event (listens to its events). The whole graph, all three kinds together, is acyclic.                                                                                                      | Module switch-off (ADR-0009 section 5) can then block only on H edges.                                                 |
| D7  | **A core module never has an H edge to an optional module.** Integrations reaches optional modules only through G edges: an adapter for an optional module's contract (for example `PaymentGateway`) is active only while that module is enabled.                                                                                                                                | Optional modules can then be switched off without breaking the core.                                                   |
| D8  | **Each module declares itself in one definition class** at its root, `App\Modules\<Name>\<Name>Module` (key, label, core flag, H/G/E dependencies), implementing a Platform contract. The module registry (TASK-0002) and the architecture tests read the same class.                                                                                                            | One source of truth for enablement and boundary tests.                                                                 |
| D9  | **`Data/` is part of a module's public surface** (read-only DTOs passed to its Actions, for example `LeadSubmission`). This adds one folder to the ADR-0005 layout.                                                                                                                                                                                                              | Actions take typed input across module boundaries instead of arrays or other modules' models.                          |
| D10 | **Shared infrastructure goes to Platform:** settings, module/navigation/list/panel registries, roles and teams, audit, custom fields, tags, saved views, numbering sequences, PDF rendering, CSV export and import frameworks, invitations, PWA.                                                                                                                                 | These are used by several modules; one owner avoids duplicates.                                                        |
| D11 | **Tax rates and the money/tax calculator belong to Catalogue**, which Quotes and Billing depend on.                                                                                                                                                                                                                                                                              | Catalogue items carry tax rates; it is the lowest commerce module.                                                     |
| D12 | **Integrations is optional**, on by default (user decision 2026-12-21, replacing "core"). No module may have an H edge to it. While it is off: its pages answer 404, adapters report themselves unavailable, and inbound webhooks are still verified and answered with 200, but stored as `ignored` until someone replays them.                                                  | A client without outside services gets a shorter menu; providers give up on an address that keeps refusing.            |

## Domain model

Main cross-module references (concept level; tables are designed in the
later DES documents).

```mermaid
erDiagram
    USER ||--o{ DEAL : "owns (owner_id)"
    TEAM ||--o{ DEAL : "scopes (team_id)"
    CONTACT ||--o{ DEAL : has
    DEAL ||--o| LEAD_ATTRIBUTION : "captured with (Leads)"
    PIPELINE ||--o{ STAGE : has
    STAGE ||--o{ DEAL : holds
    DEAL ||--o{ ACTIVITY : "timeline (Activities)"
    DEAL ||--o{ TASK : "follow-ups (Activities)"
    DEAL ||--o{ QUOTE : "quoted (Quotes)"
    QUOTE ||--o{ QUOTE_LINE : has
    CATALOGUE_ITEM ||--o{ QUOTE_LINE : "priced from"
    DEAL ||--o{ INVOICE : "billed (Billing)"
    INVOICE ||--o{ PAYMENT : "paid by (Payments)"
    DEAL ||--o{ BOOKING : "scheduled (Scheduling)"
    CONTACT ||--o{ MESSAGE : "emails (Communications)"
```

Scoped records (deal, task, quote, invoice, booking) carry `owner_id` and
`team_id`, copied from the deal at creation, so `visibleTo()` (ADR-0009)
works without joins. TASK-0007/0008/0009/0011 confirm this per table.

## Database schema

None in this design. Each module's schema is designed in its own DES (see
[Deferred to later designs](#deferred-to-later-designs)); `database-engineer`
writes those sections.

## Application structure

### Module catalogue (Phase 1)

"Core" modules cannot be switched off; "optional" modules can, in the admin
panel (ADR-0006, ADR-0009). The key is used in permission names
(`<key>.<resource>.<ability>[.<scope>]`), the `module:<key>` route
middleware, route names (`<key>.<resource>.<action>`), the page folder
`resources/js/pages/<key>/` and the component folder
`resources/js/components/<key>/`.

| Module         | Key              | Core / optional | Owns (Phase 1)                                                                                                                                                                                                                                                                                                                                                                                                                      | Phase 2-3 additions (not built now)                                                                                          |
| -------------- | ---------------- | --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Platform       | `platform`       | core            | Settings and branding; module, navigation, list (columns/filters), record-panel and settings-section registries; admin panel shell; roles, permission registry, teams tree, record visibility; users and invitations; audit log; custom fields; tags; saved views; numbering sequences; PDF rendering with view-key overrides; CSV export and import frameworks; packs and `crm:install`/`crm:upgrade`; version store; PWA manifest | Customer portal (#69), AI assistant (#70)                                                                                    |
| Automation     | `automation`     | core            | Rule registry (triggers, conditions, actions), rules as data, run log, timed/delayed actions, scheduler integration, install-timezone and DST helper, idempotency keys                                                                                                                                                                                                                                                              | Lifecycle reminder rules (#33)                                                                                               |
| Notifications  | `notifications`  | core            | Notification type registry, channels (in-app database, mail, web push; SMS later), per-user preferences, notification centre                                                                                                                                                                                                                                                                                                        | Hot-lead SMS/email alerts (#25)                                                                                              |
| Contacts       | `contacts`       | core            | Contacts (people), normalised email and E.164 phone, duplicate matching, merge, contact search                                                                                                                                                                                                                                                                                                                                      | Company accounts, configurable assets, payment terms (#23)                                                                   |
| Activities     | `activities`     | core            | Timeline entries (polymorphic subject + contact), notes, manual call logs, tasks (types, due, owner), "My tasks", daily agenda email                                                                                                                                                                                                                                                                                                | Click-to-call logging (#12)                                                                                                  |
| Catalogue      | `catalogue`      | optional        | Products and services with custom attributes, cost and sell price, tax rates, money and tax calculator, item CSV import, bulk price update                                                                                                                                                                                                                                                                                          | Stock (#39), promotions (#40)                                                                                                |
| Communications | `communications` | core            | Message templates (email, SMS) and merge-field registry, outbound customer messages with channel selection (SMS when an adapter exists, else email), SMS channel contract and delivery log, mailbox connections per user, inbound email sync and matching, composer                                                                                                                                                                 | WhatsApp inbox (#11), sequences (#54), tracking and unsubscribe (#55), review request (#57), win-back (#36), campaigns (#56) |
| Pipelines      | `pipelines`      | core            | Pipelines, stages (types open/won/lost, required fields), deals (owner, team, contact, stage, value, first-contacted time), lost reasons, Kanban board, stage moves, won/lost/reopen, deal search and list                                                                                                                                                                                                                          | Ad-conversion trigger contract for #10                                                                                       |
| Leads          | `leads`          | core            | Lead sources (form, ad platform, manual, import), form definitions and field mapping, public capture endpoint and embed script, spam protection, attribution and channel rules, service areas and zones, assignment rules, response-time escalation, lead CSV import                                                                                                                                                                | Product-finder and abandoned-form capture (#3, #4), scoring (#18), missed-call leads (#13)                                   |
| Quotes         | `quotes`         | optional        | Quotes and lines, discounts and totals, quote numbering use, quote PDF, sending, signed acceptance link, supersede, quote follow-up rule contributions                                                                                                                                                                                                                                                                              | -                                                                                                                            |
| Scheduling     | `scheduling`     | optional        | Bookable technician resources, booking windows and business hours, bookings from deals, calendar, cancel/reschedule, job completed, booking confirmations and reminders                                                                                                                                                                                                                                                             | Dispatch and route map (#59), field mobile view (#60), "on the way" SMS (#32)                                                |
| Billing        | `billing`        | optional        | Invoices and lines, invoice trigger (deal won / job completed), tax invoice content, invoice PDF, send/resend/download, viewed tracking, status machine, void, overdue detection and reminders, receipt email                                                                                                                                                                                                                       | Credit notes (#50), accounting sync contract (#51)                                                                           |
| Payments       | `payments`       | optional        | `PaymentGateway` contract and gateway registry, hosted checkout start (full or partial), payments (online and manual)                                                                                                                                                                                                                                                                                                               | Card reader (#47), refunds (#50)                                                                                             |
| Reporting      | `reporting`      | optional        | Dashboard query classes and the sales dashboard                                                                                                                                                                                                                                                                                                                                                                                     | Source/ROI reports (#62), report export and schedules (#63)                                                                  |
| Integrations   | `integrations`   | optional        | Connections with encrypted credentials and status, OAuth flows, inbound webhook pipeline (verify, store raw, acknowledge, queue, idempotency), outbound HTTP conventions, adapters: Meta lead ads, Stripe, PayPal (if built), Google Workspace mailbox, captcha verifiers                                                                                                                                                           | SMS, WhatsApp, telephony, accounting, ad-conversion adapters                                                                 |

Extensions ([ADR-0006](../decisions/ADR-0006-customisation-and-extensibility.md))
are optional modules with key `ext-<client-slug>` and may depend on any
module's public surface (H), never the other way round.

### Public surface per module

Public = `Actions`, `Contracts`, `Data`, `Enums`, `Events`, `Queries`, plus
read-only use of `Models` (ADR-0005 section 5, D9). Names are indicative;
each module's DES fixes the final list.

| Module         | Key Actions                                                                                     | Contracts / registries offered to others                                                                                                                             | Queries                              |
| -------------- | ----------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------ |
| Platform       | `RecordAudit`, `NextNumber`, `RenderDocument`, `QueueListExport`, `StartImport`                 | `ModuleDefinition`, settings reader, permission/navigation/list/panel/settings-section registries, `HasVisibility` contract + trait, exporter and importer contracts | settings, visible team ids           |
| Automation     | `RunRule` (internal), `ScheduleTimedAction`                                                     | Trigger, condition and action registry                                                                                                                               | rule run log                         |
| Notifications  | `NotifyUsers`                                                                                   | Notification type registry, channel contract                                                                                                                         | unread counts                        |
| Contacts       | `FindOrCreateContact`, `UpdateContact`, `MergeContacts`                                         | `ContactMergeParticipant`                                                                                                                                            | contact search, duplicate candidates |
| Activities     | `RecordTimelineEntry`, `CreateTask`, `CompleteTask`, `CloseOpenTasksFor`                        | Timeline entry type registry                                                                                                                                         | timeline, my tasks                   |
| Catalogue      | `CalculateTotals` (money/tax), item import                                                      | -                                                                                                                                                                    | item search, tax rates               |
| Communications | `SendCustomerMessage`, `SendUserEmail`                                                          | Merge-field provider registry, `MessageChannel` (SMS), `MailboxProvider`                                                                                             | template lookup                      |
| Pipelines      | `CreateDeal`, `MoveDealToStage`, `ChangeDealOwner`, `MarkDealWon`, `MarkDealLost`, `ReopenDeal` | -                                                                                                                                                                    | deal list/search, board columns      |
| Leads          | `CaptureLead` (forms, ad platforms, manual, import), `AssignLead`                               | `AdLeadSource`, `CaptchaVerifier`                                                                                                                                    | service-area lookup, attribution     |
| Quotes         | `CreateQuote`, `SendQuote`, `AcceptQuote`                                                       | -                                                                                                                                                                    | accepted quote for a deal            |
| Scheduling     | `CreateBooking`, `RescheduleBooking`, `CancelBooking`, `CompleteJob`                            | -                                                                                                                                                                    | calendar, free windows               |
| Billing        | `CreateInvoiceFromQuote`, `IssueInvoice`, `SendInvoice`, `RecordInvoicePayment`, `VoidInvoice`  | `InvoicePaymentOptions`                                                                                                                                              | invoice balance                      |
| Payments       | `StartCheckout`, `RecordPayment`                                                                | `PaymentGateway`                                                                                                                                                     | payments for an invoice              |
| Reporting      | -                                                                                               | -                                                                                                                                                                    | dashboard metrics                    |
| Integrations   | `ConnectProvider`, `DisconnectProvider`                                                         | Webhook handler contract (for its own adapters)                                                                                                                      | connection status                    |

### Allowed dependencies

Row module may depend on column module. **H** hard, **G** guarded, **E**
event only (D6). Empty = forbidden. Platform's own dependency is only the
shared kernel (`App\Models\User`, Fortify actions, `App\Concerns`).

| depends on ->      | platform | automation | notifications | contacts | activities | catalogue | communications | pipelines | leads | quotes | scheduling | billing | payments | reporting | integrations |
| ------------------ | -------- | ---------- | ------------- | -------- | ---------- | --------- | -------------- | --------- | ----- | ------ | ---------- | ------- | -------- | --------- | ------------ |
| **platform**       | -        |            |               |          |            |           |                |           |       |        |            |         |          |           |              |
| **automation**     | H        | -          |               |          |            |           |                |           |       |        |            |         |          |           |              |
| **notifications**  | H        |            | -             |          |            |           |                |           |       |        |            |         |          |           |              |
| **contacts**       | H        |            |               | -        |            |           |                |           |       |        |            |         |          |           |              |
| **activities**     | H        | H          | H             | H        | -          |           |                |           |       |        |            |         |          |           |              |
| **catalogue**      | H        |            |               |          |            | -         |                |           |       |        |            |         |          |           |              |
| **communications** | H        | H          | H             | H        | H          |           | -              |           |       |        |            |         |          |           |              |
| **pipelines**      | H        | H          | H             | H        | H, E       |           |                | -         |       |        |            |         |          |           |              |
| **leads**          | H        | H          | H             | H        | H          |           | H              | H, E      | -     |        |            |         |          |           |              |
| **quotes**         | H        | H          | H             | H        | H          | H         | H              | H, E      |       | -      |            |         |          |           |              |
| **scheduling**     | H        | H          | H             | H        | H          |           | H              | H, E      | H     |        | -          |         |          |           |              |
| **billing**        | H        | H          | H             | H        | H          | H         | H              | H, E      |       | H      | E          | -       |          |           |              |
| **payments**       | H        | H          | H             | H        | H          |           |                |           |       |        |            | H       | -        |           |              |
| **reporting**      | H        |            |               | H        | H          |           |                | H         | H     | G      | G          | G       | G        | -         |              |
| **integrations**   | H        |            | H             |          |            |           | H              |           | H     |        |            |         | G        |           | -            |

Layers (every edge points down, so the graph is acyclic):

```mermaid
flowchart TB
  L9[integrations] --> L8[reporting]
  L8 --> L7[payments]
  L7 --> L6[billing]
  L6 --> L5[scheduling]
  L5 --> L4["leads · quotes"]
  L4 --> L3[pipelines]
  L3 --> L2[communications]
  L2 --> L1b[activities]
  L1b --> L1["automation · notifications · contacts · catalogue"]
  L1 --> L0[platform]
  L0 --> K[shared kernel: User, Fortify, Concerns]
```

The diagram shows layers, not every edge; the matrix is authoritative. A
module may only depend on modules in lower layers. Core modules have no H
edge to optional ones (D7): Leads, Pipelines, Communications and the other
core modules only depend on core modules; Integrations reaches Payments only
as G, and no module has an H edge to Integrations (D12).

### Cross-module flow rules

| Concern                              | Rule                                                                                                                                                                 |
| ------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Timeline entries                     | The module where the thing happened calls Activities `RecordTimelineEntry` (stage change, capture, email, quote sent, invoice paid, booking).                        |
| Staff alerts                         | The producing module defines its notification classes, registers the type with Notifications, and sends with `NotifyUsers`.                                          |
| Customer messages                    | The producing module calls Communications `SendCustomerMessage(template key, contact, merge context)`; it registers merge-field providers for its own records.       |
| Automation                           | Producers register triggers (their events), conditions and actions (their Actions) in the Automation registry; packs seed rules; Automation never imports producers. |
| Contact merge                        | Contacts calls every registered `ContactMergeParticipant` inside the merge transaction; each module re-points its own rows.                                          |
| List columns, filters, record panels | Contributed through Platform registries (for example Leads adds attribution filters and an "Attribution" panel to the deal list and page).                           |
| First response time                  | Activities publishes `ActivityLogged`; Pipelines sets the deal's first-contacted time; Leads reads it for escalation.                                                |
| Payment to invoice                   | Payments calls Billing `RecordInvoicePayment`; Billing updates status and sends the receipt (A2). Billing shows pay options through `InvoicePaymentOptions`.         |
| Inbound provider traffic             | Integrations verifies and queues it, then its adapter calls the consumer's Action (`CaptureLead`, `RecordPayment`, mailbox sync).                                    |
| Exports and imports                  | Platform frameworks (queued, audited, visibility-scoped); modules register exporters/importers for their lists.                                                      |

### Events (Phase 1)

All events: IDs only in the payload, dispatched after commit
(ADR-0003 seam 3, ADR-0004). Listeners are queued unless they must run in the
same transaction.

| Module         | Publishes                                                                                                           | Consumes (own module's listeners)                                       |
| -------------- | ------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------- |
| Platform       | `ModuleEnabled`, `ModuleDisabled`, `UserInvited`, `InvitationAccepted`, `TeamMembershipChanged`                     | -                                                                       |
| Automation     | `AutomationRuleFailed`                                                                                              | Events registered as triggers (generic listener; no compile dependency) |
| Notifications  | -                                                                                                                   | -                                                                       |
| Contacts       | `ContactCreated`, `ContactUpdated`, `ContactsMerged`                                                                | -                                                                       |
| Activities     | `ActivityLogged`, `TaskCreated`, `TaskCompleted`                                                                    | -                                                                       |
| Catalogue      | `CatalogueItemsRepriced`                                                                                            | -                                                                       |
| Communications | `CustomerMessageSent`, `InboundEmailReceived`, `MailboxDisconnected`                                                | -                                                                       |
| Pipelines      | `DealCreated`, `DealStageChanged`, `DealOwnerChanged`, `DealWon`, `DealLost`, `DealReopened`                        | `ActivityLogged` (first-contacted time)                                 |
| Leads          | `LeadCaptured`, `LeadImportCompleted`                                                                               | `LeadCaptured` (alert, acknowledgement), `DealStageChanged`             |
| Quotes         | `QuoteSent`, `QuoteAccepted`, `QuoteSuperseded`                                                                     | `DealWon`, `DealLost` (stop follow-ups)                                 |
| Scheduling     | `BookingCreated`, `BookingRescheduled`, `BookingCancelled`, `JobCompleted`                                          | `DealLost` (cancel pending reminders)                                   |
| Billing        | `InvoiceCreated`, `InvoiceIssued`, `InvoiceSent`, `InvoiceViewed`, `InvoicePaid`, `InvoiceOverdue`, `InvoiceVoided` | `DealWon`, `JobCompleted` (invoice trigger setting)                     |
| Payments       | `PaymentRecorded`, `PaymentFailed`                                                                                  | -                                                                       |
| Reporting      | -                                                                                                                   | -                                                                       |
| Integrations   | `ConnectionStatusChanged`                                                                                           | -                                                                       |

### Capability ownership (REQ-0001 Phase 1)

Every Phase 1 capability has exactly one owning module (accountable for it);
contributors provide pieces through their public surface. This table is
authoritative where it differs from REQ-0001's indicative "Module" column
(differences are marked with \*).

| #   | Capability                               | Owner          | Contributors                                         | Plan rows          |
| --- | ---------------------------------------- | -------------- | ---------------------------------------------------- | ------------------ |
| 1   | Primary website form capture             | Leads          | Integrations (captcha), Pipelines, Contacts          | 56, 57             |
| 2   | Further forms with field mapping         | Leads          | -                                                    | 56, 57             |
| 5   | Attribution and channel rules            | Leads          | Platform (list filters)                              | 55, 56, 57         |
| 6   | Service-area check, out-of-area flag     | Leads\*        | -                                                    | 55, 57             |
| 7   | Spam protection                          | Leads          | Integrations (captcha verifier)                      | 56                 |
| 8   | Ad-platform lead ingestion (Meta)        | Integrations   | Leads (`CaptureLead`, form mapping)                  | 27, 62, 63         |
| 9   | Campaign/ad attribution                  | Leads          | Integrations                                         | 55, 62             |
| 14  | Manual entry and CSV import              | Leads\*        | Platform (import framework), Contacts, Pipelines     | 42, 43, 64, 65     |
| 16  | Duplicate detection and merge            | Contacts\*     | Leads (match on capture), all merge participants     | 40, 58, 59         |
| 17  | Auto-assignment rules                    | Leads          | Pipelines (`ChangeDealOwner`), Platform (teams)      | 60, 61             |
| 19  | Activity timeline                        | Activities     | every producing module                               | 50, 51             |
| 20  | Tags, custom fields, saved views         | Platform\*     | Pipelines, Contacts (lists), Platform UI kit         | 25, 26, 35, 54     |
| 21  | Pipelines and Kanban                     | Pipelines      | Activities, Platform (audit)                         | 42, 43, 44, 46, 47 |
| 22  | Editable stages                          | Pipelines      | -                                                    | 44, 45             |
| 24  | New-lead alert (in-app, email, push)     | Notifications  | Leads (sends on `LeadCaptured`)                      | 28, 29, 31, 66     |
| 26  | Response-time escalation                 | Leads\*        | Automation (timed check), Notifications, Activities  | 96                 |
| 27  | Notification centre and preferences      | Notifications  | -                                                    | 28, 29             |
| 28  | Tasks                                    | Activities     | -                                                    | 52, 53             |
| 29  | Quote follow-up tasks                    | Quotes\*       | Automation, Activities (`CreateTask`)                | 97                 |
| 30  | Daily agenda email                       | Activities     | Automation (schedule), Notifications                 | 98                 |
| 31  | Booking confirmation and reminders       | Scheduling     | Communications, Automation                           | 91, 101, 118       |
| 34  | Mark won                                 | Pipelines      | Activities (`CloseOpenTasksFor`), Notifications      | 48, 49             |
| 35  | Mandatory lost reason                    | Pipelines      | -                                                    | 48, 49             |
| 37  | Reopen lost deal                         | Pipelines      | -                                                    | 48, 49             |
| 38  | Catalogue, CSV import, bulk price update | Catalogue      | Platform (import framework, custom fields)           | 73, 74, 75         |
| 41  | Quote builder, PDF, email                | Quotes         | Catalogue, Platform (numbering, PDF), Communications | 75, 76, 77, 78     |
| 42  | Online quote acceptance                  | Quotes         | Pipelines, Notifications                             | 79, 80             |
| 43  | Automatic invoice on trigger             | Billing        | Quotes, Pipelines, Scheduling (event)                | 81                 |
| 44  | Tax invoice content and numbering        | Billing        | Platform (settings, numbering, PDF), Catalogue       | 75, 76, 81         |
| 45  | Send/resend/download/print invoice       | Billing        | Communications                                       | 82, 84, 85         |
| 46  | Online card payment                      | Payments       | Integrations (Stripe adapter), Billing               | 83, 84             |
| 48  | Invoice/payment status tracking          | Billing        | Payments                                             | 82, 85             |
| 49  | Overdue reminders                        | Billing\*      | Automation, Communications, Notifications            | 86                 |
| 52  | Two-way email (Google Workspace)         | Communications | Integrations (mailbox adapter, OAuth), Activities    | 92, 94             |
| 53  | Template library with merge fields       | Communications | modules registering merge fields; packs              | 71, 72             |
| 58  | Booking calendar                         | Scheduling     | Pipelines (stage move)                               | 99, 100            |
| 61  | Sales dashboard                          | Reporting      | Pipelines, Leads, Activities, Billing (G)            | 105, 106           |
| 64  | Roles and permissions with own/team/all  | Platform       | every module (permission registry)                   | 14, 15, 16, 21, 22 |
| 65  | Audit log                                | Platform       | every module (`RecordAudit`)                         | 17, 23             |
| 66  | Two-factor login (verify)                | Platform       | shared kernel (Fortify)                              | 107                |
| 67  | Installable web app (PWA)                | Platform       | Notifications (web push)                             | 20, 30, 31         |
| A1  | CSV export of visible leads and contacts | Platform\*     | Pipelines, Contacts (exporters)                      | 64, 65             |
| A2  | Receipt email on recorded payment        | Billing        | Payments, Communications                             | 117                |
| A3  | Invitation-only users                    | Platform       | shared kernel (Fortify)                              | 18, 22, 119        |
| A4  | PayPal adapter (if needed)               | Integrations\* | Payments (`PaymentGateway`)                          | 116                |

41 SOW features + A1-A4 = 45 rows, each with one owner. Customer
acknowledgement on a new lead (plan row 95; REQ-0001 matrix row "New lead")
is delivered by Leads with Communications.

\* Differences from REQ-0001's indicative column, all following D2, D4 and
D10: #6 (was Leads / Scheduling), #14 (Leads / Contacts), #16 (Contacts /
Leads), #20 (Platform / Leads), #26 (Automation / Notifications), #29
(Automation), #49 (Billing / Automation), A1 (Leads / Contacts), A4
(Payments; the adapter code lives in Integrations).

### Plan rows by module (Phase 1)

| Module         | Plan rows                                                                      |
| -------------- | ------------------------------------------------------------------------------ |
| Platform       | 11-26, 30, 64 (export/import frameworks), 75 (numbering), 76, 107, 119         |
| Automation     | 32                                                                             |
| Notifications  | 28, 29, 31                                                                     |
| Contacts       | 40, 41, 58, 59                                                                 |
| Activities     | 50, 51, 52, 53, 98                                                             |
| Catalogue      | 73, 74, 75 (money/tax)                                                         |
| Communications | 71, 72, 91, 92 (sync), 94                                                      |
| Pipelines      | 42 (deal), 43, 44, 45, 46, 47, 48, 49, 54 (deal search)                        |
| Leads          | 42 (manual capture), 55, 56, 57, 60, 61, 64 (import), 65, 66, 95, 96           |
| Quotes         | 77, 78, 79, 80, 97                                                             |
| Scheduling     | 99, 100, 101                                                                   |
| Billing        | 81, 82, 84, 85, 86, 117                                                        |
| Payments       | 83 (contract, checkout, manual payment)                                        |
| Reporting      | 105, 106                                                                       |
| Integrations   | 27, 62, 63, 83 (Stripe adapter), 92 (Gmail adapter), 116, 118                  |
| Design gates   | 1-9 (see [Deferred to later designs](#deferred-to-later-designs))              |
| Not a module   | 10, 33, 34, 35 (shared UI kit), 36-38, 39, 67-70, 87-90, 102-104, 108-115, 120 |

Shared frontend pieces (data table, filters, saved-view bar, form fields)
live in `resources/js/components/` outside module folders (row 35).

### Folder layout (refines ADR-0005 section 1)

```
app/Modules/<Name>/
├── <Name>Module.php        Module definition (D8): key, label, core flag, dependencies
├── Actions/  Contracts/  Data/  Enums/  Events/  Queries/  Models/      public
├── Http/  Policies/  Listeners/  Jobs/  Notifications/  Database/  Providers/   internal
└── routes/web.php

resources/js/pages/<key>/<page>.tsx          signed-in pages
resources/js/pages/<key>/admin/<page>.tsx    admin-panel pages (layout by name, TASK-0002)
resources/js/pages/<key>/public/<page>.tsx   customer pages via signed links (quote, invoice, pay)
resources/js/components/<key>/               module components
resources/js/types/<key>.ts                  module types
tests/Feature/Modules/<Name>/  tests/Unit/Modules/<Name>/
tests/Unit/Architecture/                     boundary tests
```

URL prefixes follow the key: `/<key>/...` for signed-in pages,
`/admin/<key>/...` for admin pages, `/p/<key>/...` for signed public pages
(final paths in TASK-0002 and the module designs).

## Request / data flow

Lead-to-cash across modules (Phase 1 happy path):

```mermaid
sequenceDiagram
  participant W as Website / Meta
  participant I as Integrations
  participant L as Leads
  participant C as Contacts
  participant P as Pipelines
  participant A as Activities
  participant N as Notifications
  participant Q as Quotes
  participant B as Billing
  participant Y as Payments
  W->>I: webhook (Meta) or W->>L: form post
  I->>L: CaptureLead(LeadSubmission)
  L->>C: FindOrCreateContact
  L->>P: CreateDeal (owner/team from assignment rules)
  L-->>L: LeadCaptured
  L->>N: NotifyUsers(new lead)
  L->>A: RecordTimelineEntry
  Q->>P: MoveDealToStage (quote sent / accepted)
  P-->>B: DealWon (event)
  B->>Q: accepted quote lines
  B->>B: CreateInvoiceFromQuote, SendInvoice
  Y->>B: RecordInvoicePayment
  B-->>B: InvoicePaid, receipt email (A2)
```

## Authorization & tenancy

- No tenancy ([ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md)).
- Permission names use the module key:
  `<key>.<resource>.<ability>[.own|.team|.all]`
  ([ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md)).
  Each module registers its permissions from its provider. Indicative
  resources (final lists in TASK-0003 and each module DES):

| Key              | Resources (scoped ones marked s)                                                         |
| ---------------- | ---------------------------------------------------------------------------------------- |
| `platform`       | settings, module, role, user, team, audit, custom_field, tag, export                     |
| `contacts`       | contact (s; plus `merge`)                                                                |
| `activities`     | note, call, task (s)                                                                     |
| `catalogue`      | item (plus `bulk_update`, `import`), tax_rate                                            |
| `communications` | template, mailbox (own connection), message (`send`)                                     |
| `pipelines`      | pipeline, stage, lost_reason, deal (s; plus `mark_won`, `mark_lost`, `reopen`, `assign`) |
| `leads`          | source, form, assignment_rule, service_area, import                                      |
| `quotes`         | quote (s; plus `send`)                                                                   |
| `scheduling`     | booking (s), resource, calendar                                                          |
| `billing`        | invoice (s; plus `issue`, `send`, `void`)                                                |
| `payments`       | payment (`record`)                                                                       |
| `reporting`      | dashboard                                                                                |
| `automation`     | rule                                                                                     |
| `notifications`  | - (own preferences need no permission)                                                   |
| `integrations`   | connection                                                                               |

- Every module route group carries `module:<key>`; disabled optional modules
  return 404 and their abilities are denied (ADR-0009 section 5). Switching
  off a module is blocked while an enabled module has an **H** edge to it.
- Public customer pages (quote acceptance, invoice/pay, form capture) use
  signed, expiring URLs or form keys and their own rate limiters, owned by
  the module that owns the page.

### Architecture-test rules (implemented by TASK-0013)

In `tests/Unit/Architecture/`, driven by the module definition classes (D8)
so new modules are covered automatically:

1. **Internals stay inside their module:** for every module M,
   `App\Modules\M\{Http, Policies, Listeners, Jobs, Notifications, Database, Providers}`
   is only used inside `App\Modules\M`.
2. **Allowed dependency list:** `App\Modules\M` does not use any
   `App\Modules\X` that is not in M's H/G/E list (the matrix above); E-only
   targets may be used only through their `Events` namespace.
3. **Public surface only:** across modules, only `Actions`, `Contracts`,
   `Data`, `Enums`, `Events`, `Queries` and `Models` namespaces are used.
4. **Shared kernel depends only on Platform:** `App\Models`, `App\Http`,
   `App\Actions`, `App\Concerns` and `App\Providers` use no `App\Modules\*`
   class except Platform's public namespaces.
5. **No debug calls:** `dd`, `dump` and `ray` are not used in `app/`.
6. **Acyclic definitions:** a unit test checks that the declared dependency
   graph has no cycle and that no core module has an H edge to an optional
   module (D7).

Not statically checkable, so a `qa-lead` review item: no writes (create,
update, delete, save, `DB::table` writes) to another module's tables. Later
rule (TASK-0017): spatie permission write APIs only inside Platform.

## Performance & scale

Named queues (ADR-0004 section 6) and the modules whose jobs use them:

| Queue           | Used by                                                       |
| --------------- | ------------------------------------------------------------- |
| `webhooks`      | Integrations (inbound processing)                             |
| `integrations`  | Integrations (outbound calls, mailbox sync, token refresh)    |
| `notifications` | Notifications, Communications (customer messages)             |
| `automation`    | Automation (rule runs, timed actions)                         |
| `imports`       | Platform import/export frameworks (Leads, Catalogue, exports) |
| `reports`       | Reporting                                                     |
| `default`       | everything else (PDF generation, audit fan-out)               |

Module boundaries do not add queries: cross-module reads go through Queries
classes that eager-load and scope with `visibleTo()`; `owner_id`/`team_id`
are copied onto scoped tables to avoid joins.

## Deferred to later designs

| Topic                                                                                      | Design task                                                                   |
| ------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------- |
| Module definition contract, registries, admin panel, settings, layouts and URL conventions | [TASK-0002](../tasks/TASK-0002-design-platform-settings-admin-panel.md)       |
| Permission list, teams, visibility service, invitations, audit                             | [TASK-0003](../tasks/TASK-0003-design-authorization-visibility-audit.md)      |
| Connections, webhook pipeline, OAuth, adapter contracts' shape                             | [TASK-0004](../tasks/TASK-0004-design-integration-adapters-webhooks.md)       |
| Install/upgrade, pack format and first pack                                                | [TASK-0005](../tasks/TASK-0005-design-install-upgrade-pack-format.md)         |
| Custom fields, tags, saved views, list registry                                            | [TASK-0006](../tasks/TASK-0006-design-custom-fields-tags-views.md)            |
| Lead vs deal (D3), contacts, pipelines, activities, sources, assignment schema             | [TASK-0007](../tasks/TASK-0007-design-crm-core-domain-schema.md)              |
| Catalogue, quotes, money, tax, numbering                                                   | [TASK-0008](../tasks/TASK-0008-design-catalogue-quotes-tax-numbering.md)      |
| Invoices, payments, gateway contract                                                       | [TASK-0009](../tasks/TASK-0009-design-invoices-payments-gateways.md)          |
| Automation registry, notifications, templates and merge fields, timed jobs                 | [TASK-0010](../tasks/TASK-0010-design-automation-notifications-timed-jobs.md) |
| Scheduling                                                                                 | [TASK-0011](../tasks/TASK-0011-design-scheduling-bookings.md)                 |
| Reporting query classes and dashboard                                                      | No separate DES; plan row 105 follows this map and ADR-0009                   |

## Open questions

- D3 (one record for lead and deal) is a recommendation; TASK-0007 confirms
  it. The module map does not depend on the answer.

## Amendment 2026-12-17: Automation sends its own failure alert

**Status:** decided by `software-architect` on 2026-12-17 to resolve
[REV-0011](../reviews/REV-0011-task-0037-automation-rule-registry.md)
finding 2. No product behaviour changes against the approved designs:
[DES-0008](DES-0008-automation-notifications-templates-timed-jobs.md)
already sends `automation.rule_failed`. This amendment adds the dependency
the code needs to send it. The text above is unchanged; where it differs,
this section wins.

**Why.** A step that fails for good dispatches `AutomationRuleFailed`, but
nothing listens, because the matrix gives Automation no edge to
Notifications. A failing rule (for example a quote follow-up) would go
unnoticed until a customer complains.

**Decision: Automation gets a hard (H) edge to Notifications.**

| Option                                                                         | Verdict                                                                                                                                                      |
| ------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **H**: Automation registers the type, and its own listener calls `NotifyUsers` | **Chosen.** Follows the "Staff alerts" flow rule like every other producer. Notifications is core, so the edge never blocks a module switch-off and meets D7 |
| **G**: the same, behind an "is Notifications enabled" check                    | Rejected: Notifications is core and cannot be switched off, so the check could never fail                                                                    |
| **E**: a Notifications listener on `AutomationRuleFailed`                      | Rejected: Notifications would depend on Automation and own an Automation alert, which goes against D4                                                        |
| No alert (application log and run log only)                                    | Rejected: DES-0008 requires the alert, and nobody reads the logs until something is visibly wrong                                                            |

**Changes to this design:**

- Allowed dependencies: row `automation`, column `notifications` changes
  from empty to **H**. Notifications still depends only on Platform, so the
  graph stays acyclic.
- Layers: Automation moves one layer above Notifications. This replaces
  the layer diagram above:

```mermaid
flowchart TB
  L9[integrations] --> L8[reporting]
  L8 --> L7[payments]
  L7 --> L6[billing]
  L6 --> L5[scheduling]
  L5 --> L4["leads · quotes"]
  L4 --> L3[pipelines]
  L3 --> L2[communications]
  L2 --> L1c[activities]
  L1c --> L1b[automation]
  L1b --> L1["notifications · contacts · catalogue"]
  L1 --> L0[platform]
  L0 --> K[shared kernel: User, Fortify, Concerns]
```

- D4 keeps its intent: both engines own no business behaviour and sit
  below every business module. The rule-failed alert is about Automation's
  own rules, so Automation owns it. **Notifications must never depend on
  Automation** (that would be a cycle). If Notifications needs the install
  timezone, it reads Platform's regional settings, not Automation's
  `Clock`.
- Events: Automation also consumes its own `AutomationRuleFailed`
  (listener `NotifyRuleFailed`).
- Platform's public Queries gain `PermissionHolders` (active users who hold
  a permission, active Owners included). Automation needs it here, and
  Integrations later needs it for `integrations.connection_failed`. Spatie
  stays inside Platform (`PermissionWritesTest`).

The alert's recipients, content and throttle are in
[DES-0008, amendment 2026-12-17](DES-0008-automation-notifications-templates-timed-jobs.md#amendment-2026-12-17-rule-failed-alert-and-housekeeping-time-zone).

**Code changes** (`backend-developer`, with `tester` for the tests). The
project manager schedules this as the REV-0011 finding 2 follow-up. It must
land before the first module registers a trigger and the first rule ships
(M1), so it can be done together with REV-0011 finding 1.

| File                                                             | Change                                                                                                                                                                                |
| ---------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Modules/Automation/AutomationModule.php`                    | `dependencies()`: add `'notifications' => DependencyKind::Hard`; update the docblock (engine that depends on Platform and Notifications only)                                         |
| `app/Modules/Platform/Queries/PermissionHolders.php` (new)       | `activeUsersWith(string $permission): Collection<int, User>`: users with a role that grants the permission, plus every active Owner, without deactivated users; read fresh            |
| `app/Modules/Automation/Listeners/NotifyRuleFailed.php` (new)    | Queued listener on `AutomationRuleFailed` that calls `NotifyUsers` as set out in DES-0008's amendment                                                                                 |
| `app/Modules/Automation/Providers/AutomationServiceProvider.php` | Registers the `automation.rule_failed` type with `NotificationTypeRegistry` (after resolving) and the listener                                                                        |
| Tests                                                            | `PermissionHolders` (role holders, Owner, deactivated); the listener (recipients, no subject, one alert per rule per hour, a second rule still alerts); `ModuleGraphTest` stays green |

## Amendment 2026-12-17: Personal settings pages and route names

**Status:** decided by `software-architect` on 2026-12-17 to resolve
[REV-0010](../reviews/REV-0010-task-0033-notifications-backend.md)
finding 7. URLs do not change, so users see no difference. Four route
names change before
[TASK-0034](../tasks/TASK-0034-notification-centre-ui.md) imports them.

**Exception to the URL rule ("URL prefixes follow the key").** A module
page where signed-in users change **their own** preferences (own data
only, no permission needed) belongs to the personal settings area, not
under `/<key>/`:

| Piece       | Rule                                                                                                                                                                                                                                                       |
| ----------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| URL         | `/settings/<key>` (one page per module; a second page would be `/settings/<key>/<page>`)                                                                                                                                                                   |
| Page        | `resources/js/pages/settings/<key>.tsx`, rendered as `settings/<key>`, so `app.tsx` gives it the settings layout from the `settings/` prefix                                                                                                               |
| Routes      | Defined in the module's own `routes/web.php`, with `auth`, `verified` and `module:<key>` middleware like its other routes                                                                                                                                  |
| Route names | The normal rule, `<key>.<resource>.<action>`                                                                                                                                                                                                               |
| Navigation  | A link in the settings layout's side navigation (`resources/js/layouts/settings/layout.tsx`). Notifications is core, so its link is static. The first optional module that needs such a page must hide its link while the module is off (design that then) |

Why: users look for "my notification settings" next to profile, security
and appearance, and the layout already groups those pages. Moving the page
to `/notifications/settings` would need a new layout rule in `app.tsx` and
would separate it from the user's other personal settings. Phase 1 uses
the exception only for Notifications.

**Route names.** Every module route name has all three parts, even when
the resource has the same name as the key. Action names with more than one
word use kebab-case, which Wayfinder turns into camelCase function names.
Final Notifications routes:

| Method  | URL                                  | Route name                                  | Wayfinder (`@/routes/...`)                       |
| ------- | ------------------------------------ | ------------------------------------------- | ------------------------------------------------ |
| `GET`   | `/notifications`                     | `notifications.notifications.index`         | `index` from `notifications/notifications`       |
| `GET`   | `/notifications/unread-count`        | `notifications.notifications.unread-count`  | `unreadCount` from `notifications/notifications` |
| `PATCH` | `/notifications/read-all`            | `notifications.notifications.read-all`      | `readAll` from `notifications/notifications`     |
| `PATCH` | `/notifications/{notification}/read` | `notifications.notifications.read`          | `read` from `notifications/notifications`        |
| `GET`   | `/settings/notifications`            | `notifications.preferences.edit` (as now)   | `edit` from `notifications/preferences`          |
| `PATCH` | `/settings/notifications`            | `notifications.preferences.update` (as now) | `update` from `notifications/preferences`        |

**Code changes:**

| File                                                             | Change                                                                          | Who and when                                                         |
| ---------------------------------------------------------------- | ------------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| `app/Modules/Notifications/routes/web.php`                       | Rename the four `notifications.*` routes as in the table                        | `backend-developer`, REV-0010 follow-up, **before TASK-0034 starts** |
| `tests/Feature/Modules/Notifications/NotificationCentreTest.php` | Use the new names                                                               | Same change                                                          |
| `resources/js/routes/**`                                         | Regenerated by Wayfinder (never hand-edited)                                    | Same change (build or `php artisan wayfinder:generate`)              |
| `resources/js/layouts/settings/layout.tsx`                       | Add the "Notifications" link (`edit` from `@/routes/notifications/preferences`) | `frontend-developer`, TASK-0034                                      |
