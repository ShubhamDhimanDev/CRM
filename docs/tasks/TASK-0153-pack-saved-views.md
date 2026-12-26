---
id: TASK-0153
title: Add the ready-made list views of the industry pack
type: task
status: in-review
owner: backend-developer
priority: low
plan: PLAN-0001
plan_rows: [130]
depends_on: [TASK-0048, TASK-0058]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0005, DES-0006, DES-0007]
tags: [m4, packs, saved-views, backend]
---

# TASK-0153: Add the ready-made list views of the industry pack

## Description

Plan row #130. [DES-0006](../designs/DES-0006-install-upgrade-pack-format.md) gives the pack `mobile-service` a shared view of the deals list, "Paid-social leads not contacted today". It waited for the filters of the list and was never built: `crm:install` still reported the section `saved_views` as waiting.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #130. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] A pack can bring shared views; a view that names a list, column or filter that does not exist waits and is reported.
- [x] The deals list can be filtered by whether the customer was contacted.
- [x] The view shows open paid-social leads of today that nobody contacted, and follows the rights of the user who opens it.
- [x] An existing install gets the view with `crm:upgrade`; a second run adds nothing, and a view an admin changed or deleted is left alone.

## Implementation notes

- `SavedViewsSeeder` (Platform), `Packs/mobile-service/saved_views.php`, `ListFilters::filled()`, `ListRegistry::allColumns()` and `allFilters()`.
- The view also asks for open deals, and shows whoever waits longest first.
- Depends on: [TASK-0048](TASK-0048-list-framework-saved-views.md), [TASK-0058](TASK-0058-attribution-channels-service-areas.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created and built after `crm:install` was tried for the release guide ([TASK-0041](TASK-0041-release-flow-guide.md)) and reported the section as waiting. A throwaway test checked the seeding, a second run, the reasons to wait and which leads the view shows. Pint, 1618 tests (7150 assertions) and PHPStan pass; the frontend did not change. No kept tests (postponed by the user, see [TASK-0043](TASK-0043-foundation-test-audit.md)); not tried in a browser or on MySQL.

## Outcome

_Filled in when done or cancelled._
