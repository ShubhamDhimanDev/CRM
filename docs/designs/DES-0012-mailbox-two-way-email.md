---
id: DES-0012
title: Two-way email with a connected mailbox
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-26
updated: 2026-12-26
related:
    [
        TASK-0120,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0003,
        DES-0004,
        DES-0007,
        DES-0008,
        ADR-0003,
        ADR-0005,
        ADR-0007,
        ADR-0009,
    ]
amended_by: [TASK-0121, TASK-0122, TASK-0123]
superseded_by:
tags: [communications, mailbox, email, google, privacy]
---

# DES-0012: Two-way email with a connected mailbox

> **Approved 2026-12-26 by the user,** with the recommended answer to each of the
> seven [questions](#open-questions).

> **Amended 2026-12-26 while building
> [TASK-0121](../tasks/TASK-0121-mailbox-google-connection-sending.md),
> [TASK-0122](../tasks/TASK-0122-mailbox-inbound-sync.md) and
> [TASK-0123](../tasks/TASK-0123-mailbox-pages-composer.md):**
>
> - **Tables.** `mailboxes` is unique on (`user_id`, `address`) with one active row
>   per user, so a user who changes address keeps the emails of the old one. New
>   columns `catch_up_from` and `catch_up_page` remember how far reading again is
>   after a lost cursor. `email_threads.deal_id` is the morph `context`.
>   `emails.attempted_at` marks an email whose sending has no known outcome;
>   `reply_headers` also holds the `Reply-To` addresses, where answers go.
> - **Contract.** `MailboxProvider` also has `isConnected`, `connectUrl`,
>   `disconnect`, `findSent`, `position` and `since`.
> - **Finding a sent email.** The CRM adds a header `X-CRM-Email-Id` and looks for
>   it among the recently sent emails, instead of relying on the `Message-ID`. An
>   email whose fate stays unknown is marked failed and never sent twice.
> - **Reading.** 40 emails per run instead of 100; the next run starts right after.
>   An email that cannot be stored three times in a row is left out, so it does not
>   hold up the rest.
> - **OAuth.** `OAuthProvider` takes a PKCE verifier. A provider definition can say
>   that each user connects for themselves, which permission that takes and the page
>   to return to.
> - **Losing the connection.** Communications tells the owner of the mailbox;
>   Integrations alerts nobody about it. Platform has a new event
>   `UserDeactivated`, which ends the connections of that user.
> - **Private conversations** are decided by `ThreadAccess` instead of a policy,
>   because the Owner role passes every policy.
> - **Names.** `MoveThread` instead of `MoveThreadToDeal`. The formatted email is at
>   `/emails/{email}/content`, the lists at `/emails/of/{target}/{id}`.
> - **Not built:** deleting the emails when a customer asks for erasure. That
>   belongs to the question on [TASK-0144](../tasks/TASK-0144-privacy-checklist.md)
>   about making a person anonymous.

## Context & goals

Design for [TASK-0120](../tasks/TASK-0120-design-mailbox-two-way-email.md)
(plan rows 92 and 94, SOW #52, [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md)):

- a user connects their own Google Workspace mailbox;
- emails they write in the CRM leave from that mailbox;
- replies and emails of known contacts appear on the contact and deal;
- a connection that stops working is shown and its owner is told.

[DES-0004](DES-0004-integration-adapters-webhooks.md) already decided the
connection tables, the OAuth flow and that the Google app belongs to the
client. [DES-0008](DES-0008-automation-notifications-templates-timed-jobs.md)
covers templated messages (`customer_messages`), which keep going through the
mail server of the install.

Not in Phase 1: Microsoft 365 (#93, same contract), shared team mailboxes,
opening and click tracking, bulk email (#56).

## Decisions

| #   | Decision                                                                                                                                                                                                        | Why                                                                                                                                 |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| E1  | **Two Google scopes: `gmail.readonly` and `gmail.send`.** Never `gmail.modify`.                                                                                                                                 | The CRM must not be able to change or delete anything in a mailbox. `gmail.metadata` gives no text.                                 |
| E2  | **The Google app has the user type "Internal"** in the client's own Workspace.                                                                                                                                  | `gmail.readonly` is a restricted scope. Google exempts an app from verification when only people of the owning organisation use it. |
| E3  | **Only emails with a known contact are stored.** Of any other email the CRM reads sender, recipients and subject line for the comparison and forgets them; its text is never fetched.                           | A mailbox holds private email. The less is copied, the less can leak.                                                               |
| E4  | **An email is stored in its own tables, not in `customer_messages`.** Its texts are encrypted.                                                                                                                  | `customer_messages` is an outbound log of templates; an email has threads, recipients and an inbound side.                          |
| E5  | **The sync asks Google every 2 minutes** (history list from a stored cursor). No push messages.                                                                                                                 | Push needs a Google Pub/Sub project per client. Asking costs 2 of the 6,000 quota units a user has per minute.                      |
| E6  | **Inbound HTML is shown only inside a frame without rights,** from an address of its own with a strict content policy. Remote images stay off until the reader asks.                                            | Scripts cannot run, the page cannot be changed, and the sender does not learn that the email was read. It needs no new package.     |
| E7  | **An inbound email never counts as contacting the customer.** An email a user sends to a contact does, also one written in Gmail.                                                                               | First-response times measure what staff did (DES-0007 K7).                                                                          |
| E8  | **A connection belongs to one user.** Nobody else can connect, use or disconnect it; a user with `integrations.connection.manage` can only disconnect it. A deactivated user's mailbox is disconnected at once. | Sending as somebody else would falsify the record.                                                                                  |

## Domain model

```mermaid
erDiagram
    USER ||--o| MAILBOX : connects
    MAILBOX ||--o{ EMAIL_THREAD : holds
    EMAIL_THREAD ||--|{ EMAIL : has
    EMAIL_THREAD }o--|{ CONTACT : "is with"
    EMAIL_THREAD }o--o| DEAL : "is about"
```

The tokens stay in `integration_connections` (Integrations). Communications
never sees them: it asks the adapter to act for a user.

## Database schema

Communications owns all four tables.

| Table                  | Column                          | Type                        | Null | Index / FK                                          | Notes                                                                    |
| ---------------------- | ------------------------------- | --------------------------- | ---- | --------------------------------------------------- | ------------------------------------------------------------------------ |
| `mailboxes`            | `id`                            | bigint unsigned             | no   | PK                                                  |                                                                          |
| `mailboxes`            | `user_id`                       | foreignId -> `users.id`     | no   | unique; FK `restrictOnDelete`                       | One mailbox per user                                                     |
| `mailboxes`            | `provider`                      | string(50)                  | no   |                                                     | `google_workspace`                                                       |
| `mailboxes`            | `address`                       | string(255)                 | no   | index                                               | Lower case                                                               |
| `mailboxes`            | `status`                        | string(20)                  | no   | index (`status`, `synced_at`)                       | `active`, `disconnected`                                                 |
| `mailboxes`            | `sync_cursor`                   | string(191)                 | yes  |                                                     | Google history id                                                        |
| `mailboxes`            | `connected_at`, `synced_at`     | datetime                    | yes  |                                                     | Nothing older than `connected_at` is read (question 2)                   |
| `mailboxes`            | timestamps                      |                             |      |                                                     |                                                                          |
| `email_threads`        | `id`                            | bigint unsigned             | no   | PK                                                  |                                                                          |
| `email_threads`        | `mailbox_id`                    | foreignId -> `mailboxes.id` | no   | FK `restrictOnDelete`                               |                                                                          |
| `email_threads`        | `provider_thread_id`            | string(191)                 | yes  | unique (`mailbox_id`, `provider_thread_id`)         | Null until the first email of a new thread was sent                      |
| `email_threads`        | `deal_id`                       | unsigned bigint             | yes  | index (`deal_id`, `last_email_at`)                  | A morph `context`, as in `customer_messages`; not a key to Pipelines     |
| `email_threads`        | `subject`                       | string(255)                 | yes  |                                                     |                                                                          |
| `email_threads`        | `is_private`                    | boolean                     | no   |                                                     | See "Who can read it"                                                    |
| `email_threads`        | `last_email_at`                 | datetime                    | no   |                                                     |                                                                          |
| `email_threads`        | timestamps                      |                             |      |                                                     |                                                                          |
| `email_thread_contact` | `email_thread_id`, `contact_id` | foreignIds                  | no   | PK of both; index (`contact_id`, `email_thread_id`) | A merge moves the rows; a contact with emails cannot be deleted for good |
| `emails`               | `id`                            | bigint unsigned             | no   | PK                                                  |                                                                          |
| `emails`               | `email_thread_id`               | foreignId                   | no   | index (`email_thread_id`, `occurred_at`)            |                                                                          |
| `emails`               | `mailbox_id`                    | foreignId                   | no   | unique (`mailbox_id`, `provider_message_id`)        | Stops a second copy when the sync repeats itself                         |
| `emails`               | `provider_message_id`           | string(191)                 | yes  |                                                     | Null until sent                                                          |
| `emails`               | `message_id_hash`               | string(64)                  | yes  | index                                               | Hash of the `Message-ID` header: finds the copy in a colleague's mailbox |
| `emails`               | `direction`                     | string(10)                  | no   |                                                     | `inbound`, `outbound`                                                    |
| `emails`               | `from`, `to`, `cc`, `bcc`       | text, `encrypted:array`     | yes  |                                                     | Name and address                                                         |
| `emails`               | `reply_headers`                 | text, `encrypted:array`     | yes  |                                                     | `Message-ID` and `References`, to answer in the thread                   |
| `emails`               | `text`, `html`                  | mediumText, `encrypted`     | yes  |                                                     | At most 1 MB each; a longer one is cut and says so                       |
| `emails`               | `attachments`                   | json                        | yes  |                                                     | `{id, name, type, size}`; the files are not stored (question 4)          |
| `emails`               | `is_automatic`                  | boolean                     | no   |                                                     | Out-of-office and similar (`Auto-Submitted`)                             |
| `emails`               | `status`, `error`               | string(12), string(1000)    | yes  | index (`status`, `id`)                              | Outbound: `queued`, `sent`, `failed`                                     |
| `emails`               | `idempotency_key`               | string(64)                  | yes  | unique                                              | From the composer: a double click sends once                             |
| `emails`               | `sent_by`                       | foreignId -> `users.id`     | yes  | FK `restrictOnDelete`                               | Null for inbound                                                         |
| `emails`               | `occurred_at`                   | datetime                    | no   |                                                     | When it was sent or received                                             |
| `emails`               | timestamps                      |                             |      |                                                     |                                                                          |

Encrypted texts cannot be searched. The search finds emails by contact and
deal, not by words in them.

## Application structure

**Contract** `Communications\Contracts\MailboxProvider` (extends the sketch in
DES-0004, because the adapter needs to know whose mailbox it is):

| Method                                                  | Does                                                                                    |
| ------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| `key()`, `label()`, `isAvailable()`                     | As every contract; available while the client's Google app is entered and the module on |
| `send(int $userId, OutgoingEmail): SentEmail`           | Sends and returns message and thread id                                                 |
| `changes(int $userId, ?string $cursor): MailboxChanges` | Ids of new emails and the next cursor, or "cursor too old"                              |
| `envelope(int $userId, string $id): EmailEnvelope`      | Sender, recipients, subject, date; no text                                              |
| `email(int $userId, string $id): FetchedEmail`          | With texts and the list of attachments                                                  |
| `attachment(int $userId, string $id, string $part)`     | One file as a stream                                                                    |

The adapter is `Integrations\Adapters\Google\GmailMailbox` on the HTTP client,
with a `GoogleWorkspaceOAuth` next to it. No Google package is needed.
Integrations gets a hard dependency on Communications, as DES-0001 allows, and
reports a lost connection with `ConnectionStatusChanged`.

**Communications:** `Actions\{ConnectMailbox, DisconnectMailbox, SendUserEmail,
StoreEmail, MoveThreadToDeal, SetThreadPrivate}`, `Jobs\{SyncMailbox,
SendMailboxEmail}`, `Queries\{MatchParticipants, ThreadsOfRecord}`, command
`communications:sync-mailboxes`, events `InboundEmailReceived`,
`MailboxDisconnected`. A participant of the contact merge and a deletion guard,
as `customer_messages` have.

**Queues:** `integrations` for sync and sending. One sync per mailbox at a time.

## Request / data flow

### Connecting

1. The admin enters the client id and secret of the client's Google app once.
2. A user with `communications.mailbox.connect` opens Settings > Mailbox. The
   page says in plain words what is read and stored before the button to
   Google.
3. After consent (PKCE, offline access) the CRM stores the token, creates the
   mailbox with the current history id as its cursor, and starts.
4. The address must not be connected by another user.

### Reading

For each active mailbox, every 2 minutes:

1. Ask for the changes since the cursor; only added messages.
2. Leave out spam, trash, drafts and chats.
3. Read the envelope. Leave the email out unless one of its other participants
   is a contact (`email_normalized`). An email only among users of the CRM is
   left out even when one of them is also a contact.
4. Fetch the text of what remains and store it once (`mailbox_id`,
   `provider_message_id`).
5. Save the cursor after each page, never before.

Google keeps the history for about a week and sometimes less. When it no longer
knows the cursor (HTTP 404), the CRM takes the current history id first, then
lists every email since a day before `synced_at` and stores what is missing.

A wait or a quota answer (403, 429) is repeated later with growing pauses.

### Which contact and which deal

1. A known thread keeps its contacts and its deal.
2. Otherwise all contacts with a participating address. When several contacts
   share an address, the one with an open deal, then the one changed last.
3. The deal: the contact's only open deal. With none or several, the thread is
   shown on the contact only, and a user can move it to a deal.

The timeline gets one entry per email, on the contact and the deal: "Email
received: subject" or "Email sent: subject". An email two colleagues both got
gets one entry.

### Writing

From a contact or a deal: to, copy, subject, text, attachments (20 MB in all),
optionally started from a template. Answers join the thread: the thread id, the
headers `In-Reply-To` and `References`, and the same subject, as Google asks.

The email is stored as `queued` first and sent by a job. When it is unknown
whether Google accepted it, the job looks in the mailbox for its `Message-ID`
before it tries again. Whether Google keeps the `Message-ID` the CRM sets has to
be checked while building; if not, such an email is marked `failed` with "Check
your Sent folder" rather than sent twice.

Without a connected mailbox the composer says how to connect one. It does not
fall back to the mail server of the install.

### Disconnecting

By the user, by an admin, when the user is deactivated, or when Google refuses
the token. Google ends a token when the user changes their password, takes the
permission back, or does not use it for six months. The mailbox becomes
`disconnected`, its owner gets `communications.mailbox_disconnected`, and the
sync stops. Connecting the same address again goes on from `synced_at`.

## Authorization & tenancy

| Permission                       | Default roles         | Allows                                                       |
| -------------------------------- | --------------------- | ------------------------------------------------------------ |
| `communications.mailbox.connect` | admin, manager, agent | Connect and disconnect the own mailbox, write emails from it |
| `integrations.connection.manage` | admin                 | Enter the Google app; disconnect any mailbox; read no emails |

**Who can read it** (question 1): whoever may view the contact or the deal of
the thread. The owner of the mailbox can mark a thread private; then only they
read it, others see "Private email" with the date on the timeline. An admin
gets no other way in. Reading is not audited; connecting, disconnecting, moving
and marking private are.

**Showing HTML** (E6): the frame loads `/emails/{id}/content`, which checks the
same right and answers with `Content-Security-Policy: sandbox allow-popups
allow-popups-to-escape-sandbox; default-src 'none'; style-src 'unsafe-inline';
img-src data:`. The frame has the same `sandbox`. Links open in a new tab
without a referrer. "Show images" loads the frame again with `img-src https:
data:`. Images inside the email are given as data. A text version is always
offered.

**Attachments:** sent with `Content-Disposition: attachment`, the type
`application/octet-stream` and `nosniff`; never shown inside the CRM.

**Privacy:** the texts are encrypted with the key of the install, leave out of
logs and exports, and are deleted together with the contact when a customer
asks for erasure. Which staff to inform before connecting mailboxes is for the
client to decide.

## Performance & scale

- An envelope costs 20 quota units and a full email 60, of 6,000 per minute and
  user. A sync handles at most 100 emails and goes on in the next one.
- 30 mailboxes are 15 short jobs a minute. They go on `integrations`, so a slow
  Google never holds up alerts.
- Lists load envelopes only; texts load when a thread is opened.

## Open questions

Answered by the user on 2026-12-26: all as recommended.

1. **Who reads the emails on a contact or deal?** Recommended: everybody who may
   see that contact or deal, and the mailbox owner can mark a conversation
   private. The other choice is only the mailbox owner and their team manager.
2. **Are older emails read when a mailbox is connected?** Recommended: no, only
   from that moment on. The other choice is the last 30 days with known
   contacts.
3. **Are emails logged that a user writes in Gmail itself to a known contact?**
   Recommended: yes, otherwise a conversation has holes.
4. **Are attachments copied into the CRM?** Recommended: no, they are listed and
   fetched from the mailbox when somebody opens them. They are gone from the CRM
   when the mailbox is disconnected. Copying needs disk space and a virus check.
5. **What happens to logged emails when a mailbox is disconnected or its user
   leaves?** Recommended: they stay on the contact and deal.
6. **Does an email of an unknown sender become a lead?** Recommended: not in
   Phase 1, because every newsletter would become one.
7. **Where do answers to quotes and invoices go?** Recommended: to the connected
   mailbox of the deal owner, so that they are logged too; without one, to the
   address of the business as now.
