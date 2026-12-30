---
id: DES-0013
title: Erasing the personal data of a contact
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-26
updated: 2026-12-30
related:
    [
        TASK-0144,
        TASK-0149,
        TASK-0150,
        TASK-0151,
        TASK-0152,
        REQ-0001,
        PLAN-0001,
        DES-0003,
        DES-0004,
        DES-0007,
        DES-0009,
        DES-0010,
        DES-0011,
        DES-0012,
        ADR-0005,
        ADR-0007,
    ]
amended_by: [TASK-0150]
superseded_by:
tags: [contacts, privacy, erasure, audit]
---

# DES-0013: Erasing the personal data of a contact

> **Approved by the user on 2026-12-26** with the recommended answer to all six
> questions.
>
> **Amended 2026-12-26 by [TASK-0150](../tasks/TASK-0150-erase-contact-core.md):**
> modules that do not know contacts take part through `RecordTraceEraser`; see the
> [amendment](#amendment-2026-12-26-how-it-was-built).

## Context & goals

Somebody may ask a client to erase their data. Today a contact with a deal,
quote, invoice, message, email or job cannot be deleted, and a deleted contact
stays in the database ([privacy guide](../guides/privacy-and-personal-data.md)).
The user decided on 2026-12-26 that 1.0.0 gets an action for it (question on
[TASK-0144](../tasks/TASK-0144-privacy-checklist.md)).

Goals:

- One action, "Erase personal data", removes what the CRM knows about a person.
- What was agreed and billed stays, because the business has to be able to
  show it.
- Numbers in reports do not change.
- The CRM can show that, when and by whom the data was erased.

Legal background, to be confirmed by each client's adviser; this is not legal
advice:

- Australia: [APP 11.2](https://www.oaic.gov.au/privacy/australian-privacy-principles/australian-privacy-principles-guidelines/chapter-11-app-11-security-of-personal-information)
  asks for destroying or de-identifying what is no longer needed, except where
  the law requires keeping it.
- Australia: a tax invoice of $1,000 or more
  [names the buyer or their ABN](https://www.ato.gov.au/businesses-and-organisations/gst-excise-and-indirect-taxes/gst/tax-invoices/what-your-invoice-needs-to-include).
- EU and UK: the [right to erasure](https://ico.org.uk/for-organisations/guide-to-dp/guide-to-the-uk-gdpr/individual-rights/right-to-erasure)
  has exceptions, among them legal obligations and legal claims.

How long documents must be kept differs per country and was not checked for each.

## What goes and what stays

"Their deals" are all deals of the contact, deleted ones included.

| Data                                                      | What happens                                                                                                                                          |
| --------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| Contact: name, email, phone, address, custom fields, tags | **Removed.** The row stays as "Erased contact 123", without owner details changing                                                                    |
| Contacts merged into this one                             | **Removed** in the same way; old links still lead to the erased contact                                                                               |
| Notes, calls, all other timeline entries                  | **Deleted**, on the contact and on their deals                                                                                                        |
| Tasks about the contact or their deals                    | **Deleted**                                                                                                                                           |
| Messages the CRM sent                                     | Address, subject, text and attachment list **removed**; channel, state and time stay                                                                  |
| Emails of connected mailboxes                             | Whole conversations **deleted**, also when a second contact is part of them                                                                           |
| WhatsApp chats                                            | **Deleted**, with their photos and files                                                                                                              |
| Deals                                                     | Title becomes "Erased deal 45"; custom fields and the note on why it was lost **removed**. Pipeline, stage, value, dates, owner and lost reason stay  |
| Where a lead came from                                    | Click ids, referrer, landing page, postcode and suburb **removed**; channel, campaign, form and service area stay                                     |
| What a lead sent                                          | Content, IP address and browser **removed**; the number at the ad platform stays, so the same lead is not imported again                              |
| Jobs                                                      | Address, notes, completion note and cancel reason **removed**; date, technician and state stay                                                        |
| Conversion events                                         | Those not sent yet are **left out**; the record of what was sent stays, it has no customer data                                                       |
| Quotes that were not accepted                             | Title, texts, lines and PDF **removed**; number, dates and amounts stay                                                                               |
| **Accepted quotes**                                       | **Stay** with lines, PDF, name and time of acceptance; IP address and browser of the acceptance are removed                                           |
| Invoice drafts                                            | **Deleted**; they never had a number                                                                                                                  |
| **Issued invoices, also void ones, and payments**         | **Stay** with name, address, lines and PDF                                                                                                            |
| Customer links to quotes and invoices                     | **Revoked**; they answer as an unknown link                                                                                                           |
| Planned automatic steps                                   | **Cancelled**, and their data removed                                                                                                                 |
| Alerts to staff about these records                       | **Deleted**                                                                                                                                           |
| Audit log of these records                                | The entry stays with event, time and staff member; names and old and new values are **removed**. Entries of the documents that stay keep their values |

### What the CRM cannot erase

The page says so after erasing, as a list to work through:

- Emails in the staff's own mailboxes, and alerts already sent by email or push.
- Stripe, Meta and the email provider: ask each of them.
- Backups, until they expire. After restoring one, erase the person again; the
  client keeps a list of erased contact numbers outside the CRM.
- Files somebody exported or downloaded.
- Stored messages of outside services (webhooks) disappear after 30 to 90 days
  and import and export files after 7 days, as today. Automation log entries
  go after 90 days.
- A name typed into the records of somebody else.

## Rules

| #   | Rule                                                                                                                                                                                                                               |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| E1  | **Final.** There is no undo and no copy is kept.                                                                                                                                                                                   |
| E2  | **Refused while business is open:** an open deal, an issued invoice with a balance, an online payment under way, a future job, or a message being sent. The page names each with a link. Staff finish, cancel or void those first. |
| E3  | **Who:** new permission `contacts.contact.erase`, by default for Admin (an Owner may do everything). The user must also be able to see the contact, confirms their password and types the name of the contact.                     |
| E4  | **All or nothing:** one database transaction. PDF files are deleted by a queued job after commit, which tries again when it fails.                                                                                                 |
| E5  | **Every module takes part, switched off or not,** because its data is still there.                                                                                                                                                 |
| E6  | An erased contact is read-only: no editing, merging, new deals, quotes, messages or notes. It appears in no list, search or duplicate check, only behind the records that stay.                                                    |
| E7  | **Somebody who comes back is a new contact.** Nothing is kept to recognise them.                                                                                                                                                   |
| E8  | **Deleted and merged-away contacts are erased 30 days later** by a daily job, by the same Action. A merged-away contact keeps only its link to the one it went into.                                                               |
| E9  | Erasing is audited as `contacts.contact.erased`: contact number, staff member, time and how many records of each kind. No name.                                                                                                    |

## Database schema

| Table      | Column      | Type       | Null | Index / FK | Notes                                           |
| ---------- | ----------- | ---------- | ---- | ---------- | ----------------------------------------------- |
| `contacts` | `erased_at` | `dateTime` | yes  | index      | Set once, never cleared; the lists filter on it |

Columns that may not be null get an empty value, such as
`customer_messages.to_address` and `lead_submissions.payload`. Rows are updated
past the model events, so that no audit entry repeats what was just removed.

### The audit log

DES-0003 says the application never changes an entry. This design makes **one
exception**: `Platform\Actions\ScrubAuditEntries` empties `subject_label`,
`diff`, `context`, and, for entries made by a customer, `ip_address` and
`user_agent`. It takes a list of records (alias and ids), works in chunks on the
index (`subject_type`, `subject_id`, `id`) and is the only code that may do so;
an architecture test lets only the erasing Actions call it. `AuditLog` keeps
refusing everything else. DES-0003 gets an amendment when this is built.

An install that hardened its database user (no `UPDATE` on `audit_logs`) gives it
`UPDATE` on just these five columns.

## Application structure

Contacts owns the action; other modules join in the way they do for merging.

- `Contacts\Contracts\ContactErasureParticipant`:
    - `label(): string`
    - `count(Contact $contact): int`, shown before erasing
    - `refusals(Contact $contact): list<ErasureRefusal>` (text and link, E2)
    - `erase(Contact $contact): ErasedRecords` (aliases and ids for the audit log,
      files to delete)
- `Contacts\Contracts\ContactErasureParticipants`: the registry, filled from each
  provider with `callAfterResolving`. Client custom code registers here too.
- `Contacts\Actions\EraseContact`: checks, erases, audits, `ContactErased` after
  commit.
- `Contacts\Queries\ErasurePreview`: refusals and counts for the page.
- `Contacts\Console\EraseDeletedContactsCommand` for E8, scheduled daily.
- `Platform\Actions\ScrubAuditEntries`, `Platform\Jobs\DeleteStoredFiles`.

Participants run from the outside in, so that each can still find its records
through the deals:

| Module         | Erases                                                     |
| -------------- | ---------------------------------------------------------- |
| Payments       | Refuses while a payment is under way; changes nothing else |
| Billing        | Drafts, links of invoices                                  |
| Quotes         | Quotes that were not accepted, acceptance details, links   |
| Scheduling     | Jobs                                                       |
| Leads          | Submissions, attribution                                   |
| Communications | Messages, email conversations, chats                       |
| Activities     | Timeline, tasks                                            |
| Pipelines      | Deals and their custom fields                              |
| Contacts       | The contact, merged ones, tags, custom fields              |

Automation and Notifications do not depend on Contacts. Each offers an Action
that takes records (alias and ids): cancel the planned steps, delete the alerts.
`EraseContact` cannot call them, because Contacts depends on Platform only;
Pipelines, Activities, Quotes, Billing and Scheduling call them for their own
records, and Leads for alerts and steps about new leads.

## Request / data flow

```mermaid
sequenceDiagram
    actor Admin
    Admin->>Contact page: Erase personal data
    Contact page->>Erase page: password confirmed
    Erase page-->>Admin: what is open, what goes, what stays, possible duplicates
    Admin->>EraseContact: types the name
    EraseContact->>EraseContact: lock contact, check again
    EraseContact->>Participants: erase
    EraseContact->>ScrubAuditEntries: records that were erased
    EraseContact-->>Admin: done, and what to do outside the CRM
```

- `GET contacts/{contact}/erase`: preview; `DELETE contacts/{contact}/personal-data`:
  erase. Both behind `password.confirm`.
- The page also shows contacts that may be the same person, to merge or erase them
  as well.
- The erased contact's page shows the date and the documents that stay.

## Authorization & tenancy

- `ContactPolicy::erase` needs `contacts.contact.erase` and that the user can see
  the contact. The action also covers records the user cannot open; for these the
  page shows numbers only.
- A private email conversation is deleted too, without showing it to anybody.
- One install serves one brand; nothing here crosses installs.

## Performance & scale

- One person has tens to a few thousand rows. All lookups use existing indexes on
  contact, deal or record.
- `notifications` has no index on the record inside its JSON. The rows are at most
  180 days old; the delete runs in chunks and its plan is checked on MySQL
  (TASK-0142). If it is slow, `subject_type` and `subject_id` become columns.
- The daily job takes at most 200 contacts per run, each in its own transaction.

## Open questions

Each has a recommendation. Approving the design accepts them.

1. **Do accepted quotes, issued invoices and payments keep the customer's name and
   address?** Recommended: yes. They are the proof of what was agreed and paid, and
   removing them automatically after some years can come in a later version.
2. **Is erasing refused while a deal, invoice or job is open?** Recommended: yes.
   Otherwise staff would have a job without an address or an unpaid invoice without
   an email address.
3. **May erasing remove names and values from the audit log?** Recommended: yes, as
   the only exception. Otherwise the log would keep the full contact for ever.
4. **Is an email conversation with two contacts deleted as a whole?** Recommended:
   yes. The original stays in the staff member's mailbox.
5. **Who may erase?** Recommended: Owner and Admin, with their password. An Owner
   can give the right to other roles.
6. **Are deleted and merged contacts erased after 30 days?** Recommended: yes.
   Otherwise "deleted" people stay in the database for ever.

## Not part of this

- Removing customers from old invoices after the legal period.
- A file with all data of a person; the privacy guide has the steps by hand.
- Erasing staff accounts, which are only deactivated (DES-0003).
- Erasing many contacts at once.

## Amendment 2026-12-26: how it was built

The rules E1 to E9 and the table "What goes and what stays" are built as
approved. The code differs from "Application structure" in these points:

- **Planned steps, alerts and timeline entries.** Instead of each module calling
  Automation and Notifications for its own records, Platform has a second
  registry: `Contracts\RecordTraceEraser` and `RecordTraceErasers`. `EraseContact`
  gives `Platform\Actions\EraseRecordTraces` every erased and kept record (alias
  and id), and Automation, Notifications, Activities and Communications erase what
  they hold about them. What they delete is asked about again, so the alert about
  a deleted task goes too. A conversation filed under one of the deals is deleted
  even when the contact is not part of it.
- **Tasks, alerts and timeline entries about documents that stay** are deleted as
  well.
- **`ContactErasureParticipant` has a fifth method, `kept()`,** for the documents
  the page lists. Participants run in the order they are registered; none needs
  another one's records.
- **Names on the page.** `Data\RecordLink` holds a sentence without a name, and
  title or number and link apart. The latter are only shown to a user who may
  open the record.
- **`Platform\Actions\EraseRecordExtras`** deletes custom field values and tags,
  `Platform\Actions\DeleteDocuments` puts `Jobs\DeleteStoredFiles` on the queue.
- **`Contacts\Actions\EnsureContactNotErased`** is called where something is added
  to a contact: deals, reopening, invoices, notes, calls, tasks and emails. It
  locks the contact, so that erasing and adding wait for each other.
- **A job that is still planned but whose time has passed** does not stop erasing
  (E2 names future jobs only).
- **An automatic invoice draft** stays as an empty discarded row, so that the deal
  does not get a second one; drafts made by hand are deleted.
- **The architecture test** that lets only the erasing Actions call
  `ScrubAuditEntries` is not written yet; it is on the list of postponed tests
  ([TASK-0043](../tasks/TASK-0043-foundation-test-audit.md)).

## Amendment 2026-12-30: chats and conversion events

WhatsApp chats and conversion events ([DES-0036](DES-0036-whatsapp-chats-meta-conversions.md))
were added to the tables above. Meta keeps what it already received; ask Meta to delete it.
