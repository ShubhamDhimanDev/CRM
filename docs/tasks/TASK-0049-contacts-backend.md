---
id: TASK-0049
title: Build the contacts backend
type: task
status: in-review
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

- [x] Email is stored trimmed and lower-cased in `email_normalized`; phones are parsed with the approved `giggsey/libphonenumber-for-php` into `phone_e164` (default region from the business country, else the locale); an unparseable number leaves it null.
- [x] `FindOrCreateContact` matches by email first, then phone, and only fills empty fields of an existing contact.
- [x] `CreateContact`, `UpdateContact` and `DeleteContact` are audited and dispatch `ContactCreated` / `ContactUpdated`; deleting a contact that still has deals is refused with a message.
- [x] Permissions `contacts.contact.*` are declared with the DES-0007 default grants; policies check the record with `RecordVisibility`.
- [x] `ContactAccessContributor` (K5) lets another module add "visible through a deal"; with no contributor, own/team/all rules apply.
- [x] The `contacts.contacts` list is defined; `GET /contacts` and `GET /contacts/{contact}` return the page props; an `own` user never sees another user's contact.

## Implementation notes

- Files/areas: `app/Modules/Contacts/`.
- Installing `giggsey/libphonenumber-for-php` was approved on 2026-12-10 (TASK-0012).
- Deleting a contact with deals: Contacts cannot read `deals`. Use a guard contract that Pipelines implements (like `DealDeletionGuard`) and note it in DES-0007.
- Pages come in TASK-0068.
- Depends on: [TASK-0019](TASK-0019-teams-record-visibility.md), [TASK-0029](TASK-0029-custom-field-filters-tags.md), [TASK-0046](TASK-0046-contacts-pipelines-modules-schema.md), [TASK-0048](TASK-0048-list-framework-saved-views.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0046 and TASK-0048 built (`in-review`); moved to `todo`.
- 2026-12-22 - main session - installed the approved `giggsey/libphonenumber-for-php` (9.0.46, with `giggsey/locale`). Built the contacts backend: `Contracts\PhoneNormalizer` (E.164; default region from the business address country, else the locale's region; unparseable or impossible numbers give null), `Actions\ContactAttributes` (validation, `email_normalized`, `phone_e164`, display name: name, else email, else phone; a contact must have a name, email or phone), `CreateContact`, `UpdateContact`, `DeleteContact` and `FindOrCreateContact` (email, then phone; fills empty fields only; merged-away contacts not matched), events `ContactCreated` and `ContactUpdated` after commit, audit through `RecordsAudit`. Extension points: `ContactAccessContributor` with `ContactAccessContributors` (K5: `Contact::visibleTo()` ORs each contributor's condition for viewing only; `.all` skips it) and `ContactDeletionGuard` with `ContactDeletionGuards` (refusal keyed `contact`), recorded as a dated amendment to DES-0007. `ContactPolicy` (view, update, delete through `RecordVisibility`), six permissions with the DES-0003/DES-0007 default grants, the `contacts.contacts` list (`Queries\ContactList`: name, email, phone, locality, postcode, owner, team, created; text, owner, team and created filters; newest first), `ContactController` with `contacts.index|store|show|update|destroy` (form saves details, custom fields and tags in one transaction). The four `SyncPermissionsTest` checks that assumed agents and accounts had no real default grants now compare only the `testing.*` names, as its manager checks already did. Checked with one throwaway test file (5 tests, 87 checks: phone parsing and default region, normalisation, event and audit, refusal without name/email/phone, matching by email then phone and filling empty fields, `own` list and page isolation, a contributor widening view but not update, create/update/delete routes with validation, tags and a refusing guard); deleted. Gate: full suite 1579 of 1583 passed before the `SyncPermissionsTest` update, which then passed (10 tests); Larastan and Pint pass. MySQL not tried. `/contacts` renders pages that TASK-0068 adds, so it errors in the browser until then (no navigation link yet). Tests and QA postponed by the user; missing tests listed on TASK-0043.

## Outcome

Files: `app/Modules/Contacts/` - `Actions/{ContactAttributes,CreateContact,UpdateContact,DeleteContact,FindOrCreateContact}.php`, `Contracts/{PhoneNormalizer,ContactAccessContributor,ContactAccessContributors,ContactDeletionGuard,ContactDeletionGuards}.php`, `Data/ContactData.php`, `Events/{ContactCreated,ContactUpdated}.php`, `Policies/ContactPolicy.php`, `Queries/ContactList.php`, `Http/Controllers/ContactController.php`, `Http/Requests/ContactRequest.php`, `routes/web.php`; `Contact::visibleTo()` and `isViewableBy()`.

Notes for the next tasks:

- Pipelines (TASK-0051) registers a `ContactAccessContributor` (`EXISTS` visible deals with this `contact_id`) and a `ContactDeletionGuard` (non-deleted deals) from its provider with `callAfterResolving(ContactAccessContributors::class / ContactDeletionGuards::class, ...)`.
- Lead capture and imports call `FindOrCreateContact`; `wasRecentlyCreated` tells a new contact from a match.
- TASK-0068 renders `contacts/index` (`ListPageProps` plus `customFieldLayout` and `can.create`) and `contacts/show` (`contact`, `customFieldLayout`, `can.update|delete`); the form posts `first_name`, `last_name`, `email`, `phone`, address fields, `country_code`, `custom_fields` and `tags`; a refused delete returns the error `contact`.
- Not built: `MergeContacts`, `ContactSearch` and `DuplicateCandidates` (TASK-0057 and TASK-0061), and the navigation item (with the pages).
