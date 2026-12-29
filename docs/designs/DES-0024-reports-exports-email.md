---
id: DES-0024
title: Reports, their exports and the report email
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-28
updated: 2026-12-29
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
        TASK-0280,
    ]
superseded_by:
tags: [reporting, export, email]
---

# DES-0024: Reports, their exports and the report email

## Context & goals

Features #62 and #63 of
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
email. `DealBreakdown` makes each table with one grouped query. The only table is `ad_spends`, see below. The CSV is one flat table with a column for the part of the report. The PDF uses
the layout of the documents through `RenderDocument::withData()`, as it is of no record.

## Ad spend

Entered by hand or imported from a CSV file, so it needs no account at Google or Meta
(TASK-0280). One entry is an amount for a channel, a campaign or none, and a run of days.

- **Spread:** evenly over its days, so a month can be entered at once and a report on a
  week counts a part of it.
- **Matching:** with leads of the same channel, and of the same campaign name without
  regard to capitals. Spend that matches no lead has a row of its own.
- **Cost per lead:** spend divided by the leads that came in. **Return on ad spend:** won value divided by
  spend, so 4x is 4 won for every 1 spent. In the totals both count only the channels
  money was spent on. The split by source has neither: one website form takes the leads
  of every channel. Spend without a campaign has no cost per lead in the campaign table.
- **Never twice:** the days of the same channel and campaign cannot overlap. Importing a
  file again replaces the amounts. A second row for the same campaign and days in one file, as
  in a report split by ad set, is rejected and reported.
- **Currency:** that of the install. A row in another currency is rejected, not converted.
- **Who sees it:** the reports show it only to people who see all deals, because the
  spend of the whole business next to the leads of one person would mislead.

An automatic import from the ad platforms can later write the same entries.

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
| `reporting.ad_spend.view`   | Admin, Accounts                 |
| `reporting.ad_spend.update` | Admin, Accounts                 |
| `reporting.settings.update` | Admin                           |

A report also needs `pipelines.deal.view` and has only the deals of that scope.

## Open questions

- Reading ad spend from Google and Meta by itself needs a real account there.
