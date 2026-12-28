---
id: LOG-2026-12-28
title: Claude in the admin panel
type: log
status: final
owner: main-session
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0154, TASK-0156, DES-0014]
tags: [mcp, claude]
---

# 2026-12-28: Claude in the admin panel

## Summary

An MCP server for every admin setting was built, with sign-in, a page for the
connections and a guide.

## Done

- TASK-0154: Let Claude handle the admin settings → in review
- TASK-0156: Let Claude work with the CRM records over MCP → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0154 | new  | in-review |
| TASK-0156 | new  | in-review |

## Decisions made

- none; DES-0014 waits for the user

## Blockers / risks

- Not tried with claude.ai itself or on MySQL 8.

## Next steps

- Update the test server and connect Claude to it.
