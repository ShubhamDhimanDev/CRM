---
id: DES-0033
title: Email campaigns and the consent to marketing emails
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-30
updated: 2026-12-30
related:
    [
        REQ-0001,
        DES-0001,
        DES-0003,
        DES-0005,
        DES-0007,
        DES-0008,
        DES-0014,
        DES-0025,
        TASK-0330,
        TASK-0331,
    ]
superseded_by:
tags: [email, campaigns, privacy, phase-3]
---

# DES-0033: Email campaigns and the consent to marketing emails

## Context & goals

Feature #56 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md), "Bulk email
and SMS campaigns to filtered lists": the email part. SMS waits for a provider. Unsubscribe
links and open tracking come from [DES-0025](DES-0025-follow-up-emails.md).

The first client is in Australia, whose Spam Act asks for consent before a marketing email.

## The consent rule

**A campaign goes only to customers who agreed to marketing emails.** This is the default we
chose, not a decision of the user; it waits for their word. Nobody who is in the CRM when it
is upgraded has a consent, so campaigns reach nobody until consents are noted.

- A consent belongs to a contact **and** an address, with its source, the wording as proof
  and the time. Another address needs its own.
- It comes from the contact page (staff write how the customer agreed), a tick box in a
  website form (field target `marketing.consent`), or a column of a contact import. Only a
  clear yes counts. An unfinished form gives none.
- Unsubscribing withdraws it, on every contact with the address. Switching follow-up emails
  on again does not bring it back.
- Nothing is noted for somebody who unsubscribed, whatever a form or file says.
- Merging moves it, unless one of the two contacts unsubscribed. Erasing deletes it.
- Other follow-up emails (reviews, reminders, sequences) keep the rule of DES-0025.

## Database schema

| Table                | Column                                                    | Type         | Null | Index / FK                    | Notes                                     |
| -------------------- | --------------------------------------------------------- | ------------ | ---- | ----------------------------- | ----------------------------------------- |
| `marketing_consents` | `contact_id`                                              | bigint       | no   | FK, index with `withdrawn_at` |                                           |
| `marketing_consents` | `email`                                                   | string(255)  | no   | index                         | Normalised address                        |
| `marketing_consents` | `source`                                                  | string(12)   | no   |                               | staff, form or import                     |
| `marketing_consents` | `wording`                                                 | string(500)  | yes  |                               | What the customer agreed to, or how       |
| `marketing_consents` | `created_by`                                              | bigint       | yes  | FK                            |                                           |
| `marketing_consents` | `given_at`, `withdrawn_at`                                | datetime     | mix  |                               | Withdrawn ones stay as a record           |
| `email_campaigns`    | `name`, `subject`, `body`                                 | string, text | no   |                               | Markdown with merge fields                |
| `email_campaigns`    | `filters`                                                 | json         | no   |                               | Filters of the list `contacts.contacts`   |
| `email_campaigns`    | `status`                                                  | string(12)   | no   | index                         | draft, scheduled, sending, paused, sent   |
| `email_campaigns`    | `pause_reason`                                            | string(255)  | yes  |                               | Only when the CRM paused it               |
| `email_campaigns`    | `scheduled_at`, `started_at`, `resumed_at`, `finished_at` | datetime     | yes  |                               |                                           |
| `email_campaigns`    | `last_contact_id`                                         | bigint       | no   |                               | How far the sending is                    |
| `email_campaigns`    | `created_by`, `sent_by`                                   | bigint       | yes  | FK                            | Who sends decides which contacts are seen |

The emails are `customer_messages` about the campaign (`communications.campaign`), with no
sender, so they do not count as a contact by staff.

## Application structure

- `CampaignAudience` is the only place that decides who gets a campaign. The count on the
  page and the sending use the same query.
- `SendDueCampaigns` runs every minute (`communications:send-campaigns`). It reads filters and
  consent again each time, so who withdraws before their turn gets nothing.
- One email per address: the idempotency key of the message holds the campaign and a hash of
  the address.
- Contacts may not depend on Communications, so the import column comes in through the
  contract `ContactImportExtension` of Contacts.

## Request / data flow

1. Draft: name, filters, subject, text. The page counts who gets it and why others do not.
2. A test goes to the user's own address, with sample values, and is not kept.
3. Send now or at a time in the timezone of the business. The business needs a phone number,
   email address or website in its settings, which the email shows with the unsubscribe link.
4. The campaign can be paused and go on. A scheduled one can be taken back to a draft.
5. The results: sent, opened, unsubscribed, not delivered. A sent campaign can be copied.

A campaign pauses itself and says why when a filter no longer works, its sender was
deactivated or lost the permission, or 20 emails in a row failed. It never goes to more people
than the filters said.

## Authorization

`communications.campaign.send` for the pages, by default for Admin. The audience is what the sender may
see of the contacts. Noting a consent needs the right to change the contact. For Claude
([DES-0014](DES-0014-claude-admin-mcp-server.md)) sending, testing, pausing, deleting and
consent are sensitive actions.

## Performance & scale

All campaigns together keep to a number of emails per hour (Admin, Reviews and tracking;
500 by default, 10 to 3,600), spread over the minutes. 5,000 emails take ten hours at 500.

## Open questions

- The consent rule itself: consent beforehand for everybody, or also customers who bought
  something before ("inferred consent")? The user decides, best with the client's adviser.
- SMS campaigns need a provider.
- Clicks on links are not counted.
- Filters see the contact only, not its deals, jobs or vehicles.
- A lead import has no consent column yet; the contact import has.
