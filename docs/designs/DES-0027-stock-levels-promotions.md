---
id: DES-0027
title: Stock levels and promotions
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-29
updated: 2026-12-29
related:
    [REQ-0001, DES-0003, DES-0009, DES-0011, DES-0014, TASK-0270, TASK-0271]
superseded_by:
tags: [catalogue, stock, promotions, quotes, billing]
---

# DES-0027: Stock levels and promotions

> **Approved 2026-12-29 by the user.**

## Context & goals

Features #39 and #40 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).
Whoever writes a quote has to see whether the products are there, and the usual
offers (buy 4 and pay for 3, an amount off each, a percentage off a first order)
have to be right without anyone working them out. This is not a warehouse system:
there is one quantity per product, without places, suppliers or orders.

## Decisions on stock

| #   | Decision                                                                                                                                                                |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| S1  | Only products have stock. A product is not counted until somebody enters a first count; "stop counting" forgets the quantity and keeps the history.                     |
| S2  | Every change is a row with the difference, the quantity after it, who did it and a note: counted, received, taken out, sold, returned.                                  |
| S3  | An invoice takes its products off when it is issued, once. Voiding it puts back exactly what it took. Quotes and drafts reserve nothing.                                |
| S4  | A sale is never stopped by stock: the quantity may go below zero, which shows that a count is needed. Taking out more than there is by hand is refused.                 |
| S5  | A credit note does not put anything back, because it can be a price reduction. Returned goods are added by hand.                                                        |
| S6  | Lines of draft and sent quotes show what is on hand, with a warning when all lines together need more. Only staff who may see the catalogue see it, never the customer. |
| S7  | The catalogue import has a column "Stock", which counts as a new count and needs the stock permission.                                                                  |

## Decisions on promotions

| #   | Decision                                                                                                                                                                                         |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| P1  | Three kinds: buy N and pay for M, an amount off each, and a percentage off a first order. The first two are for all items, products, services or chosen items.                                   |
| P2  | A promotion runs from its first to its last day, both included, in the timezone of the business. It is switched off, never deleted.                                                              |
| P3  | Quotes get promotions by themselves in the preview and on save. "Apply promotions" on the quote switches that off.                                                                               |
| P4  | Promotions are not added up. A line gets the best one, and a first order gets either the promotions on its lines or its percentage, whichever is cheaper.                                        |
| P5  | A discount by hand wins, also one of 0 percent. Lines written by hand get no promotion.                                                                                                          |
| P6  | Buy N and pay for M counts per line: 8 tyres on one line of "buy 4, pay for 3" give 2 free; 2 and 2 on two lines give none.                                                                      |
| P7  | A first order means that the customer has no won deal and no accepted quote on another deal.                                                                                                     |
| P8  | A promotion is stored as an ordinary discount with a copy of its name. Tax, acceptance and invoices work as before, a sent quote keeps its price, and so does its new version until it is saved. |
| P9  | A draft with a promotion that is over cannot be sent; it has to be saved again first, so that the price on the screen is the price that is sent.                                                 |
| P10 | Invoices written without a quote get no promotions. An invoice from a quote shows the promotion as a discount.                                                                                   |

## Database schema

| Table                       | Change                                                                                                                   |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| `catalogue_items`           | `stock_quantity` (empty: not counted), `stock_low_at`                                                                    |
| `catalogue_stock_movements` | item, kind, quantity, balance, note, source document, who; unique per document, item and kind, so nothing is taken twice |
| `catalogue_promotions`      | name, kind, its figures, scope, first and last day, on or off                                                            |
| `catalogue_promotion_items` | the chosen items                                                                                                         |
| `quotes`, `quote_lines`     | `promotion_id`, `promotion_name`; on `quotes` also `applies_promotions`                                                  |

## Module boundaries

- Catalogue holds stock and promotions. Quotes asks it which discount a line gets.
- Billing listens to its own events "invoice issued" and "invoice voided" and tells
  Catalogue. The totals of invoices did not change.

## Authorization & tenancy

- `catalogue.stock.update`: Admin and Manager. `catalogue.promotion.update`: Admin.
- Stock and promotions are visible with `catalogue.item.view`.
- Claude has the same actions ([DES-0014](DES-0014-claude-admin-mcp-server.md)).

## Open questions

- Should a promotion count over several lines, such as 2 front and 2 rear tyres (P6)?
- Should Managers also change promotions?
- Is issuing the invoice the right moment to take stock off, or finishing the job?
