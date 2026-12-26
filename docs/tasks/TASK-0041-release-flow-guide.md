---
id: TASK-0041
title: Write the release-flow guide from staging to client installs
type: task
status: in-review
owner: devops-engineer
priority: medium
plan: PLAN-0001
plan_rows: [120]
depends_on: [TASK-0040]
created: 2026-12-10
updated: 2026-12-26
related: [REQ-0001, ADR-0002, ADR-0008]
tags: [m0, devops, release]
---

# TASK-0041: Write the release-flow guide from staging to client installs

## Description

Document the release flow decided on 2026-12-10: `dev` -> verification on staging -> the user merges to `main` and tags the release -> client production installs (ADR-0002, ADR-0008).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #120. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: -.

## Acceptance criteria

- [x] A GUIDE in `docs/guides/` describes each step, who does it (the user merges, tags and deploys), and the checks at each step.
- [x] It includes how staging is reset and reseeded per pack and release.
- [x] It explains how a tagged release reaches each client install and how `crm:upgrade` is run.
- [x] The guide is listed in `docs/guides/README.md`.

## Implementation notes

- Files/areas: `docs/guides/`.
- Depends on: [TASK-0040](TASK-0040-staging-environment-setup.md).
- Plan row #120 was added on 2026-12-10.

## Checklist

- [x] Configuration or GUIDE written
- [ ] Verified on the staging server (where it applies)
- [x] `npm run check` clean for `docs/` changes
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - for the install and deploy guides: `notifications:vapid` once per install (TASK-0036), the keys in the backup, then `config:cache` and a restart of the queue workers; outgoing HTTPS to the hosts in `services.web_push.hosts`.
- 2026-12-26 - main session - wrote [the guide](../guides/release-flow.md) before staging exists, so that TASK-0040 can use it. The reset, install, dry run and upgrade commands were run on SQLite on the development computer; the server steps were not tried. It has to be followed once on staging and corrected.

## Outcome

_Filled in when done or cancelled._
