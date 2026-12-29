---
id: DES-0026
title: Company accounts with assets and credit terms
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-29
updated: 2026-12-29
related:
    [
        REQ-0001,
        DES-0003,
        DES-0005,
        DES-0007,
        DES-0011,
        DES-0014,
        TASK-0260,
        TASK-0261,
    ]
superseded_by:
tags: [contacts, companies, vehicles, billing, credit]
---

# DES-0026: Company accounts with assets and credit terms

## Context & goals

Feature #23 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md):
a business customer has several contacts, owns several things the work is
about, such as vehicles, and pays later than a private customer. The first
client has a Fleet pipeline. The core stays neutral about the industry.

## Decisions

| #   | Decision                                                                                                                                                                                                                                                                                   |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| A1  | A company belongs to Contacts and has an owner and a team, custom fields and tags. A contact works for at most one company. A deal gets its company through its contact.                                                                                                                   |
| A2  | What a company owns is an **asset**: an identifier, a name, notes and custom fields. One setting says what assets are called; the mobile service pack sets "Vehicle", "Vehicles" and "Registration" and adds make, model and tyre size. Several kinds of asset side by side are not built. |
| A3  | An identifier is unique within its company, whatever the letter case. An asset is taken out of use, never deleted, because deals and invoices name it.                                                                                                                                     |
| A4  | Whoever sees a contact, or a deal with it, sees its company too, if their role may view companies. They see only those contacts, deals and invoices of it that they may see anyway.                                                                                                        |
| A5  | Terms are the days until an invoice is due (empty: the general terms), a credit limit (empty: none) and a hold with a reason. They have their own permission, so that an agent cannot give a customer credit.                                                                              |
| A6  | **The limit and the hold warn and block nothing.** The company page and its deals show them. Blocking would also stop the invoice for work that is already done.                                                                                                                           |
| A7  | The totals count every unpaid invoice of the company for everybody who sees them, because a limit is only useful when all see the same amount.                                                                                                                                             |
| A8  | When an invoice is issued it keeps the company, addressed to it for the attention of the contact, with its business number, the assets of the deal and its own due date. Later changes do not touch it, and invoices issued before stay with the person.                                   |
| A9  | Emails still go to the contact of the deal, not to the email of the company.                                                                                                                                                                                                               |
| A10 | A company with contacts cannot be deleted. Merging contacts offers the company as a field; erasing a contact takes it out of its company.                                                                                                                                                  |

## Database schema

| Table            | Change                                                                                                                                                  |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `companies`      | name, business number, email, phone, address, owner, team, `payment_due_days`, `credit_limit` decimal(19, 4), `is_on_hold`, `hold_reason`, soft deletes |
| `company_assets` | company, identifier, name, notes, `archived_at`                                                                                                         |
| `contacts`       | `company_id`, may be empty                                                                                                                              |
| `deal_assets`    | deal and asset                                                                                                                                          |
| `invoices`       | `company_id`, set when it is issued                                                                                                                     |

## Request / data flow

- **Module boundary:** Contacts knows nothing of deals and invoices. Pipelines and
  Billing add their parts to the company page through `CompanyPanelRegistry`, and
  to the deal page through the deal panels.
- **Locks:** the company is locked before the contact, so that nobody joins a
  company while it is deleted, and while an asset is saved, so that nobody adds
  the same one twice.
- **Search:** a company is found by name, business number and the start of an
  identifier. A contact is also found by the name of its company.

## Authorization & tenancy

- `contacts.company.view`, `.update` and `.delete` are for own, team or all;
  `.create` is not. Changing the assets needs `.update`.
- `contacts.company.terms`: Admin and Accounts.
- Adding a contact to a company needs `contacts.contact.update` on the contact.
- Changing terms, deleting a company, taking out a contact or an asset are
  sensitive actions for Claude ([DES-0014](DES-0014-claude-admin-mcp-server.md)).

## Open questions

- Should the limit or the hold block anything, such as booking a new job?
- Should invoices also go to the email of the company, such as its accounts office?
- Quotes do not name the company and its vehicles yet. Companies have no import
  or export yet.
