---
id: LOG-2026-12-22
title: Review fixes before M1
type: log
status: final
owner: main-session
created: 2026-12-22
updated: 2026-12-22
related:
    [
        PLAN-0001,
        TASK-0018,
        TASK-0028,
        TASK-0036,
        REV-0007,
        REV-0009,
        TASK-0046,
        TASK-0047,
        TASK-0048,
        TASK-0049,
        TASK-0050,
        TASK-0084,
    ]
tags: [m0]
---

# 2026-12-22: Review fixes before M1

## Summary

Push notifications (TASK-0036) were committed on `dev` (`d0981c6`) on the
user's request. The four review findings that had to be fixed before M1 are
fixed.

## Done

- REV-0007 findings 1, 2 and 5: permission checks refuse everything of a
  switched-off module, also for guests and for undeclared abilities, and its
  pages always answer 404.
- REV-0009 finding 7: a record type with the wrong alias, and a permission of a
  module that is not registered, stop the app at startup with a clear message.
- Gate: 1563 existing tests, Larastan, Pint, `vp check` and `tsc` pass. The
  fixes were checked with throwaway tests; no new tests, as the user asked.

## Status changes

| ID                      | From | To    |
| ----------------------- | ---- | ----- |
| REV-0007 findings 1/2/5 | open | fixed |
| REV-0009 finding 7      | open | fixed |

## Decisions made

- none

## Blockers / risks

- The risks in the [2026-12-21 log](2026-12-21-m0-backend-batch.md) still hold.
- One decision waits for the user, before the first reminder rule: run all
  overdue automation steps, or only the latest (suggested).

## Next steps

- M1, contacts and pipelines first: check with `project-manager` which M1
  tasks exist and what must be `todo`.
- The other next steps of the [2026-12-21 log](2026-12-21-m0-backend-batch.md),
  except REV-0009 finding 7, which is done.

## Later the same day: M1 tasks written

- The fixes were committed on `dev` (`f9fe535`) on the user's request.
- On the user's request ("Write the tasks"), the main session wrote the M1 task
  files for `project-manager`: TASK-0046 to TASK-0084, 39 tasks from plan rows
  39-69. Rows 39, 42, 43, 47, 56, 62, 64 (size L) and 54 are split in two.
  Order changes are noted in the PLAN-0001 M1 section. TASK-0046 and TASK-0048
  are `todo`; the rest wait in `backlog` for their dependencies.
- Two points are left for their tasks to decide and record in DES-0007: how
  Contacts refuses to delete a contact that has deals (TASK-0049), and what a
  form with captcha on does while Integrations is switched off (TASK-0059).
- Next: TASK-0046, then TASK-0047 and TASK-0048.

## Later the same day: TASK-0046 built

- On the user's request ("Start it"), TASK-0046 was built: the Contacts and
  Pipelines core modules, their six tables, models, factories, both record
  types and Platform's `Money` type with the `AsMoney` cast. It is
  `in-review`; TASK-0047 and TASK-0050 moved to `todo`.
- Gate: 1573 tests, Larastan, Pint, `vp check` and `tsc` pass. A throwaway
  test (12 checks) covered the new code and was deleted; missing tests are on
  TASK-0043. Three existing tests were updated because real record types and
  a money store now exist. The local database was not migrated (the fresh
  migration was blocked); run `php artisan migrate` to add the new tables.
- Not committed.

## Later the same day: TASK-0047 built

- After the user committed TASK-0046 (`9f07714`) and asked to start the
  next task, TASK-0047 was built: the Leads and Activities core modules,
  their ten tables, Platform's import and export run tables, models, enums,
  factories and morph aliases. It is `in-review`; no task was unblocked by
  it alone (the next ones also need TASK-0051).
- The module architecture test caught Activities' factories using
  Pipelines' `Deal`; they were changed to take any record.
- Gate: 1583 tests, Larastan, Pint, `vp check` and `tsc` pass. Two
  throwaway tests (9 checks) were deleted; missing tests are on TASK-0043.
  A tinker check touched the local database by mistake and failed because
  its tables are not migrated; nothing was written. Run `php artisan
  migrate` to add the M1 tables.
- Not committed.

## Later the same day: TASK-0048 built

- After the user committed TASK-0047 (`bfcaacf`) and asked to start the
  next task, TASK-0048 was built: the list registry, the list query (filters,
  NULL-safe and custom field sorts, cursor pages, one query per shown
  relation), saved views with their endpoints, and the
  `platform.saved_view.share` permission. It is `in-review`; TASK-0049
  moved to `todo`.
- The task asks for unknown address keys to be refused, while DES-0005 said
  they were ignored; the task's rule was built and recorded as a dated
  amendment to DES-0005 (saved views still skip and report stale keys).
- An architecture rule caught the registry reading custom field value rows
  directly; that reading moved to `CustomFieldQuery::loadedValue()`.
