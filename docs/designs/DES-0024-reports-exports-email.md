---
id: DES-0024
title: Reports, their exports and the report email
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-28
updated: 2026-12-28
related:
    [
        REQ-0001,
        DES-0001,
        DES-0003,
        DES-0008,
        DES-0009,
        ADR-0009,
        TASK-0240,
        TASK-0241,
    ]
superseded_by:
tags: [reporting, export, email]
---

# DES-0024: Reports, their exports and the report email

## Context & goals

Features #63 and the part of #62 that needs no ad spend, of
[REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## What the figures mean

As on the dashboard, so the two always agree:

- **Leads:** deals by the day they came in, imported ones included.
- **Won, lost:** deals by the day they were closed, whenever they came in. So the wins
  of a source in a month are not wins of that month's leads.
- **Won value:** the final value of the won deals, not the money invoiced or received.
  Credit notes and refunds do not change it.
- **Win rate:** won of won and lost.
- **Time to first contact:** of leads from website forms and ads that were contacted.
- **Campaign:** the campaign name of the ad platform, else `utm_campaign`. After 50 the
  rest share one row, because anybody can put a name in a web address.
- **Period before:** as many whole months when the period is whole months, otherwise as
  many days, right before it.

## Application structure

One `Report` object (`Queries/Reports.php`) feeds the page, the CSV file, the PDF and the
email. `DealBreakdown` makes each table with one grouped query. There are no tables of
its own. The CSV is one flat table with a column for the part of the report. The PDF uses
the layout of the documents through `RenderDocument::withData()`, as it is of no record.

## The report email

A recurring trigger `reporting.summary_due`, a rule in the core pack and a step that
queues one job per person ([DES-0008](DES-0008-automation-notifications-templates-timed-jobs.md)).
The email is a staff notification with the figures as text and a link; it has no
attachment, so access is checked again when the report is opened.

It is off by default: an install may start with an Owner whose address is a placeholder.
With nobody chosen it goes to the Owners.

## Authorization & tenancy

| Permission                  | Default roles                   |
| --------------------------- | ------------------------------- |
| `reporting.report.view`     | Admin, Manager, Agent, Accounts |
| `reporting.report.export`   | Admin, Manager, Accounts        |
| `reporting.settings.update` | Admin                           |

A report also needs `pipelines.deal.view` and has only the deals of that scope.

## Open questions

- Ad spend import (#62) needs a real Meta or Google account.
