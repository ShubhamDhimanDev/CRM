---
id: DES-0039
title: Delivered and bounced emails through an email service
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-31
updated: 2026-12-31
related: [REQ-0001, DES-0004, DES-0008, DES-0025, DES-0033, DES-0034, TASK-0390]
superseded_by:
tags: [email, postmark, tracking, phase-2]
---

# DES-0039: Delivered and bounced emails through an email service

## Context & goals

The part of feature #55 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md) that
[DES-0025](DES-0025-follow-up-emails.md) left open. A mail server only says that it took an
email; what became of it, only an email service reports.

**Postmark is a choice of the developer, not of the user yet.** It is an adapter, so another
service needs a new adapter and no change elsewhere. Built and tested with simulated answers and
reports. Without a connection emails go through the mail server of `.env` as before.

## Decisions

| ID  | Decision                                                                                      | Reason                                                                            |
| --- | --------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| E1  | Communications knows the contract `EmailService`; Postmark is an adapter                      | [DES-0004](DES-0004-integration-adapters-webhooks.md) I1                          |
| E2  | Connecting the service also sends the emails to customers through it, over https              | Only its own emails can be reported; many servers block the ports for mail        |
| E3  | Emails to staff, invitations and sign-in links stay on the mail server of `.env`              | They work before anything is connected; nobody needs their report                 |
| E4  | An address that is wrong for good is written to no more, by any email, until a user allows it | Writing on harms the reputation of the sender; an SMS still goes out where it can |
| E5  | A full mailbox or a blocked email only marks that email                                       | The next one may arrive                                                           |
| E6  | A bounce counts after "delivered" too                                                         | Some mail servers take an email first and return it later                         |
| E7  | A spam complaint and Postmark's own unsubscribe link end all follow-up messages               | Same wish as unsubscribing in the CRM                                             |
| E8  | A report has to name the email by its reference **and** its address                           | Two installs with one Postmark server have the same references                    |

## Database schema

| Table               | Column                | Type        | Null | Index / FK | Notes                       |
| ------------------- | --------------------- | ----------- | ---- | ---------- | --------------------------- |
| `customer_messages` | `bounced_at`          | datetime    | yes  |            | The status is `failed` then |
| `customer_messages` | `complained_at`       | datetime    | yes  |            | The status stays            |
| `bounced_addresses` | `email`               | string(255) | no   | unique     | Normalised                  |
| `bounced_addresses` | `reason`              | string(255) | no   |            | In words for staff          |
| `bounced_addresses` | `customer_message_id` | bigint      | yes  | FK         | The email that came back    |

`delivered_at` exists since [DES-0034](DES-0034-sms-and-phone-calls.md). Erasing a contact
deletes the bounced addresses of its emails.

## Request / data flow

1. `HandOverEmail` gives an email to the service in use, with `message-<id>` as reference.
   Follow-ups and campaigns go in Postmark's broadcast stream, all others in the transactional one.
2. Postmark posts reports to `/webhooks/postmark`. It signs nothing, so the proof is a password
   the admin makes up and enters in both places (basic auth over https).
3. Delivered: the time is noted and shown on the quote, invoice, credit note and timeline.
4. Came back: the email is `failed` with the reason, and whoever sent it is told, else the owner
   of the deal. The contact page says so, with a button to allow the address again, which also
   lifts the block at Postmark. A corrected address works at once.
5. A campaign shows how many arrived, came back and were marked as spam, without alerts, and
   leaves out addresses that are known to be wrong.

## Authorization

Who may change a contact may allow its address again. For Claude
([DES-0014](DES-0014-claude-admin-mcp-server.md)) that is a sensitive action.

## Open questions

- The user has to confirm Postmark or name another service.
- Postmark adds its own unsubscribe link to emails in a broadcast stream, next to the one of the
  CRM. Both work. Postmark can switch its own off on request; the CRM then has to send the
  unsubscribe headers itself, which the adapter leaves out now.
- Somebody who unsubscribed at Postmark and wants follow-ups again also has to be allowed in
  Postmark, under Suppressions.
- Emails staff write from their own mailbox are not tracked.