- Gate: 1583 tests, Larastan, Pint and `vp check` pass. Four throwaway
  tests (10 checks) were deleted; missing tests are on TASK-0043.
- Not committed.

## Later the same day: TASK-0049 built

- After the user committed TASK-0048 (`18b3161`) and asked to start the
  next task, the approved `giggsey/libphonenumber-for-php` was installed
  (9.0.46) and the contacts backend was built: phone and email
  normalisation, create, update, delete and find-or-create Actions with
  events and audit, the contact policy and six permissions, the
  `contacts.contacts` list and the `/contacts` routes. It is `in-review`;
  TASK-0068 (contacts pages) moved to `todo`.
- Contacts cannot read deals, so deleting a contact asks a new
  `ContactDeletionGuard` contract that Pipelines will implement; recorded
  with the view-only rule of the K5 contributor as a dated amendment to
  DES-0007.
- Agents got delete at `own` scope, following DES-0003's role table.
- Four `SyncPermissionsTest` checks assumed agents and accounts had no real
  default permissions; they now compare only the test permissions.
- Gate: full suite (1579 of 1583 before that test update, which then
  passed), Larastan and Pint pass. One throwaway test file (5 tests, 87
  checks) was deleted; missing tests are on TASK-0043.
- `/contacts` errors in the browser until TASK-0068 adds its pages; there
  is no navigation link yet.
- Not committed.

## Later the same day: TASK-0050 built

- After the user committed TASK-0049 (`d893ec4`) and asked to start the
  next task, the pipelines admin backend was built: create, rename,
  default, reorder, archive and unarchive for pipelines and stages, the
  stage purpose registry, the `pipelines.labels` and `pipelines.board`
  settings groups, the `pipelines` pack section with the generic and
  mobile-service pipelines, two permissions and the `/admin/pipelines`
  routes. It is `in-review`; TASK-0051 (deals backend) and TASK-0069
  (pipelines admin pages) moved to `todo`.
- Choices recorded as a dated amendment to DES-0007: the default pipeline
  cannot be archived, archived pipelines and stages can be restored,
  reorders are one audit entry, and pack pipelines naming an unregistered
  purpose stay pending, so the mobile-service pipelines arrive with
  Quotes and Scheduling (M2). A mobile-service install made before then
  has no pipeline.
- The pack tests used `pipelines` as a section with no seeder; it was
  renamed `testing_records` in their fixtures.
- The admin navigation item and the settings forms for the two groups
  wait for TASK-0069, so the menu never links to a missing page.
- Gate: 1583 tests, Larastan (run once with a scratch cache folder,
  because the shared result cache file was locked) and Pint pass. One
  throwaway test file (6 tests, 68 checks) was deleted; missing tests are
  on TASK-0043.
- Not committed.

## Later the same day: TASK-0051 built

- **Done:** the deals backend (TASK-0051, now `in-review`):
    - deal Actions for create, edit, owner change and delete, with their events
    - deletion guards
    - the seven `pipelines.deal.*` permissions
    - contacts seen through deals, and contact deletion refused while the contact has deals
    - the `pipelines.deals` list (open deals by default)
    - a deal page panel registry, the policy, the controller and the `deals.*` routes
- **List framework change:** lists can declare default filters, and there are
  shared filter and column helpers; the contacts list uses them. Recorded as
  a DES-0005 amendment; the deal rules decided here are a DES-0007 amendment.
- **Checks run:** a throwaway test of the deal paths passed and was deleted.
  Full suite: 1583 passed. PHPStan, Pint, `tsc` and `vp check` clean. No kept
  tests, QA or browser check (postponed by the user; list on TASK-0043).
- **Unblocked:** TASK-0052, TASK-0053, TASK-0057 and TASK-0066 moved to `todo`.
- **Not committed:** TASK-0050 and TASK-0051 are both in the working tree.

## Later the same day: TASK-0068 built

- **Done:** the contacts pages (TASK-0068, now `in-review`). The list has
  filters, columns, sorting and saved views, and the list toolbar gained a
  "Save view" dialog. The contact page shows details, custom fields, tags and
  the contact's deals. There are add and edit dialogs, and delete asks for
  confirmation. Contacts is in the main menu.
- **Backend for the pages:** a contact page panel registry in Contacts, filled
  by Pipelines with the contact's deals. Also a `canShareViews` list prop.
- **Fix found on the way:** `can()` on a scoped permission's name is always
  false, so the menu item and the panel were hidden. Added
  `RecordVisibility::permits()` and used it in the menu and the panel
  registries (DES-0003 amendment).
- **Checks run:** a throwaway test passed and was deleted. Full suite: 1583
  passed, after updating one existing menu test for the new item. PHPStan,
  Pint, `tsc`, `vp check` and `npm run build` clean. No browser check, kept
  tests or QA (postponed by the user; list on TASK-0043).
