---
id: TASK-0092
title: Send templated emails to customers
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [71]
depends_on: [TASK-0052, TASK-0091]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0008]
tags: [m2, communications, email]
---

# TASK-0092: Send templated emails to customers

## Description

Plan row #71. `SendCustomerMessage`, used by quotes, invoices, receipts and reminders. The plan had no row of its own for it. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) (Sending).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #71. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41, #45, #53.

## Acceptance criteria

- [x] `SendCustomerMessage` renders a template, stores the message and sends it by queued email, with attachments; the same idempotency key never sends twice.
- [x] A contact without an email address gives a `skipped` message and a timeline entry that says why.
- [x] The timeline shows the message on the deal; only a message sent by a person counts as contacting the customer.
- [x] Failed sending is retried, then the message is `failed` with a reason without secrets.
- [x] The automation action `communications.send_customer_message` and the condition `communications.contact_reachable` exist.
- [x] Messages move when contacts are merged, and a contact with messages cannot be deleted.

## Implementation notes

- Files/areas: `app/Modules/Communications/Actions/SendCustomerMessage.php`.
- The SMS channel is plan row 91 (M3); the choice of channel is prepared for it.
- Depends on: [TASK-0052](TASK-0052-timeline-backend.md), [TASK-0091](TASK-0091-template-library-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - unblocked: TASK-0052 and TASK-0091 built (`in-review`); moved to `todo`.
- 2026-12-23 - main session - built `SendCustomerMessage`, the job `SendCustomerEmail`, the timeline types, the automation step and condition, the merge participant and the deletion guard; migration `2026_12_23_140000` adds `html` and `attachments`. Design changes recorded in DES-0008. Checked with a throwaway test (a full email with attachment through a queue worker, the same key twice, a caller that rolls back, three reasons to skip, retries and failure without the mail server's text, a missing file, a bad address, the automation step, merge and deletion); deleted. Gate: 1608 tests, Larastan, Pint, `vp check` and `tsc` pass. No email went through a real mail server; two senders with the same key at once were not tried on MySQL. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Communications/`: `Actions/SendCustomerMessage.php`, `Data/OutgoingMessage.php`, `Data/MessageAttachment.php`, `Jobs/SendCustomerEmail.php`, `Mail/CustomerEmail.php`, `Queries/ActiveTemplate.php`, `Queries/ContactReachability.php`, `Automation/SendCustomerMessageStep.php`, `Automation/ContactReachable.php`, `Access/MessagesOfMergedContact.php`, `Access/ContactsWithMessages.php`.

Notes for the next tasks:

- The caller authorises the sender. Pass `sender` only for a person: it makes the email count as contacting the customer.
- Look at the returned status: `skipped` has the reason in `error`. `ContactReachability::isReachable()` answers the same question before sending, for the send dialog.
- Attach a stored PDF with `new MessageAttachment($path, $document->fileName())`, the path from `StoreDocument`.
- Leave out the idempotency key when a person sends again; use one for everything automatic (receipt: `billing.receipt:payment:<id>`).
- The optional message of the send dialog (TASK-0098, TASK-0099) has no place in the email yet; add it as a merge field or a block above the text.
- An email a person sent that later fails has already counted as the first contact with the customer.
