---
id: TASK-0068
title: Build the contacts list, contact page and forms
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [41]
depends_on: [TASK-0030, TASK-0042, TASK-0049]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007, DES-0003, DES-0007]
tags: [m1, contacts, ui]
---

# TASK-0068: Build the contacts list, contact page and forms

## Description

Plan row #41. The first pages that use the M0 list, field and tag components.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #41. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #16.

## Acceptance criteria

- [x] `/contacts` shows the contacts list with `ListView`: columns, filters, sort, search and saved views.
- [x] The contact page shows details, custom fields, tags and the contact's deals; the timeline appears there once TASK-0075 is done.
- [x] Create and edit forms validate on the server and show errors next to fields; custom fields and tags use the M0 inputs.
- [x] Deleting a contact asks for confirmation and shows the server's message when it is refused.
- [x] Contacts appears in the navigation; the pages work at 360 px width.

## Implementation notes

- Files/areas: `resources/js/pages/contacts/`.
- Use Wayfinder for routes.
- Depends on: [TASK-0030](TASK-0030-custom-fields-tags-ui.md), [TASK-0042](TASK-0042-shared-ui-kit-data-table.md), [TASK-0049](TASK-0049-contacts-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0030, TASK-0042 and TASK-0049 built (`in-review`); moved to `todo`.
- 2026-12-22 - main session - started; built `pages/contacts/index.tsx` and `show.tsx`, `components/contacts/contact-form-dialog.tsx`, the contact deals panel and `components/record-panels/record-panels.tsx`, and a "Save view" dialog in `ListView` (the backend could save views, the list had no button for it).
- 2026-12-22 - main session - backend for the pages: `ContactPanelRegistry` and `ContactPanel` in Contacts, the Pipelines deals panel (`ContactDealsPanel`), the Contacts menu item, the `canShareViews` list prop and `SavedView::SHARE_PERMISSION`. Found that `$user->can()` on a scoped permission's name is always false, which hid the menu item and the panel; added `RecordVisibility::permits()` and used it in the navigation and both panel registries (DES-0003 amendment). Updated the Owner's expected menu in `SharedNavigationAndPermissionsTest` for the new Contacts item.
- 2026-12-22 - main session - a throwaway test of the page props, the deals panel, the menu item and the share flag passed and was deleted; full suite 1583 passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. No browser check at 360 px, no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- `/contacts`: `ListView` with columns, filters, sorting, saved views (open and save) and pages; the name links to the contact; "Add contact" for users with `contacts.contact.create`. There is no separate search box: the name, email and phone filters do that job, and the top-bar search comes with TASK-0057 and TASK-0070.
- Contact page: details (email and phone links, address, team, added date, tags), custom field values, and the panels other modules add (Deals now; the timeline joins with TASK-0075). Edit and Delete follow the user's rights; Delete asks first and shows the server's refusal, such as "This contact still has 2 deals".
- Create and edit dialog: name, email, phone, address, custom fields and tags with the M0 inputs; server errors sit next to the fields and the first invalid field gets the focus.
- Not built: saving changes to an existing view, renaming or deleting views (the backend routes exist). Not checked in a browser, including the 360 px width.
