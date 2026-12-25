---
id: LOG-2026-12-25
title: Issuing and sending invoices, recording payments
type: log
status: final
owner: main-session
created: 2026-12-25
updated: 2026-12-25
related:
    [
        PLAN-0001,
        TASK-0093,
        TASK-0104,
        TASK-0105,
        TASK-0106,
        TASK-0107,
        TASK-0108,
        TASK-0109,
        TASK-0110,
        TASK-0111,
        TASK-0112,
        TASK-0113,
        DES-0002,
        DES-0004,
        DES-0008,
        DES-0009,
        DES-0011,
    ]
tags: [m2, billing, pdf]
---

# 2026-12-25: Issuing and sending invoices, recording payments

## Summary

An invoice draft can now be turned into a numbered invoice with its dates, its
PDF and a link for the customer. From then on it cannot be changed. It can be
emailed to the customer, the CRM notes when they first open it, and an invoice
without payments can be voided.

Payments that came by bank transfer, cash or another way can be recorded and,
when entered by mistake, undone. The balance and status follow, the customer gets
a receipt, and accounts hears when an invoice is paid or too much was paid.

Staff can now do all of this on screen: a list of invoices, a page for each one
with its payments and history, a form for drafts, and a panel on the deal page.

The server side of online payments with Stripe is built and works against a
simulated Stripe. The link in the invoice email now opens a page where
the customer sees the invoice and can pay it.

An unpaid invoice becomes overdue the day after it was due. After 3, 7 and 14 days
the customer gets a reminder and accounts an alert, until it is paid or voided.

Administrators can see the automation rules, switch them on and off and change
when and with which message their steps run. A log shows what ran, what waits and
what failed.

They can also change the emails to customers, with a preview, and switch each one
on or off.

Numbering, document layout, quote defaults, automatic invoices and part payments
now have their settings pages.

## Done

- TASK-0104: Issue invoices with number and tax invoice PDF → in-review
- Checks for TASK-0104: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0105: Send, track, void and export invoices → in-review
- Checks for TASK-0105: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0106: Record payments and keep the balance right → in-review
- TASK-0108: Email a receipt for every payment → in-review
- Checks for TASK-0106 and TASK-0108: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0110: Build the invoices and payments pages → in-review
- Checks for TASK-0110: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0107: Take online payments with Stripe → in-review; installed `stripe/stripe-php` 24.0.0
- Checks for TASK-0107: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0109: Build the public invoice and pay page → in-review
- Checks for TASK-0109: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0111: Mark invoices overdue and remind customers → in-review
- Checks for TASK-0111: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0112: Build the automation rules page → in-review
- Checks for TASK-0112: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0093: Build the template library pages → in-review
- Checks for TASK-0093: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0113: Build the numbering, document, quote and invoice settings pages → in-review
- Checks for TASK-0113: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.

## Status changes

| ID        | From    | To        |
| --------- | ------- | --------- |
| TASK-0093 | todo    | in-review |
| TASK-0104 | todo    | in-review |
| TASK-0105 | backlog | in-review |
| TASK-0106 | backlog | in-review |
| TASK-0108 | backlog | in-review |
| TASK-0107 | backlog | in-review |
| TASK-0109 | backlog | in-review |
| TASK-0110 | backlog | in-review |
| TASK-0111 | backlog | in-review |
| TASK-0112 | todo    | in-review |
| TASK-0113 | backlog | in-review |

## Decisions made

- An invoice counts as issued even when its PDF fails; the PDF is made again the
  next time someone opens it (DES-0011 amended).
- Only a person can issue a draft that is marked for review (DES-0011 amended).
- An invoice whose customer cannot be reached stays `issued`; accounts is alerted
  when the CRM wanted to send it by itself (DES-0011 amended).
- TASK-0108 was built together with TASK-0106, because the receipt belongs to the
  same step (DES-0011 amended).
- Quotes and invoices share one line editor; other modules add panels to the
  invoice page (DES-0011 amended).
- Refunds are read from Stripe's `refund.*` events, no publishable key is asked for,
  and open payment pages also end when the invoice is paid (DES-0011 amended).
- A payment that takes days counts as `processing` and is not offered again online;
  the customer's page never records a payment itself (DES-0011 amended).
- User decision: when several reminders were missed, only the latest is sent
  (DES-0008 amended, REV-0018 question 1 closed).
- The automation log is a page of its own and never shows stored error messages
  (DES-0008 amended, REV-0011 finding 7 closed).
- The defaults for quotes use the permission of the commerce settings (DES-0009
  amended).

## Blockers / risks

- Not tried in a browser, on MySQL, or with two people issuing or recording
  payments at the same moment (QA postponed by the user; list on TASK-0043).
- Not committed: everything listed in the log of 2026-12-24, TASK-0093 and
  TASK-0104 to TASK-0113.
- Stripe was not tried for real; that needs staging (TASK-0040) and test keys from
  the user.
- The quote form was rebuilt on the shared editor and needs a look in a browser.
- Invoices issued before the reminder rule was installed get no reminders.

## Next steps

- TASK-0095 (catalogue import and bulk prices) or TASK-0114 (staff alerts).
