---
id: LOG-2026-12-29-phase-1-checks
title: Phase 1 checks before the first client
type: log
status: final
owner: main-session
created: 2026-12-29
updated: 2026-12-29
related: [TASK-0142, TASK-0043, TASK-0045, TASK-0084, TASK-0117, TASK-0136]
tags: [qa, performance, release]
---

# 2026-12-29: Phase 1 checks before the first client

## Summary

The speed targets and the milestones M0 to M3 were checked. The CSV import and the
new-lead alert were too slow and are fixed. Developer tools were open on the test
site and are closed.

## Done

- REV-0026 to REV-0029 written
- Suite on SQLite, MariaDB 10.11 and MySQL 8.0
- One run with dummy records on the test site: deals 127 and 128, quote Q-00040,
  invoice INV-00023 and booking 51

## Status changes

| ID        | From        | To          |
| --------- | ----------- | ----------- |
| TASK-0142 | in-progress | in-review   |
| TASK-0043 | backlog     | in-review   |
| TASK-0045 | backlog     | in-review   |
| TASK-0084 | backlog     | in-review   |
| TASK-0117 | backlog     | in-progress |
| TASK-0136 | backlog     | in-progress |

## Decisions made

- none

## Blockers / risks

- Stripe, a real mailbox, Google and Meta are not connected. Backups stay on the server.

## Next steps

- TASK-0161, TASK-0146 and TASK-0147, then the first client (TASK-0148).
