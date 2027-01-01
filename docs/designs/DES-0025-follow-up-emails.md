---
id: DES-0025
title: Follow-up emails, unsubscribe and open tracking
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-29
updated: 2026-12-31
related:
    [
        REQ-0001,
        DES-0001,
        DES-0008,
        DES-0010,
        DES-0014,
        TASK-0250,
        TASK-0251,
        TASK-0252,
        TASK-0253,
    ]
superseded_by:
tags: [email, automation, privacy]
---

# DES-0025: Follow-up emails, unsubscribe and open tracking

## Context & goals

Features #55, #57, #54 and #36 of
[REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md): unsubscribe and open
tracking, a review request after a job, email sequences on stage changes and a win-back
email. All of them are built on the rules and templates of
[DES-0008](DES-0008-automation-notifications-templates-timed-jobs.md).

## Two kinds of email

- **Emails about an order:** quotes, invoices, receipts, bookings, the automatic answer.
  They are always sent and have no unsubscribe link.
- **Follow-up emails:** review requests, sequences and win-back emails. The template says
  so (`isMarketing`). They end with the name of the business and an unsubscribe link,
  which an admin cannot take out of the text. They are never an SMS.

## Unsubscribe

- The link has a random token of the email. Opening the page changes nothing, because mail
  filters open every link; the button does. Mail programs with their own button post to
  the same address (RFC 8058).
- `marketing_opt_outs` holds the contact and a hash of the address, so the choice counts
  for every contact with the address and outlives a merge and the erasure of the contact.
- `SendCustomerMessage` checks it for every sender, and the queued job once more.
- Staff switch the emails off or on again on the contact page.

## Open tracking

A picture of one pixel in emails the CRM sends to customers by itself; not in those staff
write from their mailbox. The first opening goes on the timeline, later ones are counted.
It is a hint: Apple Mail and Gmail may load pictures by themselves, others never do. It is
on by default and can be switched off.

## Review request

Rule `scheduling.review_request` of the mobile-service pack: one day after a job is done,
at 10:00. Every customer is asked, not only the happy ones, because Google and consumer law
do not allow a choice. Nobody is asked while the link is empty.

## Win-back

Rule `leads.win_back` of the generic pack: 30 days after a deal was lost, at 10:00. The
conditions are checked again right before it is sent. The lost reasons that are left out
(`spam`, `out_of_area`) stand in the pack.

## Email sequences

- `email_sequences` (name, stage, stops on reply, on or off, archived) and
  `email_sequence_emails` (waiting time, time of day, subject, text). They are in Leads,
  which knows both deals and customer messages.
- Each sequence writes one automation rule, `leads.email_sequence_<id>`, so the engine
  plans, stops and logs its emails. `AutomationRegistry::manageRules()` keeps these rules
  off the rules page.
- Every email waits from the moment the deal entered the stage. A deal that comes back
  starts again, without the emails it had.
- The text is read when the email is sent, so a correction counts for emails that wait.
  New waiting times count for deals that enter from then on.
- The trigger listens to the interface `DealEnteredStage` of the deal events.

## Authorization & tenancy

| Permission                       | Default roles |
| -------------------------------- | ------------- |
| `leads.email_sequence.update`    | Admin         |
| `communications.settings.update` | Admin         |

Who may change a contact may switch its follow-up emails off and on.

For Claude ([DES-0014](DES-0014-claude-admin-mcp-server.md)) adding a deal, moving it and
opening it again are sensitive now, because a sequence may write to the customer.

## Open questions

- Delivery tracking (delivered, bounced, spam): built in [DES-0039](DES-0039-email-delivery-tracking.md).
- Consent: the CRM writes to its own customers and enquirers until they unsubscribe. Consent
  given beforehand is recorded since [DES-0033](DES-0033-email-campaigns.md), and only email
  campaigns ask for it.
- A reply stops a sequence only when it reaches a connected mailbox.
