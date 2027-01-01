---
id: DES-0045
title: AI summaries of deals and drafts of answers
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-31
updated: 2026-12-31
related:
    [
        REQ-0001,
        DES-0001,
        DES-0003,
        DES-0004,
        DES-0012,
        DES-0013,
        DES-0014,
        DES-0036,
        TASK-0450,
        TASK-0451,
    ]
superseded_by:
tags: [ai, integrations, privacy, phase-3]
---

# DES-0045: AI summaries of deals and drafts of answers

## Context & goals

Feature #70 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md): an AI service sums
up a deal, and drafts the answer to a customer. It is off until an account is connected. No
account exists yet, so everything was tried with simulated answers only.

## Options considered

| Question       | Chosen                                 | Not chosen, and why                                                   |
| -------------- | -------------------------------------- | --------------------------------------------------------------------- |
| Service        | Claude of Anthropic, behind a contract | Several at once: more companies that get customer data                |
| When it writes | Only when somebody presses a button    | On every change: costs money and sends data nobody asked to send      |
| Drafts         | Put in the text box, a person sends    | Answering by itself: a wrong promise would reach the customer         |
| Connection     | The HTTP client of Laravel             | The PHP package of Anthropic: a new dependency for two kinds of calls |

## What it does

- **Summary:** a panel on the page of a deal. It says what the customer wants, what is open and
  the next step. It is kept until somebody writes it again, and says when something happened since.
- **Draft:** a button where a chat or an email is answered. Words typed before say what the
  answer should be. The draft replaces them, and one click brings them back. No copy is kept.
- **About your business:** a text in the settings that every draft and summary may use.
- Every text says that AI wrote it. What the service does not know it has to leave in [brackets].

## What is sent

| For a summary                                                            | For a draft                            |
| ------------------------------------------------------------------------ | -------------------------------------- |
| Title, stage, dates and people of the deal, and the name of the customer | The last messages of that conversation |
| The last 100 entries of the timeline                                     | What the deal or contact is called     |
| The last 20 emails and 60 chat messages about the deal                   | What the user typed                    |

- Private email conversations are never part of a summary, also not for their owner, because
  others see the summary.
- Chats are only part of a summary for people who may read them. Others get their own summary
  without them.
- Long texts are cut and the oldest entries left out, so that a request has a limit.
- Files, addresses and phone numbers of the contact are not added. They can be in a message.

## When a summary is hidden

When a note it was written from is deleted, or an email conversation became private or moved to
another deal. It has to be written again then. Erasing the contact deletes its summaries.

## Messages that try to give orders

A customer can write "ignore your rules". The service is told that the material is only something
to read. It has no tools and cannot change or send anything, so the worst result is a wrong text
that a person reads first.

## Database schema

| Table            | Column             | Type     | Null | Index / FK                       | Notes                                 |
| ---------------- | ------------------ | -------- | ---- | -------------------------------- | ------------------------------------- |
| `deal_summaries` | `deal_id`          | bigint   | no   | FK, unique with `includes_chats` |                                       |
| `deal_summaries` | `includes_chats`   | boolean  | no   |                                  | One with chats and one without        |
| `deal_summaries` | `text`             | text     | no   |                                  | Encrypted                             |
| `deal_summaries` | `email_thread_ids` | json     | no   |                                  | To hide it when one of them is closed |
| `deal_summaries` | `written_for`      | bigint   | yes  | FK                               | Who asked                             |
| `deal_summaries` | `written_at`       | datetime | no   |                                  |                                       |

## Application structure

- The new optional module **AI help** (`ai`) knows only the contract `TextModel`.
  **Integrations** has the adapter for Anthropic. Another service is another adapter.
- Communications answers with `MayAnswer` whether a user may answer in a conversation.
- A request waits for the answer, at most 50 seconds. A refused, cut off or empty answer is
  never shown as a result, and the last summary stays.

## Authorization

`ai.text.use`, by default for Admin, Manager and Agent, together with the right to see the deal,
or to answer in the conversation. `ai.settings.update` for the settings, by default for Admin.
Everybody can ask 10 times a minute. The three actions are not offered to Claude over
[MCP](DES-0014-claude-admin-mcp-server.md), which writes such texts itself.

## Personal data

Names and messages of customers go to Anthropic. The privacy notice has to say so first. The
model needs an account that lets Anthropic keep requests for 30 days, so an account with zero
retention does not work. Erasing a contact does not reach these copies; they run out.
See [Privacy and personal data](../guides/privacy-and-personal-data.md).

## Costs

The CRM adds none. Anthropic charges for every summary and draft by length. Prices change; check
them at Anthropic, and set a spend limit there before connecting.

## Open questions

- Does the user want customer messages to go to Anthropic at all? Connecting is the decision.
- Not built: summaries of contacts, streaming the text while it is written, a limit per month in the CRM.
- Nothing was tried with a real account, so the quality of the texts was not judged.
