---
id: TASK-0077
title: Build the form sources, channel rules and service areas admin pages
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [57]
depends_on: [TASK-0058, TASK-0060]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, leads, admin, ui]
---

# TASK-0077: Build the form sources, channel rules and service areas admin pages

## Description

Plan row #57. Admin pages for lead sources and forms, channel rules and service areas.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #57. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2, #5, #6.

## Acceptance criteria

- [x] Admins create form sources, map form fields to CRM fields, set options (captcha, origins, success page, default tags) and activate, deactivate, archive or rotate the key.
- [x] Each form source shows its embed snippet ready to copy.
- [x] Channel rules can be added, ordered and switched on or off; service areas take postcodes, ranges and localities.
- [x] The inbound log lists recent submissions with status and reason.

## Implementation notes

- Files/areas: `resources/js/pages/leads/admin/`, `resources/js/components/leads/admin/`, `app/Modules/Leads/Http/Controllers/Admin/`.
- Depends on: [TASK-0058](TASK-0058-attribution-channels-service-areas.md), [TASK-0060](TASK-0060-embed-script-form-sources.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review or done). The Actions, the snippet and the inbound log list exist; the routes and controllers do not.
- 2026-12-23 - main session - started (chosen by the user); built the routes, controllers and the four admin pages.
- 2026-12-23 - main session - throwaway tests (access for every default role, adding, changing, switching, archiving and rotating a form, rules and their order, areas with ranges, the log) passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. No page was opened in a browser; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- Four pages in the admin menu under Sales: Lead sources (`/admin/lead-sources`), Channel rules, Service areas and Inbound log. By default the owner and admins can open them; each has its own permission.
- A form has a page of its own: the switch, the code for the website with a copy button, the address for the website's own form, a new key, its fields with labels and order, and its options. A new form starts with first name, email, phone and message, switched off.
- The manual and import sources only have a name, pipeline, tags and channel, and are always on.
- Channel rules are ordered with move buttons and switched on or off in the list; they cannot be deleted, only switched off.
- The page of service areas shows counts; the dialog loads the places of one area (`ServiceAreaController::show`), which can be thousands.
- Shared pieces for later admin pages: `ConfirmActionDialog` (moved from the pipelines folder), `ArchivedRow` and `SelectField` in `components/admin/`.
- **Open points:** the list of channels itself still has no settings page. A failed submission is retried with `leads:submissions:retry`, not from the log. The log shows the first details of a submission, not all of them, and does not link to the deal.
