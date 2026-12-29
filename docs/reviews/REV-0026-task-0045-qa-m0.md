---
id: REV-0026
title: QA review - TASK-0045 M0 foundations
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-29
updated: 2026-12-29
related: [TASK-0045, PLAN-0001, REQ-0001, TASK-0043]
tags: [m0, qa]
---

# REV-0026: QA review - TASK-0045 M0 foundations

## Scope

[TASK-0045](../tasks/TASK-0045-qa-review-m0.md): install, brand, users, roles,
teams, modules, settings and the audit log. The single M0 tasks were not checked
one by one on the test site.

The test site is crm.insanedev.in with demo data. The user approved one run there
with dummy records; it was done on 2026-12-29. The other checks ran on a local copy.

## Checks run

| Check                  | Command                                               | Result                                                                          |
| ---------------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------- |
| Suite on SQLite        | `php artisan test --parallel`                         | 2,853 tests; 2 failed on files shared with a second run and pass when run apart |
| Suite on MariaDB 10.11 | same, PHP 8.3                                         | 2,853 tests; 6 failed for the same reason and pass when run apart               |
| Suite on MySQL 8.0     | same, PHP 8.3                                         | 2,856 passed, with the fixes of this review                                     |
| Style and types        | Pint, PHPStan, `npm run check`, `npm run types:check` | clean                                                                           |
| Developer tools        | `/_inertia/devtools/entries` without signing in       | was open on the test site, now 404                                              |

## Findings

| #   | Severity | Finding                                                                                                                          | Location                                     | Owner           | Fix task  | Status                                                                                                |
| --- | -------- | -------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------- | --------------- | --------- | ----------------------------------------------------------------------------------------------------- |
| 1   | Major    | The test site ran with `APP_ENV=local` and `APP_DEBUG=true`: recent page data and error details were readable without signing in | server `.env`, `config/inertia.php`          | devops-engineer | TASK-0045 | fixed: the user changed the settings; the tools now stay off unless switched on, and the deploy warns |
| 2   | Minor    | Two-factor login per role, its reset and the creation of the first Owner had no tests                                            | `SetRoleTwoFactor`, `EnsureTwoFactorIsSetUp` | tester          | TASK-0043 | fixed                                                                                                 |
| 3   | Major    | Backups stay on the same server                                                                                                  | Backups                                      | devops-engineer | TASK-0040 | open                                                                                                  |
| 4   | Minor    | The M0 tasks were not checked one by one on the test site; browser and keyboard checks listed in TASK-0043 are open              | -                                            | qa-lead         | TASK-0147 | open                                                                                                  |

## Acceptance criteria coverage (QA)

| Criterion                | Code                                  | Test                                            | Status                                              |
| ------------------------ | ------------------------------------- | ----------------------------------------------- | --------------------------------------------------- |
| Install with a pack      | `crm:install`                         | `InstallCommandTest`                            | passes; the test site was installed this way        |
| Brand                    | `platform/brand`                      | `ApplyBrandConfigTest`, `BrandDeliveryTest`     | passes                                              |
| Invite users             | `InviteUser`                          | `InviteUserTest`, `AcceptInvitationTest`        | passes; expired, revoked and used links are refused |
| Edit roles and teams     | `UpdateRolePermissions`, `UpdateTeam` | `UpdateRolePermissionsTest`, `UpdateTeamTest`   | passes                                              |
| Switch modules           | `SetModuleEnabled`                    | `EnsureModuleEnabledTest`, `PermissionGateTest` | passes                                              |
| See the audit log        | `RecordAudit`                         | `RecordAuditTest`, `AuditLogQueryTest`          | passes; read on the test site                       |
| No writes across modules | -                                     | `tests/Unit/Architecture`                       | passes                                              |

## Verdict

GO WITH FOLLOW-UPS. Before the first client: copies of the backups on another
server, and TASK-0147. The M0 tasks stay `in-review` until they are checked one by one.

## Resolution log

- 2026-12-29 - review written; findings marked fixed were fixed in the same change.
