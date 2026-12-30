---
id: DES-0032
title: Leads from a product finder on the website
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0001, DES-0007, DES-0013, DES-0021, DES-0027, TASK-0320]
superseded_by:
tags: [leads, forms, catalogue, website]
---

# DES-0032: Leads from a product finder on the website

## Context & goals

Feature #3 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). A visitor
looks for a product on the client's website, chooses what they want and asks about it.
Staff see on the deal which products it is about. Nothing here names an industry: visitors
choose by the custom fields of the catalogue, such as a size and a brand.

## Decisions

| #   | Decision                                                                                                                                                                                               |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| F1  | The finder is an option of a website form, off by default. The same code on the website shows it above the form, so spam protection, attribution, duplicates and assignment work as before.            |
| F2  | An administrator picks up to 4 text or select fields of catalogue items. A search by name is always there. A choice in one list narrows the others.                                                    |
| F3  | A website with its own finder posts to the form's address as before, with a field mapped to "Product they want (SKU or name)". What is not in the catalogue is kept by its name.                       |
| F4  | Public are the names of active products and the chosen fields. Sell prices only when switched on for the form. Results never show SKU, cost price, stock, services, or items that are off or archived. |
| F5  | The products are kept with the deal in `lead_products`. The timeline has them too, with what the visitor looked for, also when nothing was found.                                                      |
| F6  | An answer in the finder fills the deal's custom field with the same key, such as `tyre_size`, unless the form asks for it itself or the deal has a value already.                                      |
| F7  | A later enquiry adds its products to the open deal. An enquiry names at most 20, a deal keeps at most 100.                                                                                             |
| F8  | The panel "Asked about" on the deal page shows price, stock and a link to users who may see the catalogue; others see the names.                                                                       |

## Interface

- `GET capture/{key}/products?crm_search[<field>]=…&crm_words=…` answers at most 12
  products, how many there are, and what can still be chosen. It follows the form's list
  of allowed websites and is limited to 120 requests per minute and visitor.
- The form adds `crm_products[]`, `crm_search[<field>]` and `crm_words` to its post. They
  count only for a form with a finder, and only products that are offered are kept.
- The merge field `lead.products` names the products in messages to the customer.

## Database schema

`lead_products`: `deal_id` (deleted with the deal), `catalogue_item_id` (empty for a
product that is not in the catalogue), `name` (a copy), `created_at`. Unique per deal and item.

## Module boundaries

Leads gets a guarded dependency on Catalogue ([DES-0001](DES-0001-module-map-phase-1.md)).
While the catalogue is off, the website shows the form without a finder.

## Privacy

What a visitor looks for is not kept until they send the form, or agreed that an
unfinished one is kept ([DES-0021](DES-0021-lead-scoring-incomplete-leads.md)). Erasing a
contact deletes product names that came as text.

## Known limits

- The words typed do not narrow the lists, only the results.
- A quote does not take over the products by itself.
- A strict content security policy of the website must allow the CRM for scripts and requests.

## Open questions

- none
