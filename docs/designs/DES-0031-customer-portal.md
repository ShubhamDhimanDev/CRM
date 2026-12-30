---
id: DES-0031
title: Customer portal
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-30
updated: 2026-12-30
related:
    [REQ-0001, DES-0001, DES-0009, DES-0010, DES-0011, TASK-0310, TASK-0311]
superseded_by:
tags: [portal, customers, security]
---

# DES-0031: Customer portal

## Context & goals

SOW #69: customers see their quotes, invoices and bookings in one place. They sign in with
a link sent to their email address (user decision 2026-12-30), without a password.

## Decisions

| #   | Decision                                                                                                                                                                            | Why                                                                                                           |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| P1  | A module of its own, `portal`, which can be switched off. It is on by default.                                                                                                      | It reads quotes, invoices and bookings, which Platform may not.                                               |
| P2  | Whoever reads the mailbox of an address sees the records of every contact with that address.                                                                                        | Those emails already reach them. Agreed by the user on 2026-12-30.                                            |
| P3  | The contacts are looked up again on every page.                                                                                                                                     | A changed address and a deleted, merged or erased contact end the access at once.                             |
| P4  | The page says the same for every address, and a queued job does the looking up.                                                                                                     | Nobody learns who is a customer, from the words or from the speed.                                            |
| P5  | A link works once, for 30 minutes; only its hash is stored. A button on the page signs in, not opening the link.                                                                    | Mail filters open every link and would use it up.                                                             |
| P6  | The email is not kept with the messages of the contact.                                                                                                                             | Staff could sign in as the customer with it.                                                                  |
| P7  | At most 3 links per address in 30 minutes, and 5 a minute and 20 an hour per visitor.                                                                                               | Nobody can fill a customer's mailbox.                                                                         |
| P8  | A visit ends with the browser session, after 12 hours at the latest. It is separate from the login of staff.                                                                        | Shared computers; neither login gives access to the other.                                                    |
| P9  | A quote or invoice opens on its public page (DES-0009), through a link issued when it is opened.                                                                                    | Accepting and paying exist there already.                                                                     |
| P10 | For an old quote whose link ran out, that link works for a day.                                                                                                                     | The portal shows the past too.                                                                                |
| P11 | Hidden: drafts, replaced and withdrawn quotes, void invoices. A booking shows what its emails say, no notes.                                                                        | The same rules as the public pages; the title of a deal is internal.                                          |
| P12 | Bookings are to read only; to change one the customer contacts the business.                                                                                                        | Moving a job needs free times of technicians, which is a feature of its own.                                  |
| P13 | A changed address opens the portal only once somebody approved it who may see all quotes, invoices and bookings of the customer. A change made by such a person counts as approved. | Staff could enter their own address and read documents hidden from them (REV-0030, user decision 2026-12-30). |

## Database schema

| Table                | Column           | Type         | Null | Notes                                   |
| -------------------- | ---------------- | ------------ | ---- | --------------------------------------- |
| `portal_sign_ins`    | `email`          | varchar(255) | no   | Lowercase                               |
| `portal_sign_ins`    | `token_hash`     | char(64)     | no   | SHA-256, unique                         |
| `portal_sign_ins`    | `expires_at`     | datetime     | no   | Deleted a day after it                  |
| `portal_sign_ins`    | `used_at`        | datetime     | yes  | Set by the one who used it              |
| `portal_email_holds` | `contact_id`     | bigint       | no   | Unique; the contact whose address waits |
| `portal_email_holds` | `email`          | varchar(255) | no   | The new address                         |
| `portal_email_holds` | `previous_email` | varchar(255) | yes  | Going back to it needs no approval      |
| `portal_email_holds` | `changed_by`     | bigint       | yes  | Null for an import                      |

## Application structure

- `portal/sign-in`, `portal/enter/{token}`, `portal/sign-out`; behind
  `RequirePortalCustomer`: `portal`, `portal/quotes`, `portal/invoices`, `portal/bookings`.
- `QuotesOfCustomer`, `InvoicesOfCustomer` and `BookingsOfCustomer` belong to the modules of
  the records and decide what a customer sees. A module that is off has no list.
- `HoldPortalEmail` runs with every change of an address, also by a merge or an import,
  and while the module is off. `ApprovePortalEmail` is behind the panel on the contact page.
- The pages behind a public link show "Your account", which leads to the portal.

## Authorization & tenancy

Customers have no user account and no permission. Every query is limited to the contacts of
the signed-in address. Claude has no action for it, as staff have no page there.

## Performance & scale

Lists in pages of 20 through the existing index on `contact_id`; at most 10 of each kind on
the overview.

## Open questions

- Invoices of a company are seen by the contact they are for, not by colleagues.
- Asking to move a booking from the portal.
