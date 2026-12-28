---
id: TASK-0210
title: Score leads and tell managers about the best ones
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-28
updated: 2026-12-28
related: [REQ-0001, DES-0021]
tags: [leads, scoring, notifications]
---

# TASK-0210: Score leads and tell managers about the best ones

## Description

Features #18 and #25 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0021](../designs/DES-0021-lead-scoring-incomplete-leads.md).

## Acceptance criteria

- [x] A lead gets a score from its source, urgency, quantity and the customer's responses, and a band such as Hot.
- [x] The bands and the rules can be changed in the admin panel.
- [x] The deal page says what gave the points; the deals list sorts by score and filters by band.
- [x] Managers are told once, in the app and by email, when a lead becomes hot.
- [ ] By SMS: needs an SMS provider.
- [ ] Tried on the test server.

## Implementation notes

- Files/areas: in `app/Modules/Leads`: `Actions/ScoreLeads.php`, `Actions/AlertHighScore.php`, `Data/Settings/LeadScoringSettings.php`; tests in `tests/Feature/Modules/Leads/LeadScoringTest.php`.
- The mobile-service pack brings the rules for urgency and quantity. An install that has the pack already keeps its settings: the general rules apply until somebody adds them.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - main session - created and built. Tried in a browser with the demo data.

## Outcome

_Filled in when done or cancelled._
