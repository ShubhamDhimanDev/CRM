---
id: DES-0036
title: WhatsApp chats and conversion events to Meta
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
        DES-0004,
        DES-0007,
        DES-0008,
        DES-0013,
        DES-0014,
        TASK-0360,
        TASK-0361,
        TASK-0362,
        TASK-0363,
    ]
superseded_by:
tags: [whatsapp, meta, integrations, privacy, phase-2]
---

# DES-0036: WhatsApp chats and conversion events to Meta

## Context & goals

Two features of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md):

- **#11** Messaging inbox, WhatsApp Business first: a chat creates or updates a lead, and staff
  answer in the CRM.
- **#10** Conversion events: Meta is told which leads of its ads became qualified or bought.

Both are off until an account is connected. No account exists yet, so everything was tried
with simulated messages and answers of Meta only.

## Options considered

| Question        | Chosen                                  | Not chosen, and why                                         |
| --------------- | --------------------------------------- | ----------------------------------------------------------- |
| WhatsApp access | Meta's Cloud API directly               | A reseller: another company that reads the chats, and a fee |
| Chat storage    | Own tables `chats`, `chat_messages`     | The email threads: a chat has no subject, addresses or HTML |
| Events to Meta  | From the server, on changes of the deal | A pixel on the website: sees no sales and tracks visitors   |
| Switch          | Own switch, off, besides the connection | On with the connection: nobody would decide about the data  |

## The inbox

- A message comes through the signed webhook of
  [DES-0004](DES-0004-integration-adapters-webhooks.md). It is stored once, whatever Meta repeats.
- A chat belongs to one customer on one of our numbers. The customer is known by phone number
  or by the id WhatsApp gives, because customers may hide their number.
- The contact is found by phone number or made. A known contact is not changed.
- **When a chat is a lead:** when the contact has no open deal, and either never had one, or
  came through an ad, or the last deal closed at least 30 days ago (Admin, Repeat leads;
  0 to 365). Otherwise the chat is linked to the single open deal.
- The lead source WhatsApp is created by the first message. Switched off, chats still come in,
  but make no leads.
- **24 hours:** WhatsApp allows free text until 24 hours after the last message of the customer.
  After that only a template that Meta approved. The page says until when.
- Delivered, read and not delivered are shown. When Meta gave no clear answer, the message is
  not sent again, because the customer could get it twice; a later report corrects it.
- Photos and files of customers up to 25 MB are copied to the private disk. Pictures, audio and
  video are shown, everything else is only a download.
- The first person to answer counts as the first contact of the lead, like an email does.
- Staff who look after the customer get one alert per chat until somebody reads it.

## Conversion events

| Event     | When                                                            | Name at Meta                     |
| --------- | --------------------------------------------------------------- | -------------------------------- |
| Lead      | A lead from an ad of Meta comes in                              | `Lead`, WhatsApp `LeadSubmitted` |
| Qualified | Its deal first reaches one of the stages chosen in the settings | `QualifiedLead`                  |
| Purchase  | Its deal is won                                                 | `Purchase`                       |

**What is sent**, and only about customers who came from an ad on Facebook, Instagram or
WhatsApp: the event and its time, email address and phone number as a hash, the number of the
lead or ad click at Meta, and value and currency of a won deal. For WhatsApp ads the hashes are
left out. Names, addresses, messages, notes and items are never sent. The settings page says the
same in plain words.

- **Off by default.** The switch is under Admin, Leads, Conversion events, with its own
  permission. Whether to use it is the decision of the business; consent may be needed.
- Switching it on sends nothing about the past.
- Each event goes once per deal. The switch, the connection and erasing are checked again just
  before sending.
- A hash is not anonymous: Meta can match it with its users.

## Database schema

| Table            | Column                                       | Type     | Null | Index / FK                              | Notes                                  |
| ---------------- | -------------------------------------------- | -------- | ---- | --------------------------------------- | -------------------------------------- |
| `chats`          | `channel`, `account_id`                      | string   | no   | unique with `customer_id`, with `phone` | Which of our numbers                   |
| `chats`          | `customer_id`, `phone`, `profile_name`       | string   | yes  |                                         | Who writes, as the channel says        |
| `chats`          | `contact_id`                                 | bigint   | no   | FK, index with `last_message_at`        |                                        |
| `chats`          | `context_type`, `context_id`                 | morph    | yes  | index                                   | The deal it is about                   |
| `chats`          | `unread_count`                               | integer  | no   |                                         |                                        |
| `chats`          | `last_message_at`, `last_inbound_at`         | datetime | mix  | index with `done_at`                    | The 24 hours count from the second one |
| `chats`          | `done_at`, `lead_captured_at`                | datetime | yes  |                                         |                                        |
| `chat_messages`  | `chat_id`, `direction`, `kind`               | mixed    | no   | FK, index with `occurred_at`            |                                        |
| `chat_messages`  | `text`, `file`, `ad`, `template`             | text     | yes  |                                         | Encrypted                              |
| `chat_messages`  | `provider_message_id`, `idempotency_key`     | string   | yes  | unique                                  | Nothing is stored or sent twice        |
| `chat_messages`  | `status`, `error`, `sent_by`, `attempted_at` | mixed    | yes  | FK                                      | Of our own messages                    |
| `ad_conversions` | `deal_id`, `platform`, `event`               | mixed    | no   | unique together, FK                     | No customer data                       |
| `ad_conversions` | `status`, `error`, `occurred_at`, `sent_at`  | mixed    | mix  |                                         | queued, sent, failed, skipped          |

## Application structure

- **Communications** has the inbox and knows only the contract `ChatProvider`. **Integrations**
  has the WhatsApp adapter. **Leads** listens to `ChatMessageReceived` and makes the lead. A
  second channel, such as Messenger, is another adapter.
- **Leads** decides about events (`PlanAdConversion`) and knows only the contract
  `AdConversions`; the adapter `MetaConversions` hashes and sends.
- Statuses of messages can come in any order and never go backwards.

## Request / data flow

1. Meta calls the webhook. The signature is checked, the call stored, the answer given.
2. A queued job stores the messages, then files are fetched and a lead is made.
3. An answer is stored, then sent by a queued job. Reports of Meta update it.

## Authorization

`communications.chat.use`, by default for Admin, Manager and Agent, together with the right to
see the contact. `leads.conversions.update` for the switch, by default for Admin. For Claude
([DES-0014](DES-0014-claude-admin-mcp-server.md)) answering a customer is a sensitive action, and
files of customers are left out.

## Personal data

Chats, texts and files are deleted when the contact is erased, and move when contacts are
merged. A contact with chats cannot be deleted, only erased.
See [Privacy and personal data](../guides/privacy-and-personal-data.md).

## Costs

The CRM adds none. Meta charges the business for templates and, since 1 October 2026, for
answers within the 24 hours after a free amount per number and month. Prices depend on the
country and change; check them at Meta before connecting.

## Performance & scale

The list is paged and reads one row per chat with its last message. The page asks for news every
few seconds while it is open.

## Open questions

- Does the user want conversion events at all? It shares customer data with Meta.
- Not built: sending photos and files, writing first to somebody who never wrote, telling the
  customer that staff read a message.
- Nothing was tried with a real number, a real template or a real dataset.
