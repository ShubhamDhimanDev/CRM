---
id: TASK-0060
title: Build the embed script and form source management
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [56]
depends_on: [TASK-0059]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, leads, forms, backend]
---

# TASK-0060: Build the embed script and form source management

## Description

Part 2 of 2 of plan row #56 (size L). The script a website includes to show a form, and the Actions behind the form sources admin. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9) and K18.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #56. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2.

## Acceptance criteria

- [x] `GET /capture/{publicKey}/embed.js` renders the mapped form fields, the honeypot and the captcha widget, and posts to the capture endpoint; for an unknown, inactive or archived key it renders nothing.
- [x] Admins (`leads.source.update`) create form sources, edit the field map (`contact.*`, `deal.title`, `cf.<key>`, `attribution.*`, `message`) and options, rotate the public key, and activate, deactivate or archive a source; all of it is audited.
- [x] A `form` or `ad_platform` source cannot be activated with an empty field map.
- [x] The inbound log (`leads.submission.view`) lists submissions with status and rejection reason.

## Implementation notes

- Files/areas: `app/Modules/Leads/`.
- The admin pages come in TASK-0077.
- Depends on: [TASK-0059](TASK-0059-form-capture-endpoint-spam.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependency is built (TASK-0059 in review). The field targets are in `FieldTargets`, the options in `FormOptions`; validate that the honeypot is not a mapped field and that allowed origins are written as `https://host`.
- 2026-12-23 - main session - started (chosen by the user); built the embed script, the Actions for form sources with their checks and audit, and the inbound log as a list.
- 2026-12-23 - main session - 2 throwaway tests (adding, changing, rotating and archiving a form, every refused value, the script's content, the log and its filters) passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. The script's syntax was checked, but it was never run in a browser or on a website; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`; TASK-0077, TASK-0061 and TASK-0063 moved to `todo`.

## Outcome

- `GET /capture/{publicKey}/embed.js` sends `resources/js/embed/lead-form.js` with the form's definition (`EmbeddedForm`). It is plain JavaScript, not bundled, and browsers keep it for 5 minutes. For an unknown, inactive or archived form it is an empty script.
- `EmbeddedForm::snippet()` gives the HTML to copy: a marked `div` and the script. Without the `div` the form appears right after the script.
- The form takes the website's own look; the `crm-form` classes are there to style. It sends the page address and the referrer along, and shows the thank-you text or opens the success page.
- `SaveLeadSource` adds a form (switched off) or changes any source; the manual and import sources only have a name, pipeline, tags and channel. The fields are also stored as a list in `options.fields`, with label and required, because MySQL does not keep the order of JSON keys.
- Also `RotateFormKey`, `UnarchiveLeadSource` (comes back switched off), and the existing `SetLeadSourceActive` and `ArchiveLeadSource`. A form can only be switched on when a name, an email or a phone number is mapped.
- `SubmissionList` is the list `leads.submissions` for the inbound log, with filters on status, source and date. Permissions `leads.source.update` and `leads.submission.view`, for admins.
- **Open points:** the admin pages and their routes come with TASK-0077, so forms still cannot be managed on screen. The embedded form shows the reCAPTCHA v2 checkbox, not v3; Turnstile works with both of its modes. Campaign details are read from the page with the form, so they are lost when a visitor first lands on another page of the website.
