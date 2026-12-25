---
id: TASK-0093
title: Build the template library pages
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [72]
depends_on: [TASK-0091]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0008]
tags: [m2, communications, ui, admin]
---

# TASK-0093: Build the template library pages

## Description

Plan row #72. Admin pages to find, edit and preview the message templates.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #72. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #53.

## Acceptance criteria

- [x] Admins see all templates by module and channel, with whether each is active.
- [x] The editor changes subject and text, inserts merge fields from a list of those the template may use, and shows an error with the wrong tag.
- [x] The preview shows the email as the customer gets it, with sample values or a chosen record.
- [x] Templates can be switched off and on; leaving with unsaved changes asks first.
- [ ] Works at 360 px and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/communications/admin/`.
- Depends on: [TASK-0091](TASK-0091-template-library-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - unblocked: TASK-0091 built (`in-review`); moved to `todo`.
- 2026-12-25 - main session - built the list, the editor with its preview, and their backend. Checked with a throwaway test of eight cases, deleted after it passed. Not opened in a browser: the criterion on 360 px and the keyboard is open, and the insert menu, the question before leaving and the preview frame were not tried by hand. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Pages: `resources/js/pages/communications/admin/{templates,template}.tsx`, in the admin menu under Communications (`communications.template.update`).
- Backend: `Http/Controllers/Admin/TemplateController`, `Actions/SetMessageTemplateActive`, `Queries/TemplateLibrary`, `Queries/PreviewRecords`.

The preview offers the 25 newest records only; there is no search for an older one. Two admins who save the same text overwrite each other; the audit log keeps both versions.

Left out: a test email to oneself, a button back to the text of the pack, and the SMS segment counter (plan row 91).
