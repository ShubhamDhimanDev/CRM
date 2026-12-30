---
id: REQ-0001
title: Universal CRM baseline - lead-to-cash for a service business
type: requirement
status: approved
owner: project-manager
priority: high
created: 2026-12-10
updated: 2026-12-10
related:
    [
        PLAN-0001,
        ADR-0003,
        ADR-0004,
        ADR-0005,
        ADR-0006,
        ADR-0007,
        ADR-0008,
        ADR-0009,
    ]
tags: [baseline, sow, leads, pipeline, quotes, invoicing, platform]
---

# REQ-0001: Universal CRM baseline - lead-to-cash for a service business

## Problem / goal

Service businesses lose leads because enquiries arrive through many channels
(website forms, paid social ads, phone, messaging, spreadsheets), nobody owns
the follow-up, and quotes, invoices and payments live in separate tools. The
product is a **universal CRM** that captures every lead in one place, gives
each lead an owner, a next action and a reminder until it is won or lost, and
turns a won deal into a tax invoice that the customer can pay online. Reports
show which sources produce revenue.

The product is sold as **one install per brand** ([ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md)).
Everything brand- or industry-specific is configuration, an industry pack or a
client extension ([ADR-0006](../decisions/ADR-0006-customisation-and-extensibility.md)).

**Source.** This requirement is derived from the first client's Scope of Work
(mobile service business, SOW 2026-11-14: 12 modules, 70 features, 3 phases).
The SOW is a source of requirements, not the product definition. Every SOW
feature is mapped below to a generic capability and keeps its SOW feature
number (`#n`) for traceability.

## Users & roles

Default role templates per [ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md).
Roles and the permission matrix are editable data; a pack may relabel roles.

| Role key           | Generic intent                                                                 | First client's role (SOW section 3)   | Default record scope                 |
| ------------------ | ------------------------------------------------------------------------------ | ------------------------------------- | ------------------------------------ |
| `owner`            | Everything, including role management; cannot be deleted                       | Admin / Owner                         | all                                  |
| `admin`            | Admin panel (settings, modules, users, teams, roles, templates, pricing, tax)  | Admin / Owner (second admin, if any)  | all                                  |
| `manager`          | Manage leads and deals of their teams, assign, quote, invoice, record payments | Sales / Office Manager                | team (one-team install = everything) |
| `agent`            | Work own leads: call, email, notes, quotes, mark won/lost                      | Sales Agent                           | own                                  |
| `field_technician` | Own assigned bookings/jobs; field view (Phase 2); no finance                   | Fitter / Technician (label from pack) | own                                  |
| `accounts`         | Invoices, payments, refunds, credit notes, accounting sync, finance reports    | Accounts / Bookkeeper                 | all finance; read-only leads/deals   |

Other actors: **customers** (receive emails, and SMS once an SMS adapter is
configured; accept quotes, pay invoices
through signed public links; no login) and **external systems** (website forms,
ad platforms, email providers, payment gateway).

## User stories

- As an **agent**, I want every new lead from any channel to land in my queue with an alert, so that I can respond within minutes.
- As an **agent**, I want each lead to have a next action and reminders until it is won or lost, so that no follow-up is missed.
- As a **manager**, I want leads assigned automatically and escalated when nobody responds, so that response time stays low without manual triage.
- As a **manager**, I want a Kanban board per pipeline and a mandatory lost reason, so that I can see where deals are and why we lose them.
- As an **agent**, I want to build a taxed quote from the catalogue and email it with an accept link, so that customers can say yes without a call.
- As **accounts**, I want a won deal to produce a numbered tax invoice with a pay-online link and tracked status, so that cash is collected and chased automatically.
- As a **customer**, I want booking confirmations and reminders by email (and SMS once the install has an SMS provider), so that I am ready when the technician arrives.
- As the **owner**, I want a dashboard of leads, response time, pipeline value, revenue and conversion, so that I know what works.
- As the **owner/admin**, I want to set branding, tax, numbering, pipelines, templates, timings, roles and modules in an admin panel, so that the CRM fits my business without code changes.
- As the **vendor**, I want every client's specifics to live in settings, packs or extensions, so that one core release serves every install.

## Translation of client specifics to generic capabilities

