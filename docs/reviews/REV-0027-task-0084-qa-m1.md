---
id: REV-0027
title: QA review - TASK-0084 M1 leads to won or lost
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-29
updated: 2026-12-29
related: [TASK-0084, PLAN-0001, REQ-0001, TASK-0142]
tags: [m1, qa]
---

# REV-0027: QA review - TASK-0084 M1 leads to won or lost

## Scope

[TASK-0084](../tasks/TASK-0084-qa-review-m1.md): leads, contacts, deals and the board,
with the speed targets of REQ-0001 for them.

The test site is crm.insanedev.in with demo data. The user approved one run there
with dummy records; it was done on 2026-12-29. The other checks ran on a local copy.

## Checks run

| Check                  | Command                                               | Result                                                                          |
| ---------------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------- |
| Suite on SQLite        | `php artisan test --parallel`                         | 2,853 tests; 2 failed on files shared with a second run and pass when run apart |
| Suite on MariaDB 10.11 | same, PHP 8.3                                         | 2,853 tests; 6 failed for the same reason and pass when run apart               |
| Suite on MySQL 8.0     | same, PHP 8.3                                         | 2,856 passed, with the fixes of this review                                     |
| Style and types        | Pint, PHPStan, `npm run check`, `npm run types:check` | clean                                                                           |
| Page times             | 55 pages, 50,000 deals, 2 CPU cores                   | 95% under 0.4 s each; board 0.19 s                                              |
| 10 users at once       | 25 seconds of page views                              | 95% under 0.33 s, slowest 0.43 s                                                |
| CSV import             | 10,000 leads, one worker                              | 4 minutes, was about 7.6 (limit 5)                                              |
| New-lead alert         | 12 leads during an import, one worker                 | at most 4.4 s (limit 10)                                                        |

## Findings

| #   | Severity | Finding                                                                                                                  | Location                                                 | Owner             | Fix task  | Status |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------- | ----------------- | --------- | ------ |
| 1   | Major    | A CSV import of 10,000 leads took about 7.6 minutes, over the limit of 5                                                 | `RunImport`, `UpdateLeadScore`, `QueueTriggerEvaluation` | backend-developer | TASK-0142 | fixed  |
| 2   | Major    | A new-lead alert could wait up to 9.7 seconds behind an import                                                           | `RunImport`                                              | backend-developer | TASK-0142 | fixed  |
| 3   | Minor    | The alert was timed locally. On the test site only the assignment was seen, as other users' notifications cannot be read | -                                                        | qa-lead           | TASK-0147 | open   |
| 4   | Minor    | No Meta lead was taken in; Meta is not connected                                                                         | Integrations                                             | qa-lead           | TASK-0147 | open   |

## Acceptance criteria coverage (QA)

| Criterion                      | Code                          | Test              | Status                                                                    |
| ------------------------------ | ----------------------------- | ----------------- | ------------------------------------------------------------------------- |
| A website or Meta lead arrives | `CaptureLead`                 | `FormCaptureTest` | website: shown on the test site on 2026-12-28 (deal 126); Meta: not shown |
| It is deduplicated             | `CaptureLead`                 | `CaptureLeadTest` | shown with an entry by hand: the repeat joined deal 127                   |
| It is assigned                 | `AssignLead`                  | `AssignLeadTest`  | shown with entries by hand: two leads went to two people in turn          |
| Its owner is alerted           | `NotifyNewLeadOwner`          | `DealAlertsTest`  | locally within 4.4 s; not seen on the test site                           |
| It is worked to won or lost    | `MarkDealWon`, `MarkDealLost` | `MoveDealTest`    | shown: deal 127 won, deal 128 lost                                        |

## Verdict

GO WITH FOLLOW-UPS. Try a website form and, when connected, a Meta lead from start
to end in TASK-0147. Page times were measured on a computer like the server, not on the server itself.

## Resolution log

- 2026-12-29 - review written; findings marked fixed were fixed in the same change.
