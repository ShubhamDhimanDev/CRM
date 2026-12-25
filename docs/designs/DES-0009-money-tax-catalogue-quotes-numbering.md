---
id: DES-0009
title: Money rule, tax calculation, catalogue, quotes, numbering, PDF documents and public links
type: design
status: approved
owner: software-architect
area: backend
created: 2026-12-11
updated: 2026-12-26
related:
    [
        TASK-0008,
        TASK-0016,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        DES-0005,
        DES-0006,
        DES-0007,
        DES-0008,
        ADR-0004,
        ADR-0006,
        ADR-0007,
        ADR-0009,
    ]
amended_by:
    [
        TASK-0016,
        TASK-0085,
        TASK-0086,
        TASK-0087,
        TASK-0088,
        TASK-0089,
        TASK-0090,
        TASK-0094,
        TASK-0097,
        TASK-0100,
        TASK-0098,
        TASK-0099,
        TASK-0101,
        TASK-0102,
        TASK-0113,
        TASK-0095,
    ]
superseded_by:
tags: [money, tax, catalogue, quotes, numbering, pdf, public-links]
---

# DES-0009: Money rule, tax calculation, catalogue, quotes, numbering, PDF documents and public links

> **Amended 2026-12-14 by [TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md)
> (user decision 2026-12-14; details in
> [DES-0002, amendment 2026-12-14](DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering)):**
> Platform owns the tax settings and the tax rates. Every `catalogue.tax`
> reference here (M6, M9, the calculator, settings) means `platform.tax`,
> and `default_tax_rate_id` is `platform.tax.default_rate_key`. The
> Catalogue `tax_rates` table is not built: rates are a keyed list in
> `platform.tax`. `catalogue_items.tax_rate_id` becomes `tax_rate_key`
> string(64), nullable (null = the default rate); `quote_lines.tax_rate_id`
> becomes `tax_rate_key` string(64), not null; neither has a foreign key or
> index (`database-engineer` to confirm before plan row 70). The
> `tax_name`/`tax_percent` snapshots are unchanged, and lines and items are
> validated against the active rates when written. A rate's percent never
> changes once saved (archive it and add a new key), so the "rate used by
> any document line cannot be edited" check is dropped. Removed: morph
> alias `catalogue.tax_rate`, permissions `catalogue.tax_rate.update` and
> `catalogue.settings.update` (Catalogue has no settings group left), the
> pack `tax_rates` section and tax-rate audit (rate changes are audited as
> `platform.tax` settings changes). Tax and numbering are edited with the
> new `platform.commerce_settings.update`; document settings keep
> `platform.settings.update`. `billing.payment_terms` (consumed by
> TASK-0009) is `platform.payment_terms`. Numbering is unchanged:
> `number_sequences` stays a Platform table built in M2 (plan rows 70 and
> 75).
>
> **Amended 2026-12-14 by [TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md)
> (user decision 2026-12-14; mechanism in
> [DES-0002 P9](DES-0002-platform-settings-admin-registries.md#user-decisions-2026-12-14-locks-and-bank-details-alert)):**
> M1's lock covers `platform.tax.prices_include_tax` as well as
> `platform.regional.currency`, because flipping the basis would silently
> re-read stored catalogue prices and deal values (M9). The "settings
> guard" in "Settings validation (Platform)" is the
> `GuardsSettingsChanges` hook on both groups. It asks
> `Contracts\MoneyValueRegistry`, where each module that stores money
> registers a `Contracts\StoresMoneyValues` query: Pipelines (deal values),
> Catalogue, Quotes, Billing and Payments. In M0 nothing is registered, so
> both fields stay editable until Pipelines registers deal values in M1.
>
> **Amended 2026-12-23 by [TASK-0085](../tasks/TASK-0085-communications-catalogue-schema.md)
> (tables built):** the `tax_rate_key` columns are confirmed as above.
> `catalogue_items.sku_normalized` is `utf8mb4_bin` on MySQL: it is already
> upper-cased, and MySQL's default collation would also treat `E` and `É`
> as the same SKU, which SQLite does not. Morph alias
> `catalogue.price_change` added for `catalogue_price_changes`.
>
> **Amended 2026-12-23 by [TASK-0086](../tasks/TASK-0086-quotes-billing-payments-schema.md)
> (quote tables built):** `quote_lines.tax_rate_key` is confirmed as above.
> A contact with a draft, sent or accepted quote cannot be deleted; replaced
> and cancelled quotes do not count. `DiscountType` (`percent`, `amount`) is a
> Catalogue enum, shared with Billing.
>
> **Amended 2026-12-23 by [TASK-0087](../tasks/TASK-0087-money-tax-calculator.md)
> (calculator built):** `Money` rounds with the currency it is given:
> `rounded(Currency)`, `allocate(weights, Currency)` and
> `toDecimalString(decimals)` replace `rounded()`, `allocate(weights)` and
> `toMinorString()`; `portion(part, whole, Currency)` works out the tax inside
> a tax-inclusive amount in one rounding. `MoneyRules` has one rule each for
> prices, amounts, quantities and percentages, all without a sign: nothing in
> Phase 1 takes a negative amount. Amounts reach the browser in the storage
> form (`"1234.5000"`) and are rounded when shown; the `currency` prop is for
> signed-in pages and null until the install has a currency. Lists have a
> `money` column type; its CSV form is `1234.50`. intl formats floats, so
> `MoneyFormatter` converts the rounded amount only to write it out.
>
> **Amended 2026-12-23 by [TASK-0088](../tasks/TASK-0088-numbering-service.md)
> (numbering built):** `NextNumber::handle(string $key)` takes no date: it
> dates the number itself, once the row is locked. A backdated number would
> start the count of a past period again and repeat its numbers. For the same
> reason the count never goes back to an earlier period, for example after a
> change of the timezone. A yearly reset needs the year in the pattern and a
> monthly one the year and the month; otherwise the first number after a reset
> would already exist and no document could be issued. Switching a reset on
> keeps the count until the next period. `{SEQ}` is used exactly once, and
> an admin can raise the next number to at most 999,999,999,999, because it
> cannot be lowered again. `UpdateNumberSequence` checks
> `platform.commerce_settings.update` itself. The section `platform.numbering`
> is registered with its page (TASK-0113).
>
> **Amended 2026-12-23 by [TASK-0089](../tasks/TASK-0089-pdf-documents-foundation.md)
> (PDF foundation built):** the core views are in
> `resources/views/documents/`, next to the other Blade views
> (`documents.billing.invoice`, `documents.layout`), not in a view namespace
> per module. A module registers a `DocumentBuilder`, whose `DocumentData` may
> carry a `DocumentSeller`: the business details stored with an issued
> document, printed instead of the current ones. The logo is made smaller and
> embedded as PNG; a missing or unreadable logo, or one above 16 megapixels,
> prints the name instead. The stored path is
> `documents/<module>/<year>/<document>-<record id>-<number>.pdf`, so a
> receipt and an invoice with the same id cannot replace each other; characters
> such as `/` in a number become `-`. `paper_size` is null until an admin
> chooses, which uses the region of the locale and, when the locale has none,
> the country of the business. The footer text holds 300 characters. DejaVu
> Sans covers Latin, Greek and Cyrillic; dompdf does not shape Arabic, Hebrew
> or Indic text, and the font has no Chinese, Japanese or Korean. The section
> `platform.documents` can be set by a pack; its page is TASK-0113.
>
> **Amended 2026-12-23 by [TASK-0090](../tasks/TASK-0090-public-document-links.md)
> (public links built):** a module registers a `PublicLinkHandler` (`purpose`,
> `allows`, `viewed`, `show`) in `PublicLinkRegistry`; the part of the purpose
> before the dot is the module that must be switched on. Every address under
> `/p/{token}` carries the middleware `throttle:public-links` (60 a minute per
> address) and `public_link:<purpose>`, which answers 410 with the same page
> for every reason and sets `Referrer-Policy: no-referrer`, `X-Robots-Tag:
> noindex, nofollow` and `Cache-Control: no-store`. An address in the wrong
> shape also gets 410. Issuing again sets the expiry of the existing link to
> the new one. Not counted as a view: a signed-in user, an Inertia visit (a
> page that refreshes itself or returns after a form), a prefetch and `HEAD`.
> The app writes the token to no log, but the web server's access log holds
> the path: the server setup must mask `/p/...` (TASK-0040). As with
> every page, the session keeps the last address for up to its lifetime.
>
> **Amended 2026-12-23 by [TASK-0094](../tasks/TASK-0094-catalogue-backend.md)
> (catalogue backend built):** the list shows one column `status` (active,
> switched off, archived) instead of `active`, hides archived items unless the
> status filter asks for them, and also has the unit, the cost price and both
> dates. Exporting needs `catalogue.item.view`. The tax rate column and filter
> count an item without a rate of its own under the default rate. An archived
> item keeps its SKU. An item may keep a tax rate that was archived after it was
> chosen. Prices need the currency to be set. `ItemSearch` puts the item with
> exactly the typed SKU first; `offered()` finds active items for a line, while
> the search box of the list finds all. A user without
> `catalogue.item.view_cost` who saves an item leaves its cost price as it is.
> The audit log hides it from them too: `RecordType` has
> `restrictedAttributes` (attribute and the permission it needs). The mobile
> service pack makes `tyre_size` of an item searchable.
>
> **Amended 2026-12-23 by [TASK-0097](../tasks/TASK-0097-quote-builder-backend.md)
> (quote builder backend built):** one Action `SaveQuote(quote, QuoteContent)`
> replaces `SaveQuoteLines`: the builder saves title, texts, discount and lines
> together, and lines keep their id. `PriceQuote` checks and calculates for both
> saving and the preview, so they cannot differ. `POST /quotes/calculate` needs
> the `quote_id`, because the totals use the tax setup of that quote; a missing
> description is no mistake there. The database keeps the status, people see
> `QuoteState`, which adds "expired". A line keeps its archived item or tax
> rate; a new line cannot take one. A new line of a user without
> `catalogue.item.view_cost` takes the cost price of the item, an existing one
> keeps its own. Cost prices are without tax: the margin is the total without
> tax less the cost, and it says how many lines have no cost price. A new
> version (`ReviseQuote`) keeps the tax setup of the sent quote, needs an open
> deal, and is refused while there is already a draft for it. The owner change
> and the merge write no audit entry per quote. `QuoteCancelled` has no actor
> when the deal was deleted. Changes of single lines are not audited, only the
> totals and texts of the quote.
>
> **Amended 2026-12-24 by [TASK-0100](../tasks/TASK-0100-quote-builder-ui.md)
> (quote builder page built):** while someone types, a line that lacks its
> quantity or price counts for nothing in the preview and a discount without
> its value is left out; saving refuses both at their field. A new line whose
> catalogue item has an archived tax rate starts without a rate, so the user
> chooses one. Amounts on a quote show in the quote's own currency. The page
> asks before it is left with unsaved changes; for the browser's back button
> that needs the Navigation API, an older browser goes back without asking.
> The deal page already has the panel `quotes.deal_quotes` with the deal's
> quotes and the button for a new one; TASK-0099 links it to the quote page.
>
> **Amended 2026-12-24 by [TASK-0098](../tasks/TASK-0098-quote-sending-pdf.md)
> (sending built):** `SendQuote` makes the PDF before it locks anything, on the
> draft with the dates it is about to get. If the PDF fails, the draft stays a
> draft and nothing is used up. Under the lock it checks that the draft is
> still the same, stores the file, writes the dates and the status, issues the
> link, replaces the earlier version and moves the deal on. The email follows
> after commit. When it cannot go out (no address, template switched off or
> broken), the quote still counts as sent, the sender is told why, and
> `ResendQuote` sends it again. Sending needs an open deal. An expired quote is
> not sent again; it needs a new version. A draft's PDF can be looked at before
> sending, titled "Draft quote", and is not stored. The PDF prints the deal's
> custom fields marked for documents. Until TASK-0101 and TASK-0102 the
> customer's link shows the PDF, for sent and accepted quotes. `QuoteSent` is
> not published again on a resend.
>
> **Amended 2026-12-24 by [TASK-0099](../tasks/TASK-0099-quotes-list-page-ui.md)
> (list and quote page built):** the quote page lists every version of a quote,
> from the first one on (`Queries\QuoteVersions`), without those the user may
> not see. On a closed deal it offers no sending and no new version; sending
> again and cancelling stay possible. While an email waits, the page looks every
> 15 seconds whether it went out.
>
> **Amended 2026-12-24 by [TASK-0101](../tasks/TASK-0101-quote-acceptance-backend.md)
> (online acceptance built):** `AcceptQuote(quote, QuoteAcceptance)` takes the
> quote the middleware opened, not the link. It locks the deal first and then
> the quote, so of two quotes accepted at the same moment the second is refused.
> The deal value is set with a new Pipelines Action `SetDealValue`, because
> `UpdateDeal` always writes the title and priority too. A valid quote can also
> be accepted after its deal was closed: the acceptance is recorded, the deal
> keeps its value and stage, and the alert says that the deal was closed.
> Someone signed in as staff cannot accept. `AcceptedQuoteForDeal` returns
> `Data\AcceptedQuote`, because `QuoteDocument` is the PDF; when a deal has
> several accepted quotes, the one accepted last counts. Waiting automation
> steps of a quote are cancelled when it is accepted, replaced or cancelled and
> when its deal is won or lost. The address is `POST /p/{token}/accept`.
>
> **Amended 2026-12-24 by [TASK-0102](../tasks/TASK-0102-public-quote-page.md)
> (customer's quote page built):** the link of a quote opens a page with the
> same content as the PDF, written by the server (`Queries\CustomerQuote`), and
> the form to accept it. Of the customer it shows only the name; the PDF has its
> own address, `GET /p/{token}/pdf`. A link that stopped working still answers
> 410, but no longer with the same words for every reason: `PublicLinkHandler`
> has `closedReason()`, so whoever holds the link of a replaced, cancelled or
> long expired quote reads what happened. An unknown token gets the general
> words. A form sent through a link that stopped working is redirected to the
> link's address, which explains it.
>
> **Amended 2026-12-25 by [TASK-0113](../tasks/TASK-0113-commerce-settings-pages.md)
> (settings pages built):** `quotes.defaults` needs
> `platform.commerce_settings.update`: the design named no permission for it, and
> its terms are commercial terms like those of invoices. The numbering page
> suggests the next number while the pattern is typed; the server checks the
> pattern when it is saved.
>
> **Amended 2026-12-26 by [TASK-0095](../tasks/TASK-0095-catalogue-import-bulk-price.md)
> (catalogue import and bulk prices built):** _Import:_ the filled cells of a row
> replace what the item with that SKU has; empty cells change nothing. The row of
> an archived item is rejected, and so is a row without a SKU when an item has
> the same name, because it would add the item a second time. The cost price is
> offered only to users who may see it. _Bulk prices:_ a run handles chunks of 500
> for at most 30 seconds and queues itself for the rest, instead of one long job.
> One change runs at a time, and it must start from the latest preview: a second
> click or a change by someone else in between is refused. Percentages are above
> -100 and at most 1000. An item whose new price would be below zero keeps its
> price, and items added after the start are left alone. A run that failed, or
> that no worker touched for 15 minutes, can go on where it stopped. New columns
> `total_count`, `processed_count` and `failure_reason` on
> `catalogue_price_changes`; `filters` also holds the search of the list. A run
> stops when a filter is gone, rather than changing other items than were meant.
> `RecordAudit::many()` writes the entries of a chunk with one insert.

## Context & goals

First half of plan row #7 ([TASK-0008](../tasks/TASK-0008-design-catalogue-quotes-tax-numbering.md);
SOW #38, #41, #42, #44). Gates M2 (plan rows 73-80) and is the input for
invoices and payments (TASK-0009).

1. **The install-wide money rule** comes first. It applies to every money
   value in every module, including `deals.value`, and supports currencies
   with 0, 2 or 3 minor-unit digits (for example JPY, AUD, KWD/BHD/OMR).
   User decision 2026-12-11 (TASK-0008 implementation notes). It
   **replaces the provisional `deals.value` definition of
   [DES-0007](DES-0007-crm-core-domain-schema.md)** (K19).
2. Tax calculation for inclusive and exclusive prices with per-line or
   per-document rounding (DES-0002 `catalogue.tax`).
3. Catalogue items, CSV import and bulk price update.
4. Numbering service (Platform), PDF rendering (Platform) with the
   extension -> pack -> core view order (ADR-0006), and public document
   links (Platform) with expiry and an acceptance record.
5. Quotes: lines, discounts, totals, statuses, sending, online acceptance.

Ownership (DES-0001): Catalogue owns tax rates and the money/tax calculator
(D11); Platform owns numbering, PDF rendering and shared money primitives
(D10); Quotes owns quotes. Invoices and payments are TASK-0009; this design
lists only what TASK-0009 consumes.

## Decisions

### The money rule (install-wide)

| #   | Decision                                                                                                                                                                                                                                                                                                                                       | Why                                                                                                                                                               |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| M1  | **One currency per install**: `platform.regional.currency` (ISO 4217). Documents snapshot it in a `currency` column. The setting can no longer change once any money value is stored (deal value, quote, invoice, payment, catalogue price).                                                                                                   | Single-brand installs (ADR-0004); no FX in Phase 1; a later change would silently re-label stored amounts.                                                        |
| M2  | **Minor units come from a bundled ISO 4217 table** in Platform (`Data\Currency::minorUnits()`: 0, 2 or 3; for example JPY 0, AUD 2, KWD/BHD/OMR/TND/JOD/IQD/LYD 3).                                                                                                                                                                            | ISO 4217 is the legal reference; CLDR "display" digits differ for some currencies.                                                                                |
| M3  | **Storage: every money column is `decimal(19, 4)`**; every **amount** (line totals, tax, document totals, payments, deal value) is stored already rounded to the currency's minor units; only **unit prices and cost prices** may use all 4 decimal places. Quantities are `decimal(15, 4)`; tax and discount percentages are `decimal(7, 4)`. | Four places cover 3-digit currencies with headroom and allow fractional unit prices (per litre, per minute); one column type everywhere keeps migrations uniform. |
| M4  | **In PHP, money is a value object, never a float**: Platform `Data\Money` (amount as a `BcMath\Number` from PHP 8.4's bcmath extension, scale 4), with an Eloquent cast `Data\Casts\AsMoney` (reads and writes the string form, for example `"1234.5000"`). Arithmetic uses `BcMath\Number`; no `float`, no `round()`.                         | Exact decimal maths without a new dependency (bcmath is already an install requirement, DES-0006).                                                                |
| M5  | **Rounding mode is half-up (away from zero)** to the currency's minor units; not configurable in Phase 1.                                                                                                                                                                                                                                      | The usual commercial and tax-authority rule; one rule everywhere.                                                                                                 |
| M6  | **When rounding happens**: (a) each line amount after its line discount; (b) each share of a document discount; (c) tax, per line or per rate group per `catalogue.tax.rounding`; (d) never again: subtotals and totals are sums of already-rounded parts.                                                                                     | "No rounding drift" (#41): the printed parts always add up to the printed total.                                                                                  |
| M7  | **Amounts cross the wire as strings**: Inertia props and JSON carry `"1234.50"` (rounded to minor units) plus a shared `currency` prop (`code`, `minorUnits`, `locale`). The frontend formats with `Intl.NumberFormat` and **never computes authoritative totals**; the quote builder asks the server for totals (`useHttp`, debounced).       | JavaScript numbers are floats; one calculator (PHP) is the source of truth.                                                                                       |
| M8  | **Formatting** on the server uses `NumberFormatter` (intl) with the install locale and currency, forcing the ISO minor-unit count; PDFs, emails, exports and merge fields use it. CSV exports write plain decimal strings (`1234.50`), not formatted text.                                                                                     | Locale-correct display; machine-readable exports.                                                                                                                 |
| M9  | **Amount basis follows `catalogue.tax.prices_include_tax`**: when prices include tax, catalogue prices, deal values and the headline "total" users enter are tax-inclusive; otherwise tax-exclusive. Documents store both net and tax so either basis can be reported.                                                                         | Users enter numbers the way they quote them; reports can still use net figures.                                                                                   |
| M10 | **This rule replaces DES-0007's provisional `deals.value`**: `deals.value` becomes `decimal(19, 4)` with `AsMoney`, rounded to minor units on write, in the M9 basis.                                                                                                                                                                          | User decision 2026-12-11 (DES-0007 K19).                                                                                                                          |

### Tax, catalogue, quotes, numbering, documents

| #   | Decision                                                                                                                                                                                                       | Why                                                                                                           |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| T1  | **One tax rate per line** (a 0% rate for exempt items); no compound or multi-level taxes in Phase 1.                                                                                                           | Meets GST/VAT-style taxes; compound taxes (for example some US/Canadian cases) are a later extension.         |
| T2  | **Documents snapshot their tax setup**: `prices_include_tax`, rounding mode, and per line the rate's name and percentage.                                                                                      | Changing settings or rates never alters a sent quote or issued invoice.                                       |
| T3  | **Document discounts are allocated to lines** pro rata by line amount before tax, using the largest-remainder method so the shares sum exactly to the discount.                                                | Tax must be computed on discounted amounts per rate; exact sums.                                              |
| T4  | **Catalogue custom attributes are custom fields** on `catalogue.item` (DES-0005); no attribute tables.                                                                                                         | One engine for typed, filterable, searchable attributes (tyre size, load rating).                             |
| T5  | **Numbers are assigned inside the document's transaction** with the sequence row locked (`lockForUpdate`), so a rollback also rolls back the counter: gap-free.                                                | #44 gap-free invoice numbers; quotes use the same service.                                                    |
| T6  | **Quotes get their number at creation and are never hard-deleted** (cancelled instead).                                                                                                                        | Users can refer to a draft by number; no gaps.                                                                |
| T7  | **A sent quote is immutable**; changes are made by "Revise", which copies it into a new draft with a new number; sending the revision supersedes the original.                                                 | The customer's PDF and link always match the stored quote; acceptance is unambiguous.                         |
| T8  | **Public links are random tokens, not Laravel signed URLs**: a `public_links` row per document and purpose with a SHA-256 hash for lookup, the token stored encrypted for resending, an expiry and revocation. | Revocable (supersede, cancel), resend-safe, short URLs, independent of `APP_KEY` rotation; Billing reuses it. |
| T9  | **PDFs are rendered with `barryvdh/laravel-dompdf`** (approved) from Blade views resolved by key with the order extension -> pack -> core; the PDF of every sent version is stored on the private disk.        | No browser on the VPS (PLAN-0001 package list); the sent file is the record.                                  |

## Domain model

```mermaid
erDiagram
    TAX_RATE ||--o{ CATALOGUE_ITEM : "default rate"
    CATALOGUE_ITEM ||--o{ QUOTE_LINE : "priced from (optional)"
    TAX_RATE ||--o{ QUOTE_LINE : "applied (snapshot)"
    DEAL ||--o{ QUOTE : "quoted"
    CONTACT ||--o{ QUOTE : "addressed to"
    QUOTE ||--o{ QUOTE_LINE : "has"
    QUOTE |o--o| QUOTE : "revised from"
    QUOTE ||--o{ PUBLIC_LINK : "shared by"
    NUMBER_SEQUENCE ||--o{ QUOTE : "numbers"
```

### Quote lifecycle

```mermaid
stateDiagram-v2
    [*] --> Draft: CreateQuote (number assigned)
    Draft --> Sent: SendQuote (PDF stored, link issued, email)
    Sent --> Accepted: AcceptQuote (public link)
    Sent --> Superseded: revision sent / another quote accepted
    Draft --> Superseded: another quote accepted
    Draft --> Cancelled: CancelQuote
    Sent --> Cancelled: CancelQuote
    Accepted --> [*]
```

"Expired" is derived, not stored: a `sent` quote whose `valid_until` is
before today in the install timezone. Expired, superseded and cancelled
quotes cannot be accepted; the public page says so.

## Calculation (Catalogue `Actions\CalculateTotals`)

Input `Data\DocumentInput`: lines (`quantity`, `unit_price`, optional line
discount `{type: percent|amount, value}`, tax rate), optional document
discount, `prices_include_tax`, rounding mode (`per_line` /
`per_document`), currency. Output `Data\DocumentTotals`: per line
`subtotal`, `discount`, `document_discount_share`, `net`, `tax`, `total`;
per tax rate `{name, percent, net, tax}`; document `subtotal`,
`discount_total`, `net_total`, `tax_total`, `total`. `R()` = round half-up
to minor units.

| Step                  | Exclusive prices                                                                                                             | Inclusive prices                                                                         |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| 1 Line amount         | `subtotal = R(quantity x unit_price)`                                                                                        | same (amount is gross)                                                                   |
| 2 Line discount       | `discount = R(subtotal x pct / 100)` or the amount (<= subtotal); `amount = subtotal - discount`                             | same                                                                                     |
| 3 Document discount   | Allocate `R(sum(amount) x pct / 100)` or the amount to lines pro rata, largest remainder (T3); `amount -= share`             | same                                                                                     |
| 4 Tax, `per_line`     | `tax = R(amount x rate / 100)`; `net = amount`; `total = net + tax`                                                          | `tax = R(amount x rate / (100 + rate))`; `total = amount`; `net = total - tax`           |
| 4 Tax, `per_document` | Per rate group: `tax_g = R(sum(amount) x rate / 100)`; distribute `tax_g` back to lines (largest remainder) for line display | Per rate group: `tax_g = R(sum(amount) x rate / (100 + rate))`; distributed the same way |
| 5 Totals              | `net_total = sum(net)`, `tax_total = sum(tax_g or line tax)`, `total = net_total + tax_total`                                | `total = sum(amount)`, `tax_total` as left, `net_total = total - tax_total`              |

Rules: quantities > 0; unit prices >= 0; discounts never make an amount
negative; percentage discounts 0-100. Exactness is guaranteed by
construction (M6); property tests generate random documents in 0-, 2- and
3-digit currencies and assert that lines and rate groups sum to the totals.

## Database schema

> **2026-12-11 - database-engineer - schema reviewed:** confirmed the
> architect's draft (DES-0003/0005/0007 conventions; money columns per M3:
> `decimal(19, 4)` amounts and prices, `decimal(15, 4)` quantities,
> `decimal(7, 4)` percentages). Non-behavioural corrections:
> `quotes.issue_date` and `valid_until` are nullable (they are set at send,
> so drafts have none); `quote_lines.tax_rate_id` is not nullable (T1: every
> line has a rate, and its snapshot columns are already required);
> `public_links` lookup index includes `purpose`; added the notes below on
> SQLite decimal reads and aggregates, explicit rounding before writes,
> numbering locks (row creation, lock order, deadlock retry, SQLite
> behaviour, rendered number length), public link counters and key
> rotation, and confirmed the `deals.value` replacement and where `bcmath`
> is recorded. Behavioural points (SKU case rules, retry safety of bulk
> price changes) are open questions for the user, not applied. Migrations:
> plan rows 73, 75, 76, 77.
>
> **2026-12-11 - software-architect - user decisions applied:** the user
> approved the recommended answers to the review questions (now resolved):
> (1) SKUs match case-insensitively: new unique `sku_normalized` (trimmed,
> upper-cased, set by the model/Action, never by users) for uniqueness,
> import matching and search; `sku` keeps the value as entered; (2) bulk
> price changes run as recorded, resumable runs in the new
> `catalogue_price_changes` table (mirrors `import_runs`), each chunk
> updating items, writing audit rows and advancing `processed_until_id` in
> one transaction; (3) Quotes treats the new Pipelines `DealDeleted` event
> like `DealLost` and also cancels the deal's draft and sent quotes. The
> `ext-bcmath`/`ext-intl` composer.json entry below stays a recommendation
> (not approved). The added columns follow the conventions above.
>
> **2026-12-11 - software-architect - update:** the user has since approved
> `ext-bcmath` and `ext-intl` in `composer.json`, and they are now required
> there; the recommendation in the `bcmath` schema note below is done.

### Platform (numbering, public links; money primitives have no tables)

| Table              | Column                              | Type                      | Null | Index / FK                                      | Notes                                                                                              |
| ------------------ | ----------------------------------- | ------------------------- | ---- | ----------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `number_sequences` | `id`                                | bigint unsigned increment | no   | PK                                              |                                                                                                    |
| `number_sequences` | `key`                               | string(64)                | no   | unique                                          | Registered sequence key: `quotes.quote`, `billing.invoice`                                         |
| `number_sequences` | `pattern`                           | string(100)               | no   |                                                 | Tokens below; must contain `{SEQ}` or `{SEQ:n}`                                                    |
| `number_sequences` | `next_number`                       | bigint unsigned           | no   |                                                 | `default(1)`; admins may only raise it                                                             |
| `number_sequences` | `reset_period`                      | string(10)                | no   |                                                 | `ResetPeriod`: `never`, `yearly`, `monthly`; `default('never')`                                    |
| `number_sequences` | `current_period`                    | string(7)                 | yes  |                                                 | `2026` or `2026-12` in the install timezone; a new period resets `next_number` to 1                |
| `number_sequences` | `updated_by`                        | foreignId -> `users.id`   | yes  | index; FK `restrictOnDelete`                    | Null when seeded                                                                                   |
| `number_sequences` | timestamps                          |                           |      |                                                 |                                                                                                    |
| `public_links`     | `id`                                | bigint unsigned increment | no   | PK                                              |                                                                                                    |
| `public_links`     | `purpose`                           | string(50)                | no   |                                                 | `quotes.view`, later `billing.invoice_view`                                                        |
| `public_links`     | `subject_type`                      | string(100)               | no   | index (`subject_type`, `subject_id`, `purpose`) | Morph alias; the index serves "active link for this subject and purpose" and revocation by subject |
| `public_links`     | `subject_id`                        | bigint unsigned           | no   |                                                 |                                                                                                    |
| `public_links`     | `token_hash`                        | char(64)                  | no   | unique                                          | SHA-256 of the 40-character random token; `utf8mb4_bin` on MySQL                                   |
| `public_links`     | `token`                             | text                      | no   |                                                 | `encrypted` cast, so resends reuse the same link                                                   |
| `public_links`     | `expires_at`                        | datetime                  | yes  |                                                 | Null = no expiry (state rules still apply)                                                         |
| `public_links`     | `revoked_at`                        | datetime                  | yes  |                                                 |                                                                                                    |
| `public_links`     | `first_viewed_at`, `last_viewed_at` | datetime                  | yes  |                                                 | Viewed tracking (Billing needs it for invoices)                                                    |
| `public_links`     | `view_count`                        | unsigned integer          | no   |                                                 | `default(0)`                                                                                       |
| `public_links`     | timestamps                          |                           |      |                                                 |                                                                                                    |

### Catalogue (module `catalogue`)

| Table                     | Column                      | Type                        | Null | Index / FK                                        | Notes                                                                                                                                             |
| ------------------------- | --------------------------- | --------------------------- | ---- | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `tax_rates`               | `id`                        | bigint unsigned increment   | no   | PK                                                |                                                                                                                                                   |
| `tax_rates`               | `key`                       | string(64)                  | no   | unique                                            | Pack/install key, for example `standard`, `exempt`                                                                                                |
| `tax_rates`               | `name`                      | string(100)                 | no   |                                                   | Printed label ("GST", "VAT 20%")                                                                                                                  |
| `tax_rates`               | `percent`                   | decimal(7, 4)               | no   |                                                   | 0-100; a rate in use is never edited, it is archived and replaced                                                                                 |
| `tax_rates`               | `position`                  | unsigned integer            | no   |                                                   | `default(0)`                                                                                                                                      |
| `tax_rates`               | `archived_at`               | timestamp                   | yes  |                                                   |                                                                                                                                                   |
| `tax_rates`               | timestamps                  |                             |      |                                                   |                                                                                                                                                   |
| `catalogue_items`         | `id`                        | bigint unsigned increment   | no   | PK                                                |                                                                                                                                                   |
| `catalogue_items`         | `type`                      | string(10)                  | no   | index (`type`, `name`)                            | `ItemType`: `product`, `service`                                                                                                                  |
| `catalogue_items`         | `sku`                       | string(64)                  | yes  |                                                   | As entered, for display and documents                                                                                                             |
| `catalogue_items`         | `sku_normalized`            | string(64)                  | yes  | unique                                            | Trimmed and upper-cased by the model/Action, never by users; uniqueness, import matching and SKU search (case-insensitive); several NULLs allowed |
| `catalogue_items`         | `name`                      | string(255)                 | no   | index (`name`, `id`); FULLTEXT (MySQL)            |                                                                                                                                                   |
| `catalogue_items`         | `description`               | text                        | yes  |                                                   | Default line description                                                                                                                          |
| `catalogue_items`         | `unit`                      | string(20)                  | yes  |                                                   | "each", "hour"                                                                                                                                    |
| `catalogue_items`         | `cost_price`                | decimal(19, 4)              | yes  |                                                   | Visible with `catalogue.item.view_cost` only                                                                                                      |
| `catalogue_items`         | `sell_price`                | decimal(19, 4)              | no   |                                                   | In the M9 basis                                                                                                                                   |
| `catalogue_items`         | `tax_rate_id`               | foreignId -> `tax_rates.id` | yes  | index; FK `restrictOnDelete`                      | Null = `catalogue.tax.default_tax_rate_id`                                                                                                        |
| `catalogue_items`         | `is_active`                 | boolean                     | no   |                                                   | `default(true)`; inactive items are hidden from the quote builder                                                                                 |
| `catalogue_items`         | `archived_at`               | timestamp                   | yes  |                                                   |                                                                                                                                                   |
| `catalogue_items`         | `created_by`, `updated_by`  | foreignId -> `users.id`     | yes  | index each; FK `restrictOnDelete`                 | Imports set the importing user                                                                                                                    |
| `catalogue_items`         | timestamps                  |                             |      |                                                   |                                                                                                                                                   |
| `catalogue_price_changes` | `id`                        | bigint unsigned increment   | no   | PK                                                | One bulk price change run (mirrors `import_runs`, DES-0007)                                                                                       |
| `catalogue_price_changes` | `filters`                   | json                        | no   |                                                   | List filter snapshot (DES-0005 format)                                                                                                            |
| `catalogue_price_changes` | `target`                    | string(10)                  | no   |                                                   | `sell`, `cost`                                                                                                                                    |
| `catalogue_price_changes` | `operation`                 | string(10)                  | no   |                                                   | `percent`, `amount`, `set`                                                                                                                        |
| `catalogue_price_changes` | `value`                     | decimal(19, 4)              | no   |                                                   | Percentage or amount (M3)                                                                                                                         |
| `catalogue_price_changes` | `status`                    | string(12)                  | no   |                                                   | `queued`, `running`, `completed`, `failed`                                                                                                        |
| `catalogue_price_changes` | `processed_until_id`        | bigint unsigned             | no   |                                                   | `default(0)`; checkpoint: last item id applied, items processed in `id` order                                                                     |
| `catalogue_price_changes` | `item_count`                | unsigned integer            | no   |                                                   | `default(0)`; items changed so far                                                                                                                |
| `catalogue_price_changes` | `started_by`                | foreignId -> `users.id`     | no   | index (`started_by`, `id`); FK `restrictOnDelete` |                                                                                                                                                   |
| `catalogue_price_changes` | `started_at`, `finished_at` | datetime                    | yes  |                                                   |                                                                                                                                                   |
| `catalogue_price_changes` | timestamps                  |                             |      |                                                   |                                                                                                                                                   |

### Quotes (module `quotes`)

| Table         | Column                                                                   | Type                              | Null | Index / FK                                                              | Notes                                                                                          |
| ------------- | ------------------------------------------------------------------------ | --------------------------------- | ---- | ----------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| `quotes`      | `id`                                                                     | bigint unsigned increment         | no   | PK                                                                      |                                                                                                |
| `quotes`      | `number`                                                                 | string(50)                        | no   | unique                                                                  | From `quotes.quote` sequence (T6)                                                              |
| `quotes`      | `deal_id`                                                                | foreignId -> `deals.id`           | no   | index (`deal_id`, `status`); FK `restrictOnDelete`                      |                                                                                                |
| `quotes`      | `contact_id`                                                             | foreignId -> `contacts.id`        | no   | index; FK `restrictOnDelete`                                            | Recipient; re-pointed on contact merge                                                         |
| `quotes`      | `owner_id`                                                               | foreignId -> `users.id`           | yes  | index (`owner_id`, `status`, `created_at`, `id`); FK `restrictOnDelete` | Copied from the deal; follows `DealOwnerChanged` while not accepted                            |
| `quotes`      | `team_id`                                                                | foreignId -> `teams.id`           | yes  | index (`team_id`, `status`, `created_at`, `id`); FK `restrictOnDelete`  |                                                                                                |
| `quotes`      | `status`                                                                 | string(12)                        | no   | index (`status`, `created_at`, `id`)                                    | `QuoteStatus`: `draft`, `sent`, `accepted`, `superseded`, `cancelled`                          |
| `quotes`      | `title`                                                                  | string(255)                       | yes  |                                                                         |                                                                                                |
| `quotes`      | `issue_date`                                                             | date                              | yes  |                                                                         | `Y-m-d`; set at send (null while draft)                                                        |
| `quotes`      | `valid_until`                                                            | date                              | yes  |                                                                         | `Y-m-d`; issue date + `quotes.defaults.valid_days`, set at send                                |
| `quotes`      | `currency`                                                               | char(3)                           | no   |                                                                         | Snapshot (M1)                                                                                  |
| `quotes`      | `prices_include_tax`                                                     | boolean                           | no   |                                                                         | Snapshot (T2)                                                                                  |
| `quotes`      | `tax_rounding`                                                           | string(12)                        | no   |                                                                         | Snapshot: `per_line`, `per_document`                                                           |
| `quotes`      | `discount_type`                                                          | string(10)                        | yes  |                                                                         | `percent`, `amount`                                                                            |
| `quotes`      | `discount_value`                                                         | decimal(19, 4)                    | yes  |                                                                         |                                                                                                |
| `quotes`      | `subtotal`, `discount_total`, `net_total`, `tax_total`, `total`          | decimal(19, 4)                    | no   |                                                                         | `default(0)`; rounded to minor units                                                           |
| `quotes`      | `intro`, `terms`                                                         | text                              | yes  |                                                                         | Defaults from `quotes.defaults`                                                                |
| `quotes`      | `pdf_path`                                                               | string(255)                       | yes  |                                                                         | Stored PDF of the sent version (private disk)                                                  |
| `quotes`      | `revised_from_id`                                                        | foreignId -> `quotes.id`          | yes  | index; FK `restrictOnDelete`                                            | T7                                                                                             |
| `quotes`      | `sent_at`, `accepted_at`, `superseded_at`, `cancelled_at`                | datetime                          | yes  |                                                                         |                                                                                                |
| `quotes`      | `accepted_name`                                                          | string(255)                       | yes  |                                                                         | Typed name (acceptance record)                                                                 |
| `quotes`      | `accepted_ip`                                                            | string(45)                        | yes  |                                                                         |                                                                                                |
| `quotes`      | `accepted_user_agent`                                                    | string(255)                       | yes  |                                                                         |                                                                                                |
| `quotes`      | `created_by`                                                             | foreignId -> `users.id`           | yes  | index; FK `restrictOnDelete`                                            |                                                                                                |
| `quotes`      | timestamps                                                               |                                   |      |                                                                         | No soft delete (T6)                                                                            |
| `quote_lines` | `id`                                                                     | bigint unsigned increment         | no   | PK                                                                      |                                                                                                |
| `quote_lines` | `quote_id`                                                               | foreignId -> `quotes.id`          | no   | index (`quote_id`, `position`); FK `cascadeOnDelete`                    | Lines are part of the quote aggregate (quotes are never deleted)                               |
| `quote_lines` | `position`                                                               | unsigned integer                  | no   |                                                                         | `default(0)`                                                                                   |
| `quote_lines` | `catalogue_item_id`                                                      | foreignId -> `catalogue_items.id` | yes  | index; FK `restrictOnDelete`                                            | Null for custom lines                                                                          |
| `quote_lines` | `sku`                                                                    | string(64)                        | yes  |                                                                         | Snapshot                                                                                       |
| `quote_lines` | `description`                                                            | text                              | no   |                                                                         |                                                                                                |
| `quote_lines` | `quantity`                                                               | decimal(15, 4)                    | no   |                                                                         |                                                                                                |
| `quote_lines` | `unit`                                                                   | string(20)                        | yes  |                                                                         |                                                                                                |
| `quote_lines` | `unit_price`                                                             | decimal(19, 4)                    | no   |                                                                         | Up to 4 decimals (M3)                                                                          |
| `quote_lines` | `cost_price`                                                             | decimal(19, 4)                    | yes  |                                                                         | Snapshot for margin; never shown to customers                                                  |
| `quote_lines` | `discount_type`, `discount_value`                                        | string(10), decimal(19, 4)        | yes  |                                                                         |                                                                                                |
| `quote_lines` | `tax_rate_id`                                                            | foreignId -> `tax_rates.id`       | no   | index; FK `restrictOnDelete`                                            | Every line has a rate (T1; 0% `exempt` for untaxed lines); the index also serves "rate in use" |
| `quote_lines` | `tax_name`                                                               | string(100)                       | no   |                                                                         | Snapshot (T2)                                                                                  |
| `quote_lines` | `tax_percent`                                                            | decimal(7, 4)                     | no   |                                                                         | Snapshot                                                                                       |
| `quote_lines` | `subtotal`, `discount`, `document_discount_share`, `net`, `tax`, `total` | decimal(19, 4)                    | no   |                                                                         | Calculator output (rounded)                                                                    |

**Change to `deals` (M10):** `deals.value` becomes `decimal(19, 4)`,
nullable, cast `AsMoney`, rounded to minor units on write. Pipelines'
migration (plan row 42) uses this definition instead of DES-0007's
provisional `decimal(15, 2)`.

Confirmed by database-engineer (2026-12-11): this replaces DES-0007's
provisional `deals.value` (K19). DES-0007's NULL-safe sort note still
applies (the column stays nullable), board and dashboard sums follow the
aggregate rule below, and the main session records the amending note on
DES-0007 (knock-on table).

**Morph aliases:** `catalogue.item`, `catalogue.tax_rate`, `quotes.quote`,
`platform.number_sequence`, `platform.public_link`.

**Schema notes** (database-engineer review, for plan rows 42, 73, 75-77 and
TASK-0009):

| Topic                     | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| ------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| MySQL decimals            | `DECIMAL(19, 4)` is exact; PDO returns it as a string (for example `"1234.5000"`), so `AsMoney` reads it directly. `SUM()` of a `decimal(19, 4)` column returns an exact decimal string with scale 4.                                                                                                                                                                                                                                                                                                                                              |
| Rounding before writes    | `AsMoney` writes `BcMath\Number::round(4, RoundingMode::HalfAwayFromZero)` as a string (amounts via `AsMoney::rounded()` to minor units first). MySQL would silently round extra decimals itself and SQLite would keep them, so the cast never leaves rounding to the database.                                                                                                                                                                                                                                                                    |
| SQLite reads (dev, tests) | Decimal columns have NUMERIC affinity: written strings are stored as INTEGER (`"12.0000"`) or REAL (`"12.5000"`), and PDO returns PHP `int`/`float`. `AsMoney::get()` accepts `int`/`float` **from the database only** and normalises with `sprintf('%.4F', $value)` before building the `Number`; never `(string) $float`, which produces exponent notation such as `1.0E+15` that `BcMath\Number` rejects. REAL keeps about 15 significant digits, so values above roughly 10^11 with 4 decimals can lose their last digits in development only. |
| SQLite filters            | Comparisons against bound decimal strings are exact for the stored literals (the bound value gets the same NUMERIC conversion), so `=`, `<`, `BETWEEN` filters behave as on MySQL for realistic values.                                                                                                                                                                                                                                                                                                                                            |
| Aggregates                | SQL `SUM()` on SQLite returns `int` or a `float` with accumulated binary error (ten times `0.1` is `0.9999999999999999`). Every aggregate is normalised with the same `sprintf('%.4F')` step, wrapped in `Money`, and rounded to minor units; errors stay far below `0.00005` for realistic row counts. On MySQL no normalisation is needed but the same code path runs.                                                                                                                                                                           |
| Tests                     | Unit tests for `AsMoney` cover: string, `int` and `float` reads; a float that `(string)` would print in exponent form; rejecting floats on write; rounding on write for 0-, 2- and 3-digit currencies. Feature tests that assert sums run on SQLite through the normalised path. Exactness of MySQL aggregates is checked on MySQL (Sail) in plan row 108 until the MySQL CI job exists (deferred to Phase 2, ADR-0007 note).                                                                                                                      |
| Numbering: row creation   | A missing sequence row is created with `insertOrIgnore()` on the unique `key` and then read with `SELECT ... FOR UPDATE`; never "select, insert if missing", which races two first documents into a unique violation. Packs and `crm:upgrade` normally create the rows in advance.                                                                                                                                                                                                                                                                 |
| Numbering: locks          | The lock is a record lock on the unique `key` index (no gap lock). Take it **last** in the document transaction, just before inserting the document, after any other row locks (deal, quote), so lock order is the same everywhere and the hot row is held for milliseconds. No PDF rendering, mail or HTTP inside that transaction. Run the transaction with `DB::transaction(..., attempts: 3)`: a deadlock rolls back the counter with the document, so a retry stays gap-free.                                                                 |
| Numbering: SQLite         | `lockForUpdate()` is a no-op; SQLite allows one writer, so a concurrent writer waits up to the busy timeout or fails with "database is locked" instead of producing a duplicate. Concurrency tests run on MySQL only (plan row 75); the unique index on each document number is the backstop on both engines.                                                                                                                                                                                                                                      |
| Numbering: length         | Saving a pattern validates that its longest rendering (`{SEQ}` up to 20 digits) fits the document's `number` column (`string(50)`), so strict mode never rejects an issued number.                                                                                                                                                                                                                                                                                                                                                                 |
| Public links              | Views update counters atomically (`UPDATE ... SET view_count = view_count + 1, last_viewed_at = ?, first_viewed_at = COALESCE(first_viewed_at, ?)`), not read-modify-write. Lookup by `token_hash` does not depend on `APP_KEY`, but decrypting `token` for a resend does: keep rotated keys in `APP_PREVIOUS_KEYS`, otherwise a resend issues a new link. `IssuePublicLink` runs under the subject's row lock so two sends cannot create two active links.                                                                                        |
| Bulk price audit          | Each 500-item chunk updates the items and inserts their audit rows (one multi-row insert) in one transaction (DES-0003 A8). A full reprice of 50,000 items adds 50,000 audit rows, which the DES-0003 growth notes cover.                                                                                                                                                                                                                                                                                                                          |
| Key sizes                 | Widest keys: `public_links` (`subject_type`, `subject_id`, `purpose`) 608 bytes, `catalogue_items` (`name`, `id`) 1,028, `quotes` (`owner_id`, `status`, `created_at`, `id`) 68; all far below 3,072.                                                                                                                                                                                                                                                                                                                                              |
| `bcmath` requirement      | Recorded as a server requirement in ADR-0007 section 3 and checked by `crm:install`/`crm:upgrade` (DES-0006 environment checks, step 2); M4 refers to it. `BcMath\Number` also needs PHP 8.4, which both already require. TASK-0013 or the first money task should add `"ext-bcmath": "*"` and `"ext-intl": "*"` to `composer.json` so Composer refuses an install without them (needs the user's approval as a dependency change).                                                                                                                |

## Application structure

### Platform money primitives (public: `Data`, `Contracts`)

| Piece                      | Contract                                                                                                                                                                                                                                                                       |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `Data\Currency`            | `code`, `minorUnits()` from the bundled ISO 4217 table; `Currency::install()` reads `platform.regional.currency`                                                                                                                                                               |
| `Data\Money`               | Immutable; `of(string\|BcMath\Number, ?Currency)`, `plus`, `minus`, `times(string)`, `percent(string)`, `rounded()` (half-up to minor units), `allocate(list $weights)` (largest remainder), `isZero`, `compare`, `toString()` (scale 4), `toMinorString()` (minor-unit scale) |
| `Data\Casts\AsMoney`       | Eloquent cast for `decimal(19, 4)` columns; rejects floats; `AsMoney::rounded()` variant rounds amounts on write                                                                                                                                                               |
| `Contracts\MoneyFormatter` | `format(Money): string` with intl `NumberFormatter` (install locale, ISO minor units); used by PDFs, mail, merge fields                                                                                                                                                        |
| Validation rule            | Trait `Contracts\Concerns\MoneyRules` (Platform, like the DES-0003 traits): string matching `^-?\d{1,15}(\.\d{1,4})?$`, amounts limited to the currency's minor units                                                                                                          |
| Shared Inertia prop        | `currency: {code, minorUnits, locale}`; frontend helper `resources/js/lib/money.ts` `formatMoney(amount: string)` (display only)                                                                                                                                               |

Settings validation (Platform): `platform.regional.currency` is locked once
any registered money table has rows (each module registers its money tables
with Platform's settings guard).

**SQLite (development and tests):** `decimal` columns have NUMERIC affinity
and SQL `SUM()` can return floats. Rules: amounts are always read through
`AsMoney` (string, rounded); aggregates used for display are wrapped in
`Money::of()` and rounded in PHP; calculator tests run in PHP and are
engine-independent; aggregate exactness is verified on MySQL in plan
row 108.

### Catalogue

| Piece                   | Design                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Items                   | CRUD, archive, active flag; custom attributes through custom fields on `catalogue.item` (record type: custom fields yes, tags no, documents yes)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| List                    | `catalogue.items` (DES-0005 list registry): type, sku, name, sell price, tax rate, active, `cf.*`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| Search (quote builder)  | `Queries\ItemSearch`: `sku_normalized` prefix (term trimmed and upper-cased), name FULLTEXT/LIKE (DES-0007 `FullTextSearch`), searchable custom text fields prefix (DES-0007 K12); active, not archived; 20 results                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| CSV import (#38)        | Platform import framework importer `catalogue.items`: match by `sku_normalized` (case-insensitive; update) else create; columns map to item fields and `cf.<key>`; prices validated with `MoneyRules`; tax rate by key or name; report CSV; audited                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| Bulk price update (#38) | `Actions\PreviewPriceChange` / `ApplyPriceChange(filters, target: sell\|cost, operation: percent\|amount\|set, value)`: filters use the list's filter format; preview shows the count and the first 50 changes; apply creates a `catalogue_price_changes` run and processes it in chunks of 500 items in `id` order in one queued job (`imports`); each chunk updates the items, inserts their audit rows and advances `processed_until_id` in one transaction, so a retried job continues from the checkpoint and never applies a change twice; the run (status, counts, starter) is visible on the catalogue page; rounding results to minor units (unit prices keep up to 4 decimals only when the operation is `set`); one audit entry per item (bulk insert) plus a summary entry `catalogue.items.repriced`; event `CatalogueItemsRepriced`. Existing quotes are not changed (T2) |
| Tax rates               | Admin list; a rate used by any document line cannot be edited (archive and create a new one); the default rate is `catalogue.tax.default_tax_rate_id`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| Calculator              | `Actions\CalculateTotals(DocumentInput): DocumentTotals` (above); pure, no database access; used by Quotes and Billing                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |

### Numbering (Platform `Actions\NextNumber`)

- Sequences are registered by modules (`NumberSequenceRegistry`: key,
  label, default pattern); rows are seeded by the pack `sequences` section
  or created with the default pattern when first needed.
- `NextNumber::handle(string $key, CarbonImmutable $at): string` must run
  inside the caller's transaction (it throws otherwise): `SELECT ... FOR
  UPDATE` on the row, reset `next_number` to 1 if the period changed,
  render the pattern, increment, save.
- Pattern tokens: `{SEQ}` / `{SEQ:n}` (zero-padded to n digits), `{YYYY}`,
  `{YY}`, `{MM}`, literal text (letters, digits, `-`, `/`, `.`, `_`).
  Dates are in the install timezone. Example `Q-{YYYY}-{SEQ:5}` ->
  `Q-2026-00042`. A `{YYYY}`/`{MM}` pattern without a matching reset period
  is allowed (numbers keep counting).
- Each document table has a unique index on its number, so a mistaken
  `next_number` cannot create duplicates; the admin can only raise
  `next_number` (Action rule) and pattern changes are audited.
- Concurrency test on MySQL (plan row 75): parallel processes issuing
  numbers produce no duplicates and no gaps; SQLite serialises writes.

### PDF documents (Platform `Actions\RenderDocument`)

| Piece      | Design                                                                                                                                                                                                                                             |
| ---------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| View keys  | `quotes.quote`, `billing.invoice`, `billing.receipt` (TASK-0009); registered by modules (`DocumentRegistry`: key, data builder)                                                                                                                    |
| Resolution | First existing of: `ext::documents.<key>` (installed extension namespace), `pack::documents.<key>` (`app/Modules/Platform/Packs/<pack>/views/documents/`), `<module>::documents.<key>` (core). Same order for the shared layout `documents.layout` |
| Layout     | Brand logo (raster), colours, legal and trading name, address, business identifiers with `show_on_documents`, page footer; custom fields of the record with `show_on_documents` via `CustomFields::documentValues()` (DES-0005)                    |
| Settings   | New group `platform.documents`: `paper_size` (`a4` or `letter`; default from the install locale's region: US/CA/MX/PH -> letter, else a4), `footer_text`                                                                                           |
| Rendering  | dompdf with DejaVu Sans (Unicode) and remote resources disabled (images embedded as data URIs); 10 s budget; sync for preview/download, stored when a document is sent                                                                             |
| Storage    | Private disk `documents/<module>/<year>/<id>-<number>.pdf`; served only through authorised routes or a valid public link                                                                                                                           |

### Public links (Platform `Actions\IssuePublicLink`, `Queries\ResolvePublicLink`)

- `IssuePublicLink(subject, purpose, ?expiresAt)` returns the existing
  active link for the subject and purpose or creates one (40-character
  random token; hash for lookup; encrypted token for resends).
- Public routes `/p/{token}` (Platform dispatcher by purpose) are outside
  auth, rate-limited per IP, `noindex`, and never log the token (request
  logging masks the path parameter).
- Resolution fails (410 page "This link is no longer valid") when revoked,
  expired, or when the subject's own state forbids it (checked by the
  purpose handler). Views update `first_viewed_at`, `last_viewed_at` and
  `view_count` (Billing uses this for "Viewed").
- Quotes: purpose `quotes.view`, expiry = end of `valid_until` + 30 days
  (the page shows "expired" instead of 404 in between), revoked when the
  quote is superseded or cancelled.

### Quotes

| Action (Quotes)                   | Rules and effects                                                                                                                                                                                                                                                                                                                                                                                                       |
| --------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `CreateQuote(deal)`               | `quotes.quote.create` + view access to the deal; deal open; copies contact, owner, team; snapshot currency and tax settings; number (T6); defaults from `quotes.defaults`                                                                                                                                                                                                                                               |
| `SaveQuoteLines(quote, lines)`    | Draft only; recalculates with `CalculateTotals`; catalogue lines copy description, sku, unit, price, cost and tax rate, all editable on the line                                                                                                                                                                                                                                                                        |
| `CalculateQuotePreview`           | `POST /quotes/calculate` (`useHttp`, debounced 300 ms): same calculator, no save (M7)                                                                                                                                                                                                                                                                                                                                   |
| `SendQuote(quote, message)`       | Draft only; at least one line; sets `issue_date`, `valid_until`; renders and stores the PDF; issues the public link; `SendCustomerMessage('quote_sent', ...)` with the PDF attached and `quote.accept_url` (DES-0008); timeline `quotes.sent`; supersedes `revised_from` if sent; `AdvanceDealToPurpose(deal, 'quotes.quote_sent')`; `QuoteSent` (follow-up rule, DES-0008)                                             |
| `ResendQuote(quote)`              | Sent only; same PDF and link                                                                                                                                                                                                                                                                                                                                                                                            |
| `ReviseQuote(quote)`              | Sent only; copies into a new draft (new number, `revised_from_id`)                                                                                                                                                                                                                                                                                                                                                      |
| `AcceptQuote(link, name, ip, ua)` | Public; locks the quote; must be sent and not expired; records the acceptance; supersedes the deal's other draft and sent quotes (revoking their links); sets the deal value to the quote total in the M9 basis (`UpdateDeal`); `AdvanceDealToPurpose(deal, 'quotes.quote_accepted')`; timeline; notification `quotes.quote_accepted` (DES-0008); `QuoteAccepted`; idempotent (a second accept shows the accepted page) |
| `CancelQuote(quote)`              | Draft or sent; revokes the link; `QuoteCancelled`                                                                                                                                                                                                                                                                                                                                                                       |

- **Listeners:** `DealWon`/`DealLost` cancel pending follow-up steps
  (`CancelScheduledActions`, DES-0008); `DealDeleted` (Pipelines, published
  when a deal is soft-deleted) is treated like `DealLost` and also cancels
  the deal's draft and sent quotes, revoking their links (user decision
  2026-12-11); `DealOwnerChanged` moves owner and
  team of the deal's non-accepted quotes; `ContactsMerged` re-points
  `contact_id` (merge participant).
- **Stage purposes** registered by Quotes: `quotes.quote_sent`,
  `quotes.quote_accepted` (DES-0007 `StagePurposeRegistry`). The
  mobile-service pack maps only "quote sent"; "quote accepted" is unmapped
  (no stage move) unless an admin sets it.
- **Merge fields** (`quote.*`): number, title, total, net total, tax total,
  valid until, accept URL, PDF link (DES-0008 provider registry).
- **Mark won helper:** the won dialog pre-fills the final value with the
  accepted quote's total (`Queries\AcceptedQuoteForDeal`).

### What TASK-0009 consumes

| Input                          | From                                                                                                 |
| ------------------------------ | ---------------------------------------------------------------------------------------------------- |
| Money rule, `Money`, `AsMoney` | M1-M10; invoice and payment amounts are `decimal(19, 4)` rounded to minor units                      |
| Calculator                     | `CalculateTotals` with the quote's snapshot settings (an invoice from a quote reproduces its totals) |
| Accepted quote                 | `Queries\AcceptedQuoteForDeal(deal): ?QuoteDocument` (lines and totals as Data)                      |
| Numbering                      | Sequence `billing.invoice`, number assigned at issue inside the issue transaction (gap-free, T5)     |
| PDF                            | View key `billing.invoice`, shared layout, `billing.payment_terms` content (DES-0002)                |
| Public links                   | Purpose `billing.invoice_view` (and pay), viewed tracking columns                                    |

### Permissions, settings, packs, events

| Item        | Definition                                                                                                                                                                                                                                                                                                                                                                        |
| ----------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Permissions | `catalogue.item.view`, `catalogue.item.view_cost`, `catalogue.item.update` (create, edit, archive, import, bulk price), `catalogue.tax_rate.update`, `catalogue.settings.update`; `quotes.quote.view.{s}`, `quotes.quote.create`, `quotes.quote.update.{s}` (draft edit, revise, cancel), `quotes.quote.send.{s}`; numbering and document settings use `platform.settings.update` |
| Defaults    | `agent`: item view, quotes `.own` + create/send; `manager`: quotes `.team`, item view cost; `admin`: all; `accounts`: quotes view `.all`, item view cost                                                                                                                                                                                                                          |
| Settings    | `catalogue.tax` (DES-0002); `quotes.defaults`: `valid_days` (30), `intro`, `terms`; `platform.documents` (new, above)                                                                                                                                                                                                                                                             |
| Pack        | `tax_rates` (Catalogue): the install answer's rate as `standard` plus `exempt` 0%; `sequences` (Platform): `quotes.quote` `Q-{SEQ:5}`, `billing.invoice` `INV-{SEQ:5}` unless the install gives a pattern; templates `quote_sent` (DES-0006); `custom_fields` on `catalogue.item` (DES-0006)                                                                                      |
| Events      | `CatalogueItemsRepriced`; `QuoteSent`, `QuoteAccepted`, `QuoteSuperseded`, `QuoteCancelled`                                                                                                                                                                                                                                                                                       |
| Timeline    | `quotes.sent`, `quotes.accepted`, `quotes.superseded`, `quotes.cancelled` (context = deal)                                                                                                                                                                                                                                                                                        |
| Audit       | Items, tax rates, sequences (pattern, next number), quotes (`RecordsAudit`); acceptance and bulk price change as business events                                                                                                                                                                                                                                                  |

## Request / data flow

```mermaid
sequenceDiagram
  participant U as Agent (quote builder)
  participant Q as Quotes
  participant C as Catalogue CalculateTotals
  participant P as Platform (NextNumber, RenderDocument, IssuePublicLink)
  participant M as Communications SendCustomerMessage
  participant K as Customer
  U->>Q: POST /quotes/calculate (debounced)
  Q->>C: DocumentInput
  C-->>U: DocumentTotals (strings)
  U->>Q: SendQuote
  Q->>P: RenderDocument('quotes.quote'), IssuePublicLink
  Q->>M: quote_sent (PDF + accept URL)
  K->>P: GET /p/{token}
  P->>Q: purpose quotes.view -> public quote page
  K->>Q: POST accept (typed name)
  Q-->>Q: AcceptQuote: supersede others, deal value, stage purpose, alert
```

## Authorization & tenancy

- Single-brand install (ADR-0004); one currency per install (M1).
- Quotes are scoped records (owner/team copied from the deal, ADR-0009);
  creating one needs view access to the deal.
- Cost prices are visible only with `catalogue.item.view_cost` (catalogue
  list, quote builder margin, line snapshots) and never on public pages,
  PDFs or exports without that permission.
- Public quote pages show only the quote, the brand and the acceptance
  form; access is by valid token only.

## Performance & scale

- Calculator is pure PHP; a 200-line quote calculates in milliseconds.
- Item search uses FULLTEXT/`sku` prefix; catalogue sizes up to ~50,000
  items at S1-S2.
- PDF rendering within 10 s; stored on send so resend and download do not
  re-render.
- Bulk price updates chunked (500) on the `imports` queue.
- Numbering holds one row lock for the rest of the document transaction;
  keep that transaction short (render PDFs after commit).

## Knock-on changes to approved designs

| Design   | Change (for the main session to record as an amending note)                                                                                                                                                                                                              |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| DES-0007 | `deals.value` is `decimal(19, 4)` with `AsMoney`, rounded to minor units, in the M9 basis; replaces the provisional `decimal(15, 2)` (K19)                                                                                                                               |
| DES-0002 | `platform.regional.currency` is locked once money values exist (M1); new settings groups `platform.documents` and `quotes.defaults`                                                                                                                                      |
| DES-0001 | Platform's public surface gains `Data\Money`, `Data\Currency`, `Data\Casts\AsMoney`, `Contracts\Concerns\MoneyRules`, `Contracts\MoneyFormatter` and the number-sequence, document and public-link registries, all inside the existing public folders (no new namespace) |
| DES-0007 | (also) Pipelines publishes `DealDeleted` when a deal is soft-deleted (recorded with DES-0010's amendment)                                                                                                                                                                |

## Open questions

- Resolved 2026-12-11 (user decisions): case-insensitive SKUs through
  `sku_normalized`; recorded, resumable bulk price change runs; Quotes
  handles `DealDeleted` like `DealLost`.
- None blocking. Compound or multi-level taxes (T1) and multi-currency are
  out of Phase 1; both would need a new design.
