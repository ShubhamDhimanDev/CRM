---
id: TASK-0112
title: Build the automation rules page
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [121]
depends_on: [TASK-0037, TASK-0038]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0008]
tags: [m2, automation, admin, ui]
---

# TASK-0112: Build the automation rules page

## Description

Plan row #121. Admins see the rules and change their timing. The page is designed ([DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md), Admin and permissions) but no plan row covered it, and the reminder days cannot be changed without it. Includes the small backend for it.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #121. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #49.

## Acceptance criteria

- [x] The page lists the rules with what starts them, their steps and whether they are on; it needs `automation.rule.update`.
- [x] Rules are switched on and off, and the waiting times and values of steps changed; wrong values show an error at their field; changes are audited.
- [x] Holders of `automation.run.view` see what ran, what waits and what failed, without raw error messages or data of records they may not see (REV-0011 finding 7).
- [x] Rules of switched-off modules are marked.
- [ ] Works at 360 px and with the keyboard only.

## Implementation notes

- Files/areas: `app/Modules/Automation/Http/`, `resources/js/pages/automation/admin/`.
- Actions, triggers and conditions get readable names (REV-0018).
- Depends on: [TASK-0037](TASK-0037-automation-rule-registry.md), [TASK-0038](TASK-0038-automation-timed-actions-scheduler.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review or done).
- 2026-12-25 - main session - built the rules page, the log page and their backend. Checked with a throwaway test of fourteen cases, deleted after it passed. Not opened in a browser, so the criterion on 360 px and the keyboard is open. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Pages: `/admin/automation/rules` (`automation.rule.update`) and `/admin/automation/log` (`automation.run.view`), both in the admin menu under System.
- Automation: `ChangeAutomationRule` (only waiting times and offered values, saved through `SaveAutomationRule`), `SetAutomationRuleActive`, the queries `AutomationRules`, `AutomationLog` and `RuleWords`, `Data/ParamField`.
- Platform: `Queries/RecordReferences`, `title` and `url` on `RecordType`.
- The alert about a failed rule names the action in words and links to the rules page.

Steps that are planned already keep their time and values when a rule is changed. Switching a rule off cancels its waiting steps for good; the page asks first.

Left out: adding rules or steps on screen (Phase 2), and the "Scheduled" panel on the deal page, which is in DES-0008 but not in the criteria.
