---
id: TASK-0091
title: Build the message template library
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [71]
depends_on: [TASK-0085]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0008, DES-0006]
tags: [m2, communications, templates]
---

# TASK-0091: Build the message template library

## Description

Plan row #71. Email and SMS texts as editable data with merge fields. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) (Templates and merge fields).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #71. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #53.

## Acceptance criteria

- [x] Modules register templates (`TemplateRegistry`) and merge fields (`MergeFieldProviderRegistry`); Communications provides `brand.*` and `contact.*`, Leads `deal.*` and `lead.*`.
- [x] Only `{{ namespace.field }}` with an optional fallback is accepted; saving refuses unknown fields and broken tags and names the tag.
- [x] Rendering formats dates and money for the install, escapes values, and puts email text in the branded layout; nothing entered by an admin is run as code.
- [x] A preview renders with sample values or with a real record the user may see.
- [x] The pack section `templates` seeds texts only when missing; the packs ship `quote_sent`, `invoice_sent`, `payment_receipt` and `invoice_overdue`.
- [x] Editing needs `communications.template.update` and is audited.

## Implementation notes

- Files/areas: `app/Modules/Communications/`, `app/Modules/Platform/Packs/`.
- Templates for bookings and the acknowledgement come with their M3 tasks.
- Depends on: [TASK-0085](TASK-0085-communications-catalogue-schema.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - unblocked: TASK-0085 built (`in-review`); moved to `todo`.
- 2026-12-23 - main session - built `TemplateRegistry`, `MergeFieldProviderRegistry`, the tag parser, `RenderTemplate`, `PreviewTemplate`, `SaveMessageTemplate`, the pack section `templates` with four texts in the packs `generic` and `mobile-service`, and the merge fields `brand`, `contact`, `deal`, `lead`, `quote`, `invoice` and `payment`. Quotes and Billing already register their templates and fields here, so the texts can be checked and seeded. Design changes recorded in DES-0008. Checked with a throwaway test (both packs, a second run keeps an edited text, a real quote, a receipt, hostile customer names, 12 wrong texts, permission, audit, preview, switched-off modules); deleted. Gate: 1608 tests, Larastan, Pint, `vp check` and `tsc` pass. Not sent through a mail server or looked at in a mail program. A preview with a real quote or invoice is refused until those models have a policy (TASK-0097, TASK-0104). Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Communications/`: `Contracts/TemplateRegistry.php`, `Contracts/MergeFieldProviderRegistry.php`, `Contracts/MergeFieldProvider.php`, `Data/MergeText.php`, `Data/TemplateDefinition.php`, `Queries/RenderTemplate.php`, `Queries/EmailBody.php`, `Queries/MergeValueFormatter.php`, `Queries/PreviewTemplate.php`, `Actions/SaveMessageTemplate.php`, `Actions/MessageTemplateRules.php`, `Database/PackSeeders/TemplatesSeeder.php`, `MergeFields/`.
- `app/Modules/{Leads,Quotes,Billing}/MergeFields/`, `app/Modules/Billing/Data/ReceivedPayment.php`, `resources/views/mail/messages/customer.blade.php`, `app/Modules/Platform/Packs/{generic,mobile-service}/templates.php`.

Notes for the next tasks:

- Sending (TASK-0092): load the active `MessageTemplate` of the key and channel, then `RenderTemplate::handle($key, $channel, $text->subject, $text->body, $definition->recordsFor($quote))`. `RenderTemplate` does not check `is_active`; the sender does.
- A receipt adds the payment: `[...$definition->recordsFor($invoice), 'payment' => new ReceivedPayment(...)]`. Without it, rendering throws.
- `quote.accept_url` and `invoice.view_url` print the active public link; issue it before rendering, otherwise the button in the email leads nowhere. The purposes are `Quote::LINK_PURPOSE` and `Invoice::LINK_PURPOSE`.
- The editor (TASK-0093): `TemplateRegistry::available()` lists the templates, `MergeFieldProviderRegistry::provider($namespace)::fields()` the fields to insert. Errors come back on `name`, `subject` and `body`. Show the preview HTML in a sandboxed `iframe`.
- Bookings (M3) add their fields and templates the same way, and their texts to the packs.
