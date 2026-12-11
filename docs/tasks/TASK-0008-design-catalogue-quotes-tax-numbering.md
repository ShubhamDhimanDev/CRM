---
id: TASK-0008
title: Design the catalogue, quotes, money, tax and numbering
type: task
status: done
owner: software-architect
priority: medium
plan: PLAN-0001
plan_rows: [7]
depends_on: [TASK-0007]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0005, ADR-0006, ADR-0007, DES-0009]
tags: [m0, design, catalogue, quotes, tax, numbering]
---

# TASK-0008: Design the catalogue, quotes, money, tax and numbering

## Description

First half of plan row #7 (split because the row is size L). Design the catalogue, quotes, money and tax calculation, document numbering, PDF rendering and signed public links. Gates M2. `database-engineer` writes the schema section.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #7. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #38, #41, #42, #44.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Defines catalogue items (product or service, custom attributes, cost and sell price, tax rate), CSV import and bulk price update.
- [x] Defines the money representation (no floats), tax calculation for inclusive and exclusive pricing, and the configurable rounding rule (per line or per document).
- [x] Defines the numbering service (patterns, gap-free sequences, locking tested on MySQL).
- [x] Defines quotes, lines, discounts, statuses, PDF rendering with `barryvdh/laravel-dompdf` and view override order (extension -> pack -> core), and signed public links (expiry, acceptance record).
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0007](TASK-0007-design-crm-core-domain-schema.md).
- Plan row #7 is split into this task and TASK-0009.
- User decision (2026-12-11, DES-0007 review question 4): the money rule this
  task defines applies install-wide, including `deals.value` (provisional in
  DES-0007), and must support currencies with 3 minor-unit digits (e.g. KWD,
  BHD, OMR).

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [x] Schema section by `database-engineer` (when the description says so) - drafted by software-architect in DES-0009, reviewed by `database-engineer` 2026-12-11
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: all dependencies `done` (DES-0007 and DES-0008 approved); moved to `todo`.
- 2026-12-11 - software-architect - started. The task assigns the schema section to `database-engineer`; software-architect writes it as a clearly marked draft for `database-engineer` review.
- 2026-12-11 - software-architect - draft complete: [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (status `draft`), indexed in `docs/designs/README.md`. Money rule first (one currency per install, ISO 4217 minor units incl. 3-digit currencies, decimal(19,4) storage with amounts rounded to minor units, Money value object on PHP 8.4 BcMath\Number, half-up rounding at defined points, strings on the wire, intl formatting); replaces DES-0007's provisional deals.value. Also tax calculation (inclusive/exclusive, per line or per document, discount allocation), catalogue, CSV import and bulk price update, gap-free numbering, dompdf documents with extension -> pack -> core views, revocable public links, quotes lifecycle and acceptance, and the inputs TASK-0009 consumes. The schema section is a marked draft for `database-engineer` review. Moved to `in-review`.
- 2026-12-11 - database-engineer - schema section reviewed in DES-0009: passes with non-behavioural corrections applied in place, dated review note added, draft marker removed. Changes: `quotes.issue_date`/`valid_until` nullable (set at send); `quote_lines.tax_rate_id` not nullable (T1); `public_links` index (`subject_type`, `subject_id`, `purpose`); schema notes on MySQL/SQLite decimal behaviour (SQLite REAL reads normalised with `sprintf('%.4F')` in `AsMoney`, aggregates normalised and rounded, explicit rounding before writes, required `AsMoney` tests), numbering (`insertOrIgnore` row creation, lock taken last, deadlock retry with `attempts: 3`, SQLite single-writer behaviour, rendered number length), atomic public-link counters and `APP_PREVIOUS_KEYS` for resends, bulk price audit per chunk, key sizes; confirmed the replacement of DES-0007's provisional `deals.value` and recorded that `bcmath` is required in ADR-0007 section 3 and DES-0006 environment checks. Behavioural questions for the user (SKU case rules; retry safety of bulk price changes) are not applied. Task and DES status unchanged. `npm run check:fix` and `npm run check` passed.
- 2026-12-11 - software-architect - applied the user's decisions on the schema review questions and wrote amendment notes in DES-0001/0002/0006/0007/0008.
- 2026-12-11 - main session - the user approved DES-0009 ("Approve as recommended") with case-insensitive SKUs (`sku_normalized`) and checkpointed bulk price change runs; amendment notes written in DES-0001, DES-0002 and DES-0007. DES-0009 `approved`; task `done`.

## Outcome

Delivered [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md), approved by the user on 2026-12-11, with the schema reviewed by `database-engineer`. The install-wide money rule (`decimal(19,4)`, `BcMath\Number`, half-up rounding to the currency's minor units, 0/2/3 digits) replaces DES-0007's provisional `deals.value`. Quotes treat `DealDeleted` like a lost deal and also cancel the deal's open quotes and revoke their links.