| In the first client's SOW                                   | Generic capability in the core                                                               | How the client's specifics are met                                                                                                                           |
| ----------------------------------------------------------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Tyre catalogue (brand, model, size, load/speed rating)      | Product and service catalogue with typed custom attributes                                   | Pack defines product custom fields; client imports price list CSV                                                                                            |
| Service items (fitting, balancing, call-out fee...)         | Catalogue items of type "service"                                                            | Client data (CSV import)                                                                                                                                     |
| Vehicle, rego, tyre size on lead/invoice                    | Custom fields per entity, flag "show on documents"                                           | Pack seeds the fields; Phase 2 moves them to configurable assets (#23)                                                                                       |
| Fleet accounts with several vehicles, credit terms          | Company/account with related configurable assets and payment terms                           | Phase 2; asset type "vehicle" from the pack                                                                                                                  |
| Retail and Fleet pipelines, 8 stages                        | Multiple pipelines with editable stages, won/lost stage types                                | Pack seeds two pipelines and the 8 default stages                                                                                                            |
| Fitter / Technician                                         | `field_technician` role and bookable technician resources                                    | Pack relabels the role "Fitter"                                                                                                                              |
| AUD, 10% GST, ABN, invoice number format                    | Currency, tax rates (inclusive/exclusive), labelled business identifiers, numbering patterns | Install settings (`crm:install` + admin panel)                                                                                                               |
| Postcode service area, suburbs, zones                       | Service areas (postcode/locality lists grouped into zones)                                   | Admin data                                                                                                                                                   |
| 2-hour booking windows, Mon-Sat 7am-6pm                     | Booking slot length and business hours settings                                              | Install settings, pack defaults                                                                                                                              |
| Meta Lead Ads, Conversions API                              | Lead-source adapter and ad-conversion adapter behind capability contracts                    | Meta adapter; each install connects the client's **own** Meta app (own App Review and business verification); credentials per install, encrypted             |
| WhatsApp, Aircall/Twilio, SMS                               | `MessageChannel` and telephony contracts with provider adapters                              | Adapter per provider; credentials per install. Phase 1 ships the SMS channel contract only; customer messages go by email until an SMS adapter is configured |
| Stripe (or Square)                                          | `PaymentGateway` contract, open for several gateways (Stripe, PayPal, others by adapter)     | Stripe adapter in Phase 1; PayPal adapter if the client needs it, otherwise a 1.x release                                                                    |
| Xero or MYOB                                                | `AccountingSync` contract                                                                    | Adapter per provider (Phase 2)                                                                                                                               |
| Gmail or Outlook                                            | Mailbox connection contract with OAuth adapters                                              | Google Workspace (Gmail) adapter in Phase 1 with a client-owned OAuth app; Microsoft 365 (Outlook) adapter later on the same contract                        |
| SendGrid / Postmark / SES                                   | Laravel mail transport per install                                                           | `.env` mail settings per install                                                                                                                             |
| Google review request                                       | "Review request" template + automation with a configurable review link                       | Admin sets the review URL                                                                                                                                    |
| Tyre rotation / 10,000 km / tyre-age reminders              | Lifecycle reminders on assets or deals driven by automation rules                            | Pack seeds rules (Phase 3)                                                                                                                                   |
| Australian Spam Act, Australian Privacy Principles, AU host | Compliance settings (unsubscribe, consent), data region chosen per install                   | Install provisioned in the client's region ([ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md))                                               |
| Lost reasons list, reminder timings                         | Configurable lists and timings                                                               | Pack seeds the SOW defaults; admin edits                                                                                                                     |

## Capability list (all 70 SOW features)

Priority and phase are copied from the SOW feature table (section 5). Target
module per [ADR-0005](../decisions/ADR-0005-module-structure-app-modules.md).
Totals: **37 Must** (36 in Phase 1; #68 moved to Phase 2 by the user on
2026-12-10, pending client sign-off), **26 Should** (5 in Phase 1, 21 in
Phase 2), **7 Nice** (all Phase 3). **Phase 1 = 41 SOW features** plus the
additions A1-A4 below. **Phase 2 = 22**, **Phase 3 = 7**. Deviations from the
SOW are listed in [Changes from the SOW requiring client sign-off](#changes-from-the-sow-requiring-client-sign-off).

### Lead capture - website and forms (SOW M1)

| #   | Generic capability                                                                                                | Priority | Phase | Module             |
| --- | ----------------------------------------------------------------------------------------------------------------- | -------- | ----- | ------------------ |
| 1   | Capture leads from the client's primary website form (booking form) via a signed inbound endpoint or embed script | Must     | 1     | Leads              |
| 2   | Capture leads from any further website forms (quote, contact) with per-form field mapping                         | Must     | 1     | Leads              |
| 3   | Capture leads from a product-finder/search widget on the website                                                  | Should   | 2     | Leads              |
| 4   | Capture abandoned/incomplete form submissions as "incomplete" leads once a phone or email is entered              | Should   | 2     | Leads              |
| 5   | Store attribution: UTM tags, landing page, referrer, click IDs (e.g. Google, Meta); derive source/channel         | Must     | 1     | Leads              |
| 6   | Check the lead's postcode/locality against configured service areas; flag out-of-area leads                       | Should   | 1     | Leads / Scheduling |
| 7   | Spam protection on inbound forms (configurable captcha provider, honeypot, rate limiting)                         | Must     | 1     | Leads              |

### Lead capture - paid social (SOW M2)

| #   | Generic capability                                                                                         | Priority | Phase | Module       |
| --- | ---------------------------------------------------------------------------------------------------------- | -------- | ----- | ------------ |
| 8   | Real-time ad-platform lead-form ingestion (first adapter: Meta Lead Ads webhook) with field mapping        | Must     | 1     | Integrations |
| 9   | Store campaign, ad set, ad and form name on the lead; tag website leads with paid click IDs as paid source | Must     | 1     | Leads        |
| 10  | Send server-side conversion events (lead, qualified, purchase) to the ad platform on stage changes         | Should   | 2     | Integrations |

### Other channels (SOW M3)

| #   | Generic capability                                                                           | Priority | Phase | Module                        |
| --- | -------------------------------------------------------------------------------------------- | -------- | ----- | ----------------------------- |
| 11  | Messaging inbox (first adapter: WhatsApp Business): inbound chats create/update leads; reply | Should   | 2     | Communications / Integrations |
| 12  | Click-to-call and call logging through a cloud telephony adapter                             | Should   | 2     | Activities / Integrations     |
| 13  | Lead creation from missed calls                                                              | Nice     | 3     | Leads / Integrations          |
| 14  | Manual lead entry and CSV import (field mapping, dedupe, error report)                       | Must     | 1     | Leads / Contacts              |
| 15  | Further lead-source adapters (business-listing messages, search-ad lead forms)               | Nice     | 3     | Integrations                  |

### Lead management (SOW M4)

| #   | Generic capability                                                                                    | Priority | Phase | Module           |
| --- | ----------------------------------------------------------------------------------------------------- | -------- | ----- | ---------------- |
| 16  | Duplicate detection by normalised phone and email; attach repeat customers to their contact; merge    | Must     | 1     | Contacts / Leads |
| 17  | Auto-assignment rules: round-robin, by service zone, by source, by pipeline/lead type                 | Must     | 1     | Leads            |
| 18  | Lead scoring with configurable bands (default Hot/Warm/Cold) from source, urgency, quantity, response | Should   | 2     | Leads            |
| 19  | Activity timeline per lead/contact (notes, calls, emails, messages, stage changes, tasks)             | Must     | 1     | Activities       |
| 20  | Tags, custom fields (per entity, typed, validated) and saved views (filters + columns)                | Must     | 1     | Platform / Leads |

### Pipeline (SOW M5)

| #   | Generic capability                                                                    | Priority | Phase | Module             |
| --- | ------------------------------------------------------------------------------------- | -------- | ----- | ------------------ |
| 21  | Multiple pipelines with drag-and-drop Kanban board                                    | Must     | 1     | Pipelines          |
| 22  | Admin-editable stages per pipeline (order, name, type open/won/lost, required fields) | Must     | 1     | Pipelines          |
| 23  | Company accounts with multiple configurable assets and credit/payment terms           | Should   | 2     | Contacts / Billing |

### Notifications (SOW M6)

| #   | Generic capability                                                                               | Priority | Phase | Module                     |
| --- | ------------------------------------------------------------------------------------------------ | -------- | ----- | -------------------------- |
| 24  | New-lead alert to the assigned user: in-app, email and web push                                  | Must     | 1     | Notifications              |
| 25  | SMS/email alert to managers for high-score leads                                                 | Should   | 2     | Notifications              |
| 26  | Response-time escalation: not contacted within N minutes (default 15) -> alert manager, reassign | Should   | 1     | Automation / Notifications |
| 27  | Notification centre with unread count; per-user notification preferences                         | Must     | 1     | Notifications              |

### Tasks and reminders (SOW M7)

| #   | Generic capability                                                                                                                        | Priority | Phase | Module                      |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------- | -------- | ----- | --------------------------- |
| 28  | Tasks with due date/time, owner and type (call, email, message, site visit); follow-ups                                                   | Must     | 1     | Activities                  |
| 29  | Automatic follow-up tasks after a quote is sent (default day 1, 3, 7)                                                                     | Must     | 1     | Automation                  |
| 30  | Daily agenda email per user at a configured local time (default 7am): today's and overdue tasks                                           | Should   | 1     | Activities / Automation     |
| 31  | Customer booking confirmation and reminders before the appointment (default 24h and 2h): email now; SMS when an SMS adapter is configured | Must     | 1     | Scheduling / Communications |
| 32  | "Technician on the way" customer SMS                                                                                                      | Should   | 2     | Scheduling                  |
| 33  | Lifecycle reminders on assets/deals (time- or usage-based; pack defaults)                                                                 | Nice     | 3     | Automation                  |

### Won and lost (SOW M8)

| #   | Generic capability                                                                       | Priority | Phase | Module         |
| --- | ---------------------------------------------------------------------------------------- | -------- | ----- | -------------- |
| 34  | Mark a deal won with final value; closes open tasks; triggers invoice creation (see #43) | Must     | 1     | Pipelines      |
| 35  | Mandatory lost reason from a configurable list (+ "other" with note)                     | Must     | 1     | Pipelines      |
| 36  | Win-back sequence for lost deals (default email after 30 days)                           | Nice     | 3     | Communications |
| 37  | Reopen a lost deal in one click; history kept                                            | Must     | 1     | Pipelines      |

### Catalogue and quotes (SOW M9)

| #   | Generic capability                                                                                                    | Priority | Phase | Module    |
| --- | --------------------------------------------------------------------------------------------------------------------- | -------- | ----- | --------- |
| 38  | Product and service catalogue with custom attributes, cost and sell price, tax rate; CSV import and bulk price update | Must     | 1     | Catalogue |
| 39  | Stock levels (quantity on hand, shown on quote lines)                                                                 | Should   | 2     | Catalogue |
| 40  | Promotions engine (buy-N-pay-M, amount off per unit, first-order % off) with date ranges                              | Should   | 2     | Catalogue |
| 41  | Quote builder: catalogue and custom lines, discounts, automatic tax, branded PDF, emailed to customer                 | Must     | 1     | Quotes    |
| 42  | Online quote acceptance via signed link; acceptance moves the deal to a configured stage                              | Should   | 1     | Quotes    |

### Invoicing and payments (SOW M10)

| #   | Generic capability                                                                                                    | Priority | Phase | Module               |
| --- | --------------------------------------------------------------------------------------------------------------------- | -------- | ----- | -------------------- |
| 43  | Automatic invoice from the accepted quote on a configurable trigger (deal won or job completed)                       | Must     | 1     | Billing              |
| 44  | Tax invoice with business identifiers, auto numbering pattern, dates, customer, document fields, tax and totals       | Must     | 1     | Billing              |
| 45  | Email invoice with PDF and "pay now" link; resend, download, print                                                    | Must     | 1     | Billing              |
| 46  | Online card payment through a `PaymentGateway` adapter (Stripe in Phase 1; PayPal if needed), including part-payments | Must     | 1     | Payments             |
| 47  | In-person card payment (card reader)                                                                                  | Should   | 2     | Payments             |
| 48  | Invoice/payment status tracking: Draft, Sent, Viewed, Partly paid, Paid, Overdue, Void                                | Must     | 1     | Billing              |
| 49  | Overdue invoice reminders (default 3, 7, 14 days) to customer, alert to accounts                                      | Should   | 1     | Billing / Automation |
| 50  | Receipt emails, credit notes and refunds (a simple receipt email is pulled into Phase 1 as A2)                        | Should   | 2     | Billing / Payments   |
| 51  | Accounting sync (invoices, payments, contacts) through an adapter (first: Xero or MYOB)                               | Should   | 2     | Integrations         |

### Email and communication (SOW M11)

| #   | Generic capability                                                                                                                  | Priority | Phase | Module         |
| --- | ----------------------------------------------------------------------------------------------------------------------------------- | -------- | ----- | -------------- |
| 52  | Two-way email: connect a mailbox (Phase 1: Google Workspace; Microsoft 365 later); send from the CRM; inbound mail logged on record | Must     | 1     | Communications |
| 53  | Template library with merge fields (acknowledgement, quote, booking, invoice, receipt, review, win-back)                            | Must     | 1     | Communications |
| 54  | Automated email sequences triggered by stage changes                                                                                | Should   | 2     | Communications |
| 55  | Delivery/open tracking and unsubscribe handling per configured anti-spam law                                                        | Should   | 2     | Communications |
| 56  | Bulk email and SMS campaigns to filtered lists                                                                                      | Nice     | 3     | Communications |
| 57  | Review request after a job is completed (configurable review link)                                                                  | Should   | 2     | Communications |

### Scheduling, dispatch and reports (SOW M12)

| #   | Generic capability                                                                                       | Priority | Phase | Module     |
| --- | -------------------------------------------------------------------------------------------------------- | -------- | ----- | ---------- |
| 58  | Booking calendar by day, week and technician, with configurable booking windows                          | Must     | 1     | Scheduling |
| 59  | Job dispatch to technicians and vehicles/resources; route map                                            | Should   | 2     | Scheduling |
| 60  | Field technician mobile view: job list, navigation link, checklist, photos, signature, mark complete     | Should   | 2     | Scheduling |
| 61  | Sales dashboard: new leads today, response time, pipeline value, won revenue this month, conversion rate | Must     | 1     | Reporting  |
| 62  | Source and ROI reports with imported ad spend (cost per lead, return on ad spend)                        | Should   | 2     | Reporting  |
| 63  | Report export (CSV/PDF) and scheduled report emails (default weekly to owner)                            | Should   | 2     | Reporting  |

### Platform

| #   | Generic capability                                                        | Priority | Phase | Module   | Note                                                                            |
| --- | ------------------------------------------------------------------------- | -------- | ----- | -------- | ------------------------------------------------------------------------------- |
| 64  | Roles and permissions with own/team/all visibility, editable by the Owner | Must     | 1     | Platform | [ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md) |
| 65  | Audit log of every change: user, date, time, before/after                 | Must     | 1     | Platform |                                                                                 |
| 66  | Two-factor login                                                          | Must     | 1     | Platform | TOTP + recovery codes + passkeys already exist (Fortify starter kit)            |
| 67  | Mobile-friendly installable web app (PWA)                                 | Must     | 1     | Platform |                                                                                 |
| 68  | Daily backups (database and files, off-server, in the install's region)   | Must     | 2     | Ops      | Moved from Phase 1 to Phase 2 by the user (2026-12-10); needs client sign-off   |
| 69  | Customer portal for quotes, invoices and bookings                         | Nice     | 3     | Platform |                                                                                 |
| 70  | AI assistant: lead summaries and reply drafts (optional)                  | Nice     | 3     | Platform |                                                                                 |

### Additions beyond the SOW feature table (Phase 1)

Decided by the user on 2026-12-10. They add to the SOW scope; none removes
anything.

| ID  | Generic capability                                                        | Phase                 | Module           | Source                                    |
| --- | ------------------------------------------------------------------------- | --------------------- | ---------------- | ----------------------------------------- |
| A1  | CSV export of leads and contacts, limited to the records the user may see | 1                     | Leads / Contacts | SOW objective 1 ("Import / Export leads") |
| A2  | Simple receipt email to the customer when a payment is recorded           | 1                     | Billing          | Part of #50 pulled forward; SOW matrix    |
| A3  | Invitation-only user onboarding; public self-registration is switched off | 1                     | Platform         | User decision; ADR-0009 role model        |
| A4  | PayPal adapter for the `PaymentGateway` contract                          | 1 if needed, else 1.x | Payments         | User decision (product, not SOW)          |

### Automation matrix items without their own feature number

The SOW notification/automation matrix (section 6) lists behaviour that is
not a numbered feature. Each is assigned to the feature that delivers it:

| Trigger (SOW matrix)          | Team gets                          | Customer gets                                                         | Delivered with | Phase                         |
| ----------------------------- | ---------------------------------- | --------------------------------------------------------------------- | -------------- | ----------------------------- |
| New lead                      | Alert to assigned user             | Instant acknowledgement email (SMS when an SMS adapter is configured) | #24, #53       | 1                             |
| Lead not contacted in N min   | Escalation to manager              | -                                                                     | #26            | 1                             |
| Quote sent                    | Follow-up tasks day 1/3/7          | Quote email with PDF and accept link                                  | #29, #41, #42  | 1                             |
| Quote accepted                | Alert to agent and manager         | Booking confirmation email (SMS when configured)                      | #42, #31       | 1                             |
| 24h before booking            | Technician's next-day job list     | Reminder email (SMS when configured)                                  | #31            | 1                             |
| 2h before / technician leaves | -                                  | 2h reminder email (SMS when configured); "on the way" SMS             | #31 (2h), #32  | 1 / 2                         |
| Deal won                      | Alert to manager and accounts      | Invoice email with pay link                                           | #34, #43, #45  | 1                             |
| Invoice paid                  | Alert to accounts; accounting sync | Receipt email                                                         | #48, A2, #51   | 1 (alert, receipt) / 2 (sync) |
| Invoice overdue 3/7/14 days   | Alert to accounts                  | Payment reminder email                                                | #49            | 1                             |
| Job completed                 | -                                  | Thank-you + review request                                            | #57            | 2                             |
| Deal lost                     | Reason in reports                  | Win-back email after 30 days                                          | #35, #36       | 1 / 3                         |
| N months after service        | Task to call customer              | Lifecycle reminder                                                    | #33            | 3                             |
| Daily at configured time      | Agenda email                       | -                                                                     | #30            | 1                             |
| Weekly                        | Performance report to owner        | -                                                                     | #63            | 2                             |

## Acceptance criteria (Phase 1 capabilities)

Capability-level criteria; tasks refine them. "Configured" means set in the
admin panel or seeded by the pack. Every list, search and export below must
also pass the visibility rule: an `own`-scope user never sees another user's
records and a `team`-scope user never sees another team's records.

### Must have

- [ ] **#1/#2 Form capture.** Given an admin has created a form source with a field mapping and the website posts a valid submission with that form's key, when the request arrives, then a lead is created (or attached to an existing contact, #16) with mapped fields, the form name as source and a `LeadCaptured` event; an invalid key or payload is rejected with no lead created.
- [ ] **#5 Attribution.** Given a submission carries UTM parameters, landing page, referrer or click IDs, when the lead is created, then each value is stored on the lead and the channel is derived by configurable rules (e.g. paid-social click ID -> "Paid: Meta"; organic search; direct; referral).
- [ ] **#7 Spam protection.** Given captcha is enabled for a form, when a submission has a missing or failed captcha token, fills the honeypot, or exceeds the rate limit, then no lead is created and the attempt is logged.
- [ ] **#8 Ad-platform lead ingestion.** Given the ad-platform connection is active and a lead form is mapped, when the platform sends a lead webhook, then the endpoint verifies the signature, stores the raw payload, acknowledges within 2 s, and a queued job fetches the lead and creates exactly one lead even if the webhook is delivered more than once.
- [ ] **#9 Campaign attribution.** Given a lead from the ad platform, when it is created, then campaign, ad set, ad and form names and IDs are stored and visible on the lead and usable as filters.
- [ ] **#14 Manual entry and CSV import.** Given a user with create permission, when they enter a lead manually, then it is saved with them as owner unless assignment rules apply. Given a CSV file, when an admin maps columns and runs the import, then rows are processed in the background, duplicates follow #16, and a downloadable report lists created, updated and rejected rows with reasons.
- [ ] **#16 Duplicates.** Given a contact exists with the same normalised email or phone (E.164), when a new lead arrives, then it attaches to that contact instead of creating a new one. Given two contacts, when a permitted user merges them, then all leads, deals, activities and tasks move to the surviving contact and the merge is audited.
- [ ] **#17 Auto-assignment.** Given ordered assignment rules (round-robin among selected users, by service zone, by source, by pipeline), when a lead is captured, then the first matching rule sets owner and team; round-robin distributes evenly and skips deactivated users; with no match the lead goes to a configured default owner or queue.
- [ ] **#19 Timeline.** Given a lead, when a note, call log, email, stage change, task or assignment change happens, then it appears on the lead's and contact's timeline in time order with actor and timestamp.
- [ ] **#20 Tags, custom fields, saved views.** Given an admin defines a custom field (text, number, date, select, multi-select, boolean) for an entity, when users create or edit that entity, then the field is shown, validated and filterable. Users can tag records, filter lists by any standard or custom field, and save a filter as a personal or shared view (e.g. "Paid-social leads not contacted today").
- [ ] **#21 Pipelines and Kanban.** Given two or more pipelines, when a user opens the board, then they can switch pipelines and drag a deal between stages; the stage change is saved, audited and on the timeline; moving to a won or lost stage runs #34/#35.
- [ ] **#22 Editable stages.** Given an admin, when they add, rename, reorder or remove a stage, then the board reflects it; a stage that holds deals cannot be removed until its deals are moved.
- [ ] **#24 New-lead alert.** Given a lead is assigned, when it is captured, then the assignee gets an in-app notification within 10 s (p95) and an email and web push per their preferences; the customer receives the configured acknowledgement by email (and by SMS only when an SMS adapter is configured).
- [ ] **#27 Notification centre.** Given a user has notifications, when they open the centre, then they see them newest first with an unread count, can mark one or all as read, and can set per-type channel preferences (in-app, email, push).
- [ ] **#28 Tasks.** Given a user, when they create a task with type, due date/time and owner linked to a record, then it shows in "My tasks" and on the record; overdue tasks are highlighted; completing a task logs it on the timeline.
- [ ] **#29 Quote follow-ups.** Given a quote is sent, when the configured offsets elapse (default day 1, 3, 7) and the deal is still open, then follow-up tasks are created for the deal owner; they are not created if the deal is won or lost first.
- [ ] **#31 Booking confirmation and reminders.** Given a booking with a date and window, when it is created, then the customer gets a confirmation by email; at the configured offsets (default 24h and 2h before, in the install timezone) reminders are sent once by email; when an SMS adapter is configured the same messages also go by SMS (Phase 1 ships without an SMS adapter); a cancelled or rescheduled booking cancels or re-plans pending reminders.
- [ ] **#34 Mark won.** Given an open deal, when a user marks it won with a final value, then the value is stored, open tasks are closed, the deal moves to the won stage, managers and accounts are alerted, and invoice creation runs if the trigger is "deal won".
- [ ] **#35 Lost reason.** Given an open deal, when a user marks it lost, then a reason from the configured list is required (and a note when the reason is "other").
- [ ] **#37 Reopen.** Given a lost deal, when a permitted user reopens it, then it returns to a chosen open stage and the lost reason and history stay on the timeline.
- [ ] **#38 Catalogue.** Given an admin, when they create products and services with custom attributes, cost price, sell price and tax rate, or import a CSV, then items are searchable in the quote builder; a bulk price update (percentage or fixed, filtered set) is previewed, applied and audited.
- [ ] **#41 Quote builder.** Given a deal, when a user adds catalogue or custom lines with quantities and line or quote discounts, then subtotal, tax (per configured rates, inclusive or exclusive pricing) and total are calculated with no rounding drift; the quote gets the next number from its numbering pattern; a branded PDF is generated and emailed to the customer; the deal moves to the configured "quote sent" stage.
- [ ] **#43 Auto invoice.** Given a deal with an accepted quote and the invoice trigger set to "deal won" (or "job completed"), when the trigger fires, then exactly one draft or issued invoice (per setting) is created from the accepted quote's lines.
- [ ] **#44 Tax invoice content.** Given brand settings, when an invoice is issued, then it shows legal name, business identifiers, invoice number from the pattern (gap-free sequence), issue and due dates, customer details, fields flagged "show on documents", line items, tax per rate, total, payment terms and bank details, and a "tax invoice" title when the jurisdiction requires it.
- [ ] **#45 Send invoice.** Given an issued invoice, when a user sends it, then the customer receives an email with the PDF attached and a signed "pay now" link; users can resend, download and print it.
- [ ] **#46 Online payment.** Given a gateway connection (Stripe in Phase 1; PayPal through the same contract if added), when the customer opens the pay link and pays the full or a partial amount, then the gateway webhook (verified, idempotent) records the payment and updates the invoice balance and status.
- [ ] **#48 Status tracking.** Given an invoice, its status follows Draft -> Sent -> Viewed (customer opened the link) -> Partly paid / Paid, becomes Overdue after the due date when unpaid, and can be Voided by a permitted user (voided invoices keep their number).
- [ ] **#52 Two-way email.** Given a user connects a Google Workspace mailbox through the client-owned OAuth app (Microsoft 365 later through the same contract), when they send an email from a record, then it is sent from their mailbox and logged on the timeline; inbound replies and emails from known contacts are synced and logged on the matching contact/lead within the sync interval; a revoked connection is shown as disconnected.
- [ ] **#53 Templates.** Given the template library, when an admin edits a template using merge fields (brand, contact, lead, quote, invoice, booking), then previews and sent messages render with real values and brand settings; unknown merge fields are rejected on save.
- [ ] **#58 Booking calendar.** Given technicians and booking windows are configured, when a user opens the calendar, then they see bookings by day and week, filter or group by technician, create a booking from a deal in a free window, and the deal moves to the configured "booked" stage.
- [ ] **#61 Dashboard.** Given a user, when they open the dashboard, then they see new leads today, average first-response time, open pipeline value, won revenue this month and conversion rate, all limited to records they may see and computed in the install timezone.
- [ ] **#64 Roles and permissions.** Given the Owner or Admin, when they edit the permission matrix or a user's roles, then access changes on the next request; disabled modules return 404; changes are audited.
- [ ] **#65 Audit log.** Given any create, update, delete, assignment, stage change, authorization change or settings change, then an entry records actor, time, subject and before/after values; admins can filter the log by user, record type and date; entries cannot be edited or deleted from the UI.
- [ ] **#66 Two-factor login.** Given a user enables 2FA (TOTP or passkey), when they log in, then a second factor is required; recovery codes work once each. (Exists; verify under roles and, if decided, enforce per role.)
- [ ] **#67 Installable web app.** Given a phone or tablet browser, when a user opens the CRM, then all Phase 1 screens are usable at 360 px width, the app can be installed to the home screen with the brand's name and icon, and web push works where the platform supports it.

### Additions (A1-A3; A4 when built)

- [ ] **A1 Export.** Given a user with the export permission, when they export the leads or contacts list with the current filters, then a CSV is produced (in the background for large sets) containing only records they may see; the export is audited.
- [ ] **A2 Receipt email.** Given a payment is recorded (gateway webhook or manual entry), then the customer receives one receipt email with the amount, date, invoice number and remaining balance; a duplicate webhook does not send a second receipt.
- [ ] **A3 Invitation-only users.** Given an install, when anyone opens the registration URL, then it is not available (404) and no "register" link is shown. Given an Owner or Admin invites a person by email with roles and teams, then the person receives a signed, expiring link, sets a password, and is verified on acceptance; expired or used links are rejected; invitations and acceptances are audited. The first Owner is created only by `crm:install`.
- [ ] **A4 PayPal (if built).** Same criteria as #46 through the PayPal adapter.

### Should have in Phase 1

These five may move to a 1.x release if Phase 1 runs long (user decision
2026-12-10; client sign-off needed, see below).

- [ ] **#6 Service area.** Given configured service areas, when a lead's postcode/locality is outside them, then it is flagged "out of area" and filterable.
- [ ] **#26 Escalation.** Given a new lead is not contacted (no logged call, email, message or stage change) within the configured minutes, then the team's manager is alerted and, if enabled, the lead is reassigned per rules; it fires once per lead.
- [ ] **#30 Daily agenda.** Given a user with tasks, at the configured local time on business days they receive one email with today's and overdue tasks; no email when they have none.
- [ ] **#42 Online acceptance.** Given a sent quote, when the customer opens the signed link and accepts, then the quote is marked accepted (time, IP), other open quotes on the deal are superseded, the deal moves to the configured stage, and the agent and manager are alerted; expired or superseded quotes cannot be accepted.
- [ ] **#49 Overdue reminders.** Given an unpaid invoice past due, at the configured offsets (default 3, 7, 14 days) the customer gets a reminder email and accounts are alerted, once per offset; paid or voided invoices stop the sequence.

### Moved to Phase 2

- [ ] **#68 Daily backups** (Phase 2). Given a production install, then the database and uploaded files are backed up daily off the server, encrypted, in the install's region, with the agreed retention, and a restore has been tested.

## Changes from the SOW requiring client sign-off

The SOW says a phase is accepted when every Must feature in it works. These
changes need the first client's written agreement before Phase 1 acceptance.
[PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) links here.

| #   | Change                                                                                                                                                                                                                                      | SOW items affected                                                                     | Why / effect                                                                                                                                                                                               |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| C1  | **Daily backups move from Phase 1 to Phase 2.**                                                                                                                                                                                             | #68 (Must, Phase 1)                                                                    | User decision 2026-12-10. No automated backup at Phase 1 go-live. Suggested interim (for agreement, not planned work): hosting-provider snapshots or a documented manual `mysqldump` routine until Phase 2 |
| C2  | **Customer SMS replaced by email until an SMS provider adapter exists.** Booking confirmation and 24h/2h reminders, new-lead acknowledgement and quote-accepted confirmation go by email; SMS is added later without code changes elsewhere | #31 (Must, Phase 1); matrix rows "new lead", "quote accepted", "24h/2h before booking" | User decision 2026-12-10. Changes the delivery channel of a Must feature                                                                                                                                   |
| C3  | **Phase 1 Should features may move to a 1.x release** if Phase 1 runs long                                                                                                                                                                  | #6, #26, #30, #42, #49 (Should, Phase 1)                                               | User decision 2026-12-10. Does not block Phase 1 acceptance under the SOW rule (Musts only), but changes the delivery promise                                                                              |
| C4  | **Two-way email supports Google Workspace in Phase 1;** Microsoft 365 comes later                                                                                                                                                           | #52 (Must, Phase 1)                                                                    | Meets "Gmail or Outlook" if the client uses Google Workspace; client confirms                                                                                                                              |
| C5  | **New client responsibilities:** create and own a Meta developer app and pass Meta App Review and business verification; create and own the Google OAuth app in their Google Workspace and grant admin consent                              | #8, #9, #52; SOW section 7 client responsibilities                                     | One app per client (user decision 2026-12-10). Meta review lead time sits on the client's side                                                                                                             |
| C6  | **Additions (no reduction in scope):** CSV export of leads/contacts (A1), simple receipt email (A2), invitation-only users (A3), optional PayPal (A4)                                                                                       | objective 1, #50, section 3 roles                                                      | Informational; the client should know these ship in Phase 1                                                                                                                                                |

## Configurable defaults (seeded by the first client's pack)

| Setting                 | Default from SOW                                                                                                                         | Where                    |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ------------------------ |
| Pipelines               | Retail; Fleet / Business                                                                                                                 | Pack                     |
| Stages (both pipelines) | New Lead, Contacted, Quote Sent, Follow-up / Negotiation, Booked, Job Completed, Won, Lost                                               | Pack                     |
| Lost reasons            | Price too high; Went with a competitor; No stock or size; Out of service area; No response; Customer changed mind; Other (note required) | Pack                     |
| Lead score bands        | Hot, Warm, Cold (Phase 2)                                                                                                                | Pack                     |
| Response escalation     | 15 minutes                                                                                                                               | Setting                  |
| Quote follow-up tasks   | Day 1, 3, 7 after sending                                                                                                                | Automation rule (pack)   |
| Booking reminders       | 24 hours and 2 hours before (email; SMS when configured)                                                                                 | Automation rule (pack)   |
| Overdue reminders       | 3, 7, 14 days after due date                                                                                                             | Automation rule (pack)   |
| Daily agenda            | 07:00 install time, business days                                                                                                        | Setting                  |
| Win-back                | 30 days after lost (Phase 3)                                                                                                             | Automation rule (pack)   |
| Weekly owner report     | Monday (Phase 2)                                                                                                                         | Setting                  |
| Lifecycle reminders     | 6 months; usage threshold (Phase 3)                                                                                                      | Automation rule (pack)   |
| Booking window / hours  | 2-hour windows; Mon-Sat 07:00-18:00                                                                                                      | Setting                  |
| Currency, tax           | AUD; one 10% tax rate, labelled "GST"; prices shown with tax                                                                             | Install settings         |
| Business identifiers    | One identifier labelled "ABN"                                                                                                            | Install settings         |
| Invoice trigger         | Deal won (alternative: job completed)                                                                                                    | Setting (client chooses) |
| Invoice/quote numbering | Client-supplied format                                                                                                                   | Setting                  |
| Timezone, locale        | Client's local timezone; English (Australia) formats                                                                                     | Install settings         |
| Role labels             | `field_technician` shown as "Fitter"                                                                                                     | Pack                     |

## Non-functional requirements

| Area             | Requirement                                                                                                                                                                                                                                                                                                                                            |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Product-agnostic | No brand, industry or client value hard-coded; all defaults come from settings or a pack ([ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md), [ADR-0006](../decisions/ADR-0006-customisation-and-extensibility.md))                                                                                                                  |
| Authorization    | Module enabled AND permission granted AND record in scope on every request; list/search/export tests per ADR-0009                                                                                                                                                                                                                                      |
| Audit            | Every data, settings and authorization change audited (#65); audit rows append-only                                                                                                                                                                                                                                                                    |
| Authentication   | Fortify with email verification, TOTP 2FA and passkeys (#66); no public self-registration - users join only by invitation (A3)                                                                                                                                                                                                                         |
| Installable app  | Responsive from 360 px; PWA manifest and service worker; brand name/icon from settings (#67); no offline mode required                                                                                                                                                                                                                                 |
| Backups          | Phase 2 (#68, moved; C1): daily DB + files, off-server, encrypted, same region as the install, retention agreed per client, restore tested (ADR-0007). Phase 1 interim measure agreed with the client                                                                                                                                                  |
| Privacy          | Australian Privacy Principles for the first client; data region chosen per install (first client: Australia); third-party processors listed in the client's privacy disclosure; customer data access/correction possible through admin export and edit                                                                                                 |
| Data region      | Server, database, file storage and backups in the install's region ([ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md))                                                                                                                                                                                                                 |
| Secrets          | Infrastructure secrets in `.env`; business integration credentials in the database with the `encrypted` cast; never logged                                                                                                                                                                                                                             |
| Webhooks         | Signature verified, raw payload stored, acknowledged within 2 s (p95), processed on a queue, idempotent by provider event ID                                                                                                                                                                                                                           |
| Performance (S1) | Reference: 10 users, 50,000 leads, 250,000 activities on a 2 vCPU / 4 GB VPS with MySQL 8. Server time for list, detail and board pages p95 <= 500 ms; Kanban board with 500 open deals usable in <= 1.5 s; new-lead in-app alert <= 10 s p95; timed reminders fire within 2 minutes of due time; 10,000-row CSV import <= 5 minutes in the background |
| Scale path       | Named queues, `Storage` disks only, cursor pagination for large lists, report query classes (ADR-0004 section 6)                                                                                                                                                                                                                                       |
| Time             | Stored in UTC; displayed and scheduled in the install timezone; DST-safe reminder scheduling                                                                                                                                                                                                                                                           |
| Money            | No floats; tax rounding rule configurable (per line or per document); totals reproducible                                                                                                                                                                                                                                                              |
| Portability      | Runs on SQLite (dev/tests) and MySQL 8 (production) per ADR-0007 rules                                                                                                                                                                                                                                                                                 |
| Environments     | One shared staging environment on the vendor's own server, with test data only (no real customer data); every feature is verified on staging before it is released; client installs run tagged releases only                                                                                                                                           |
| Availability     | Single VPS at S1; RPO and RTO are defined with the backups in Phase 2                                                                                                                                                                                                                                                                                  |
| Accessibility    | Keyboard-usable forms and board actions; WCAG 2.1 AA contrast with brand colours (contrast checked when colours are set)                                                                                                                                                                                                                               |

## Out of scope

From SOW section 7, for every phase:

- Redesign or rebuild of the client's website (only form connections are included).
- Running or managing ad campaigns.
- Native iOS and Android apps in the app stores.
- A full online shop or e-commerce checkout.
- Inventory purchasing from suppliers and warehouse management.
- Payroll, technician timesheets and vehicle fleet maintenance.
- Third-party subscription and usage fees (SMS, email, messaging, payments, accounting, hosting) - billed to the client.
- Any feature not listed in the SOW feature table; new requests go through a written change request.

Also out of this requirement: multi-tenancy/SaaS (ADR-0004) and the
per-client extension composition tooling (ADR-0006), unless the first client
needs an extension.

## Open questions

Still open (for the client unless noted):

- PayPal (A4): does the first client need PayPal in Phase 1, or can it wait for 1.x? - _asked 2026-12-10, answer: pending_
- Invoice trigger default for the first client: deal won or job completed? - _asked 2026-12-10, answer: pending_
- Issue invoices automatically or create them as drafts for review first? - _asked 2026-12-10, answer: pending_
- Performance reference volumes above are proposals; confirm or adjust (user). - _asked 2026-12-10, answer: pending_
- Handover items (admin training, user guide, how-to videos): who produces them, and is a user guide in `docs/guides/` wanted? (user) - _asked 2026-12-10, answer: pending_
- Interim data protection until Phase 2 backups (C1): which approach does the client accept? - _asked 2026-12-10, answer: pending_
- SMS provider (C2): which provider and sender ID, when the client wants SMS? - _asked 2026-12-10, answer: deferred until the client chooses a provider; answered 2026-12-30 by the user: Twilio, see [DES-0034](../designs/DES-0034-sms-and-phone-calls.md)_

Resolved:

- Ad-platform app ownership - _answered 2026-12-10 by the user: one Meta app per client (each client's own app, App Review and business verification)._
- Mailbox provider and OAuth ownership - _answered 2026-12-10 by the user: Google Workspace first (Gmail adapter in Phase 1), contract kept open for Microsoft 365. Assumption: the Google OAuth app is client-owned per install, following the Meta pattern; as an "internal" app in the client's Workspace it avoids Google's restricted-scope verification._
- SMS in Phase 1 - _answered 2026-12-10 by the user: email-only at first; keep the SMS channel contract so an adapter can be added later (C2)._
- Customer acknowledgement channel - _answered 2026-12-10 by the user: email now; SMS when an SMS adapter is configured._
- Receipt email in Phase 1 - _answered 2026-12-10 by the user: yes (A2)._
- Lead export in Phase 1 - _answered 2026-12-10 by the user: yes (A1)._
- Self-registration - _answered 2026-12-10 by the user: off; invitation only (A3)._
- Staging - _answered 2026-12-10 by the user: exactly one staging environment, on the vendor's own server; every feature is tested there before release to client installs._
- Backup retention and RTO - _answered 2026-12-10 by the user: backups move to Phase 2 (C1); retention and RTO are decided in Phase 2._
- 2FA per role - _answered 2026-12-26 by the user: required for Owner and Admin; optional for the others. An Owner can change it per role._
- Erasing personal data - _answered 2026-12-26 by the user: yes, in 1.0.0. What goes and what stays is in DES-0013 (approved 2026-12-26)._

## Change history

- 2026-12-10 - created by project-manager from the first client's SOW (2026-11-14).
- 2026-12-10 - project-manager applied the user's answers: #68 moved to Phase 2; SMS items email-first behind the SMS contract; Google Workspace mailbox first; per-client Meta and Google apps; `PaymentGateway` open for Stripe and PayPal; additions A1-A4; one vendor staging environment; added "Changes from the SOW requiring client sign-off" (C1-C6); Phase 1 recounted to 41 SOW features. Status stays `draft`.
- 2026-12-10 - approved by the user.