- **Plan fix:** the TASK-0051 commit had written "in-progress" into plan row
  42's SOW column; restored "#14, #20" and set the row's status to
  `in-progress`.
- **Not committed:** TASK-0068.

## Later the same day: TASK-0069 built

- **Done:** the pipelines admin pages (TASK-0069, now `in-review`):
    - Admin > Sales > Pipelines, where you add, rename, reorder, archive and
      restore pipelines and choose the default
    - stages reordered by dragging, or with the keyboard
    - stage purposes and required fields
    - the Deal names and Board settings pages
- **Package:** installed the approved `@dnd-kit/core` and `@dnd-kit/sortable`.
- **Checks run:** a throwaway test passed and was deleted. Full suite: 1583
  passed. PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. No
  browser check, kept tests or QA (postponed by the user; list on TASK-0043).
- **Not committed:** TASK-0068 and TASK-0069.

## Later the same day: TASK-0052 built

- **Done:** the timeline backend (TASK-0052, now `in-review`):
    - notes and call logs on deals and contacts, with edit and delete rights,
      soft deletion and audit
    - system entries for owner changes (stage changes are ready for TASK-0055)
    - the timeline pages (JSON, 50 a page) and the deal page's deferred
      timeline
    - first-response and last-activity times on deals, and the
      `DealFirstContacted` event
- **Design:** DES-0007 amended (timeline targets, routes, audit by the
  actions). Pipelines now declares its dependency on Activities.
- **Unblocked:** TASK-0054 (lead capture) and TASK-0055 (board backend) moved
  to `todo`.
- **Checks run:** a throwaway test passed and was deleted. Full suite: 1583
  passed. PHPStan, Pint and `tsc` clean. No kept tests or QA (postponed by the
  user; list on TASK-0043).
- **Not committed:** TASK-0068, TASK-0069 and TASK-0052.

## Later the same day: TASK-0054 built

- **Done:** lead capture (TASK-0054, now `in-review`):
    - `CaptureLead`, the one way a lead comes in, with contact matching, the
      repeat-lead window and possible duplicates
    - manual entry (`POST /deals`), the creator becoming the owner
    - the default lead sources in the `core` pack, and the rules that keep
      `manual` and `import` on
- **Design:** DES-0007 and DES-0005 amended. The designs index also gained
  TASK-0052, missed earlier.
- **Unblocked:** TASK-0058 (attribution) and TASK-0067 (new-lead alert) moved
  to `todo`.
- **Checks run:** a throwaway test passed and was deleted. Full suite: 1583
  passed. PHPStan, Pint and `tsc` clean. No kept tests or QA (postponed by the
  user; list on TASK-0043).
- **Decision (user):** a deal added by hand keeps joining the contact's recent
  open deal, like any other lead.
- **To do on existing databases:** `php artisan migrate` and
  `php artisan crm:upgrade`, which adds the lead sources.
- **Not committed:** TASK-0068, TASK-0069, TASK-0052 and TASK-0054.

## Later the same day: TASK-0055 built

- **Done:** the board backend (TASK-0055, now `in-review`):
    - moving open deals to another stage or pipeline, with required fields
      checked and the history, timeline, audit entry and event written
    - moving a deal forward by stage purpose, for Quotes and Scheduling later
    - the board's columns with counts, totals and cards, and loading more
- **Correction:** stage changes now count as contact (missed in TASK-0052).
- **Design:** DES-0007 amended.
- **Unblocked:** TASK-0072 (board page) moved to `todo`. TASK-0056 (won, lost,
  reopen) still waits for TASK-0053.
- **Checks run:** a throwaway test passed and was deleted. Full suite: 1583
  passed. PHPStan, Pint and `tsc` clean. No kept tests or QA (postponed by the
  user; list on TASK-0043).
- **Not committed:** TASK-0068, TASK-0069, TASK-0052, TASK-0054 and TASK-0055.

## Later the same day: TASK-0072 built

- **Done:** the board page (TASK-0072, now `in-review`): columns with counts
  and totals, cards, a pipeline switcher, loading more while scrolling, a
  "Board" menu item and an empty page when there is no pipeline.
- **Open:** cards link to the deal page, which TASK-0071 builds; until then
  the click fails. The currency is not shown with amounts yet.
- **Changed:** main menu items stay marked on the pages below them. One
  existing test now expects Board in the Owner's menu.
- **Unblocked:** TASK-0073 (drag and drop) moved to `todo`.
- **Checks run:** a throwaway test passed and was deleted. The other 1583
  tests passed. PHPStan, Pint, `tsc`, `vp check` and the build are clean. Not
  opened in a browser. No kept tests or QA (postponed by the user; list on
  TASK-0043).
- **Not committed:** TASK-0068, TASK-0069, TASK-0052, TASK-0054, TASK-0055 and
  TASK-0072.
