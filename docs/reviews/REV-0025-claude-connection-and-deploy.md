---
id: REV-0025
title: Security review - Claude connection and automatic deploy
type: review
kind: security
status: open
verdict: PASS WITH FINDINGS
owner: security-analyst
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0154, TASK-0156, TASK-0040, DES-0014, REV-0021]
tags: [security, mcp, oauth, deploy]
---

# REV-0025: Security review - Claude connection and automatic deploy

## Scope

[TASK-0154](../tasks/TASK-0154-claude-admin-mcp-server.md) and [DES-0014](../designs/DES-0014-claude-admin-mcp-server.md): the MCP server, its sign-in and tokens; and the workflows in `.github/`. The tools for customer records ([TASK-0156](../tasks/TASK-0156-claude-mcp-crm-records.md)) were read before they were merged; they work the same way and gave no finding.

The code was read at `0e1a281`. Everything was tried on a local copy only, never
on the test server.

## Checks run

| Check                | Command                                | Result                                                              |
| -------------------- | -------------------------------------- | ------------------------------------------------------------------- |
| Tests before         | `php artisan test --parallel`          | 1696 passed                                                         |
| Tests with the fixes | `php artisan test --parallel`          | 1718 passed                                                         |
| Types and style      | Larastan, Pint, `npm run check`, `tsc` | clean                                                               |
| PHP packages         | `composer audit`                       | 1 medium in `spomky-labs/pki-framework`, updated to 1.6.5; now none |
| Browser packages     | `npm audit`                            | none                                                                |

## Looked at and found sound

- Every action runs through the same route, validation and permission checks as in the admin panel; Claude never has more rights than its user.
- Consent asks for the password, uses PKCE, and accepts only the allowed redirect addresses. Access lasts one hour, the connection 30 days without use.
- Deactivating a user or resetting the password ends the connection.
- The deploy uses pinned actions (compared with their upstream tags), few rights, a checked server key, and stops when private files are reachable from outside.

## Findings

| #   | Severity | Finding                                                                             | Location              | Owner             | Fix task  | Status |
| --- | -------- | ----------------------------------------------------------------------------------- | --------------------- | ----------------- | --------- | ------ |
| 1   | Low      | Connecting a Claude was not in the audit log, only disconnecting                    | `RecordConnection`    | backend-developer | TASK-0154 | fixed  |
| 2   | Low      | Clients that registered and were never used stayed for good; now deleted each night | `DeleteUnusedClients` | backend-developer | TASK-0154 | fixed  |

## Accepted risks and recommendations

- The confirmation of a sensitive action is asked by Claude itself. It guards against mistakes; the limit is the user's permissions.
- Recommended: build and deploy in separate jobs so that the server key is not present during the build, wait for the tests before a deploy, and limit the key to the deploy command on the server.

## Verdict

PASS WITH FINDINGS. Both findings are fixed; the recommendations wait for the user.

## Resolution log

- 2026-12-28 - the findings marked fixed were fixed with tests in the same change.
