---
id: REV-0028
title: QA review - TASK-0117 M2 quotes, invoices and payments
type: review
kind: qa
status: open
verdict: NO-GO
owner: qa-lead
created: 2026-12-29
updated: 2026-12-29
related: [TASK-0117, PLAN-0001, REQ-0001, TASK-0161]
tags: [m2, qa]
---

# REV-0028: QA review - TASK-0117 M2 quotes, invoices and payments

## Scope

[TASK-0117](../tasks/TASK-0117-qa-review-m2.md): quotes, invoices, payments and receipts.

The test site is crm.insanedev.in with demo data. The user approved one run there
with dummy records; it was done on 2026-12-29. The other checks ran on a local copy.

## Checks run

| Check                  | Command                                               | Result                                                                          |
| ---------------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------- |
| Suite on SQLite        | `php artisan test --parallel`                         | 2,853 tests; 2 failed on files shared with a second run and pass when run apart |
| Suite on MariaDB 10.11 | same, PHP 8.3                                         | 2,853 tests; 6 failed for the same reason and pass when run apart               |
| Suite on MySQL 8.0     | same, PHP 8.3                                         | 2,856 passed, with the fixes of this review                                     |
| Style and types        | Pint, PHPStan, `npm run check`, `npm run types:check` | clean                                                                           |

## Findings

| #   | Severity | Finding                                                                        | Location          | Owner   | Fix task  | Status |
| --- | -------- | ------------------------------------------------------------------------------ | ----------------- | ------- | --------- | ------ |
| 1   | Blocker  | No card payment was ever made with real Stripe; no Stripe account is connected | Payments          | qa-lead | TASK-0161 | open   |
| 2   | Major    | Emails are marked as sent, but nobody saw them arrive in a real mailbox        | Mail server       | qa-lead | TASK-0161 | open   |
| 3   | Minor    | A quote was not accepted online on the test site                               | Public quote page | qa-lead | TASK-0147 | open   |

## Acceptance criteria coverage (QA)

| Criterion                                   | Code          | Test                | Status                                                                             |
| ------------------------------------------- | ------------- | ------------------- | ---------------------------------------------------------------------------------- |
| A quote is accepted online, the deal is won | `AcceptQuote` | `AcceptQuoteTest`   | tests pass; on the test site the quote was sent (Q-00040) and the deal won by hand |
| The invoice is emailed                      | `SendInvoice` | `IssueInvoiceTest`  | shown: INV-00023, made by itself when the deal was won, right to the cent          |
| It is paid by card, the status updates      | Payments      | `OnlinePaymentTest` | **not shown**, needs Stripe                                                        |
| The receipt is sent                         | Payments      | `ManualPaymentTest` | tests pass; not shown                                                              |

## Verdict

NO-GO until TASK-0161 is done. Quotes, invoices and payments recorded by hand work.
A client who takes no card payments in the CRM is held back only by finding 2.

## Resolution log

- 2026-12-29 - review written; findings marked fixed were fixed in the same change.
