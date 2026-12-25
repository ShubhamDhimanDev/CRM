---
id: TASK-0080
title: Build the ad-platform connection and form-mapping pages
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [63]
depends_on: [TASK-0064]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0004, DES-0007]
tags: [m1, integrations, meta, ui]
---

# TASK-0080: Build the ad-platform connection and form-mapping pages

## Description

Plan row #63. Pages to connect Meta and map its lead forms.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #63. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #8, #9.

## Acceptance criteria

- [x] Admins enter the Meta app details, connect, pick the page and see the connection status (connected, needs attention, disconnected).
- [x] Each Meta lead form appears with its questions; admins map them to CRM fields and switch the form on.
- [x] Setup steps explain what the client must do in their own Meta app (webhook address and verify token to copy).

## Implementation notes

- Files/areas: `resources/js/pages/admin/integrations/`.
- Depends on: [TASK-0064](TASK-0064-meta-lead-fetch-mapping.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - from TASK-0063: the connections page gets `providers[].app` (fields with `value` and `isSet`, `redirectUri`, `webhookUrl`; type `ProviderApp`) and saves it with `PUT /admin/integrations/{provider}/app`. The connect button is an ordinary link to `integrations.oauth.redirect`. Afterwards `integrations/admin/accounts` is rendered with `provider`, `accounts` and `connectedId`; that page does not exist yet. The setup steps have to cover the redirect address, the webhook address with the verify token, the `leadgen` field, and Meta's app review.
- 2026-12-23 - main session - from TASK-0064: each Meta form is a lead source, so the mapping and the switch are on the existing source page (`leads/admin/source`, which shows no labels for ad forms yet). The sources page gets `adPlatforms` (names of connected platforms) for a "Fetch forms" button to `leads.sources.ad-forms`. A button to take in the leads refused while a form was off would replace the command `leads:submissions:retry --refused`.
- 2026-12-23 - main session - moved to `todo`: its dependency is built (in review).
- 2026-12-23 - main session - built the setup page, the page chooser, "Fetch forms", the question labels and the take-in of refused leads; status `in-review`. Checks: 1583 existing tests and 2 throwaway tests passed (the throwaway ones deleted), PHPStan, Pint, `tsc`, `vp check` and the build clean. Kept tests and the browser check are postponed by the user (TASK-0043).

## Outcome

- **Setup page** (`/admin/integrations/{provider}/app`, opened with "Set up" on the connections page): the steps in the client's own Meta app, the sign-in and webhook addresses to copy, the app details, the connection's status and the connect link. The steps come from the provider's definition (`setupSteps`), so another provider needs no page of its own. A saved secret is only shown as set.
- **Choosing a page** (`/admin/integrations/{provider}/accounts`): the Facebook pages of the person who signed in, with a search box above ten; the connected one is marked, and replacing it is said beforehand. A failed or cancelled sign-in goes back to the setup page.
- **Connections page:** a connected provider links to its setup page, as "Connect again" when it needs attention.
- **Forms:** "Fetch forms" on the lead sources page while an ad platform is connected. The source page shows each question with the place its answer goes to; the name the platform sends cannot be changed.
- **Leads refused while a form was off:** the source page says how many wait and takes them in once the form is on (`POST /admin/lead-sources/{source}/refused`, `TakeInRefusedLeads`). The command stays for all forms at once.
- **Open points:** not opened in a browser and not tried with a real Meta app. The wording of the setup steps has to be compared with Meta's own screens during the live check. The list of recent webhook calls with replay (DES-0004) is not on a page yet; replaying is a command.
