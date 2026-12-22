---
id: TASK-0049
title: Build the contacts backend
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [40]
depends_on: [TASK-0019, TASK-0029, TASK-0046, TASK-0048]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, contacts, backend]
---

# TASK-0049: Build the contacts backend

## Description

Plan row #40. Contacts with a normalised email and phone, create, edit and delete, the visible contacts list and the contact page props. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#module-surfaces-additions-to-des-0001) (Contacts row) and K5, K6.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #40. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #16, #19.

## Acceptance criteria

- [ ] Email is stored trimmed and lower-cased in `email_normalized`; phones are parsed with the approved `giggsey/libphonenumber-for-php` into `phone_e164` (default region from the business country, else the locale); an unparseable number leaves it null.
- [ ] `FindOrCreateContact` matches by email first, then phone, and only fills empty fields of an existing contact.
- [ ] `CreateContact`, `UpdateContact` and `DeleteContact` are audited and dispatch `ContactCreated` / `ContactUpdated`; deleting a contact that still has deals is refused with a message.
- [ ] Permissions `contacts.contact.*` are declared with the DES-0007 default grants; policies check the record with `RecordVisibility`.
- [ ] `ContactAccessContributor` (K5) lets another module add "visible through a deal"; with no contributor, own/team/all rules apply.
- [ ] The `contacts.contacts` list is defined; `GET /contacts` and `GET /contacts/{contact}` return the page props; an `own` user never sees another user's contact.

## Implementation notes

- Files/areas: `app/Modules/Contacts/`.
- Installing `giggsey/libphonenumber-for-php` was approved on 2026-12-10 (TASK-0012).
- Deleting a contact with deals: Contacts cannot read `deals`. Use a guard contract that Pipelines implements (like `DealDeletionGuard`) and note it in DES-0007.
- Pages come in TASK-0068.
- Depends on: [TASK-0019](TASK-0019-teams-record-visibility.md), [TASK-0029](TASK-0029-custom-field-filters-tags.md), [TASK-0046](TASK-0046-contacts-pipelines-modules-schema.md), [TASK-0048](TASK-0048-list-framework-saved-views.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0046 and TASK-0048 built (`in-review`); moved to `todo`.

## Outcome
