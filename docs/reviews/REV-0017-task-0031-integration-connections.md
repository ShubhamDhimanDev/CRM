---
id: REV-0017
title: QA review - TASK-0031 Integration connections with encrypted credentials
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-18
updated: 2026-12-21
related:
    [
        TASK-0031,
        TASK-0032,
        PLAN-0001,
        REQ-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        DES-0004,
        REV-0004,
    ]
tags: [m0, integrations, credentials]
---

# REV-0017: QA review - TASK-0031 Integration connections with encrypted credentials

## Scope

[TASK-0031](../tasks/TASK-0031-integration-connections-credentials.md), checked
against [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) (I1-I6,
"Connections", "Health", "Secrets handling"),
[DES-0001](../designs/DES-0001-module-map-phase-1.md) (module map, D7),
[DES-0003](../designs/DES-0003-authorization-visibility-audit.md) (redaction)
and [REV-0004](REV-0004-task-0015-audit-log-writer.md) finding 3. The change
was uncommitted on `dev` (last commit `f5a93b0`), next to four other tasks.

- `app/Modules/Integrations/` (all files) and its migration
- `resources/js/pages/integrations/admin/connections.tsx`,
  `resources/js/components/integrations/`, `resources/js/types/integrations.ts`
- `tests/Feature/Modules/Integrations/`

**Not checked:** MySQL 8, a real provider (none exists yet), two real
processes connecting at once, a screen reader, 360 px width.

## Checks run

| Check                       | Command                                                                                                         | Result                                                                                                   |
| --------------------------- | --------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| Targeted tests              | `php artisan test --compact` on the Integrations folder, five Platform test files and `tests/Unit/Architecture` | 195 passed (680 assertions); shared run with [REV-0016](REV-0016-task-0029-custom-field-filters-tags.md) |
| Full gate                   | `composer ci:check`                                                                                             | Not rerun by QA. The main session reports 1392 tests passed and all checks clean                         |
| Probes (temporary, deleted) | 10 probe cases in `tests/Feature/QaProbeFields/`                                                                | Results below                                                                                            |
| Browser                     | The built app with the tests' fake provider on a throwaway database, dark mode                                  | Connect, edit with a blank secret, empty state and keyboard walked; no console errors                    |

## Probe results

**No secret came out of**

- session flash and old input, and JSON or redirect validation errors, with
  five malformed forms (a plain string, a nested array, an oversized value, an
  unknown provider, a missing label);
- Inertia props, audit entries, `toArray()`, `toJson()` and a dump of the
  connection model;
- logs, when the check throws an exception containing the key;
- the stack trace of the lock timeout (finding 8);
- queue payloads: the jobs carry the connection id only (read in the code).

**Also holds up**

- Every route needs the view or the manage permission; a viewer gets 403 on
  all four write routes.
- With the module off, every route answers 404 even for the Owner, the menu
  item is gone, the jobs and the hourly sweep do nothing, and adapters report
  themselves unavailable.
- A blank secret on edit keeps the stored value.
- One open connection per provider: a per-provider cache lock around the check
  and the insert. Read in the code and correct for a shared cache store.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | Location                                                                                                                                                                                    | Owner                                      | Fix task         | Status              |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------ | ---------------- | ------------------- |
| 1   | Major    | `dump()`, `dd()` and `var_export()` of a `Credentials` object print the plain secret, although the class promises that dumping shows only `[redacted]`. Symfony's dumper adds `__debugInfo()` to the real private properties instead of replacing them. Proven with a probe. The existing test covers only `print_r()`. Fix: hold the values in PHP's `SensitiveParameterValue`; QA checked that this closes all three. Add the dumper to `CredentialSecrecyTest`.                                                       | `app/Modules/Integrations/Data/Credentials.php:31`                                                                                                                                          | backend-developer                          | TASK-0031        | resolved            |
| 2   | Major    | One connection whose credentials cannot be decrypted takes down the whole page. This happens when `APP_KEY` changes without `APP_PREVIOUS_KEYS`, or a database copy runs under another key. Proven: the page and a save that enters a new key both answer 500, and the health check job fails without changing the status. Disconnect still works, but its button is on the broken page. Fix: treat unreadable credentials as missing, show an error status asking for the keys again, and let edit and disconnect work. | `app/Modules/Integrations/Models/IntegrationConnection.php:82`; `Http/Controllers/Admin/ConnectionController.php:141`; `Actions/UpdateConnection.php:66`; `Actions/CheckConnection.php:109` | backend-developer                          | - (PM to assign) | resolved            |
| 3   | Minor    | Only a changed secret triggers a check. Proven: correcting a wrong account id on a failing connection leaves it on "Error" with nothing queued, so its adapters stay unavailable until the hourly sweep or "Check now". A result computed with the old settings is also stored. On a revoked connection, saving the same key again does nothing and "Check now" is not offered. Fix: check after a settings change too, and allow a check on a revoked connection.                                                       | `app/Modules/Integrations/Actions/UpdateConnection.php:73`, `:122`; `Actions/CheckConnection.php:70`                                                                                        | backend-developer                          | - (PM to assign) | resolved            |
| 4   | Minor    | A connection can stay on "Checking" until someone presses "Check now", because the hourly sweep skips `pending`. Proven: the first check ran while the module was off; after switching it on, the sweep did not check it. A lost job has the same effect. Fix: include `pending` in the sweep.                                                                                                                                                                                                                           | `app/Modules/Integrations/Jobs/QueueConnectionHealthChecks.php:48`                                                                                                                          | backend-developer                          | - (PM to assign) | resolved            |
| 5   | Minor    | The stored state can be out of date. After a key change the page shows "Checking" next to the old error. And when two checks overlap, the older one can finish last and overwrite the newer result. Both proven. Fix: clear `last_error` when a check is queued, and drop a result when a newer one was stored meanwhile.                                                                                                                                                                                                | `app/Modules/Integrations/Http/Controllers/Admin/ConnectionController.php:164`; `Actions/CheckConnection.php:68-70`                                                                         | backend-developer                          | - (PM to assign) | resolved            |
| 6   | Minor    | Redaction of a provider's error text misses a key that is JSON-escaped, base64-encoded (basic auth) or cut short. Proven. The text is stored in `last_error` and shown to anyone with the view permission. The real safeguard is that a checker returns a status and an error code only. Fix: also redact the JSON and base64 forms, and have the first adapter's tests assert its messages.                                                                                                                             | `app/Modules/Integrations/Data/Credentials.php:127`                                                                                                                                         | backend-developer                          | - (PM to assign) | resolved            |
| 7   | Minor    | A provider can declare a secret as a plain field by mistake, and nothing stops it. Proven with a plain `private_key` field: its value appears on the page and in the audit log, because `private_key` is also missing from the audit word list (REV-0004 finding 3, still open). Fix: the registry refuses a plain field with a secret-looking name, and the word list is extended as REV-0004 proposes.                                                                                                                 | `app/Modules/Integrations/Contracts/ProviderRegistry.php:123`; `app/Modules/Platform/Actions/RecordAudit.php` (`SECRET_NAME_WORDS`)                                                         | software-architect, then backend-developer | - (PM to assign) | open (partly fixed) |
| 8   | Minor    | Waiting more than 10 seconds for another connect of the same provider gives a server error instead of a message. Proven: 500, `LockTimeoutException`.                                                                                                                                                                                                                                                                                                                                                                    | `app/Modules/Integrations/Actions/ConnectProvider.php:71`                                                                                                                                   | backend-developer                          | - (PM to assign) | resolved            |
| 9   | Minor    | Closing the connect or edit dialog loses keyboard focus. Proven in the browser: after Escape, Enter does nothing and Tab starts at the top of the page. The dialogs have no Radix trigger, so nothing receives focus. Fix: return focus to the button in `onCloseAutoFocus`.                                                                                                                                                                                                                                             | `resources/js/pages/integrations/admin/connections.tsx:123`; `resources/js/components/integrations/connection-row.tsx:174`                                                                  | frontend-developer                         | - (PM to assign) | resolved            |
| 10  | Minor    | In dark mode the "Disconnect" text has a contrast of about 2:1 (WCAG AA needs 4.5:1), computed from the theme colours. `passkey-item.tsx` uses the same style.                                                                                                                                                                                                                                                                                                                                                           | `resources/js/components/integrations/connection-row.tsx:129`                                                                                                                               | frontend-developer                         | - (PM to assign) | resolved            |

**Note:** an optional secret cannot be cleared once set, because blank means
unchanged. Disconnecting and connecting again is the way round it.

## Open decisions

**Core or optional module.** DES-0001 (approved) lists Integrations as core;
criterion 4 says it can be switched off. The code follows criterion 4. QA
recommends **core**, as designed. The user or `software-architect` decides.

| Choice              | Consequence                                                                                                                                                                                                                                                                   |
| ------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Core (recommended)  | Always on. A single service is stopped by disconnecting it or by switching off the module that uses it (DES-0004 I6). `isCore()` returns true, criterion 4 is dropped and the switch tests change.                                                                            |
| Optional (as built) | One switch stops lead intake, payments, mailboxes and captcha together. While it is off, admins cannot see or disconnect stored keys. TASK-0032 must still answer webhooks with 200, because providers may disable an endpoint that keeps returning 404. DES-0001 is amended. |

Decide before TASK-0032 starts, since it defines the webhook behaviour.

**Who alerts on `ConnectionStatusChanged`.** QA recommends
[TASK-0032](../tasks/TASK-0032-webhook-pipeline-outbound-http.md). DES-0004
gives failed webhooks the same recipients and the same hourly limit, and that
task's failures also change the connection status. `PermissionHolders` already
exists for the recipients. TASK-0032 has no such criterion today, so
`project-manager` should add one. It must ship before the first real adapter.

## Acceptance criteria coverage (QA)

| Criterion                                                                                       | Code                                                                   | Test                                | Status                                            |
| ----------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ----------------------------------- | ------------------------------------------------- |
| Credentials use the `encrypted` cast and never appear in logs, audit diffs, props or exceptions | `IntegrationConnection`, `Credentials`, `CheckConnection`, `dontFlash` | `CredentialSecrecyTest`             | Met for the listed places; dumps leak (finding 1) |
| Adapters register by capability; a fake adapter exists                                          | `ProviderRegistry`, `ProviderDefinition`                               | `ProviderRegistryTest`, `Fixtures/` | Met                                               |
| Admin page lists connections with status and last check; changes are audited                    | `ConnectionController`, the three write Actions, `connections.tsx`     | `ConnectionControllerTest`; browser | Met (findings 2, 5, 9)                            |
| The module can be switched off                                                                  | `IntegrationsModule`                                                   | `IntegrationsModuleSwitchTest`      | Met as written; conflicts with DES-0001           |

## Verdict

**GO WITH FOLLOW-UPS**, on the condition that finding 1 is fixed before the
commit: it is a one-property change to the class whose only job is to hide
secrets. Findings 2-8 must be closed before the first real adapter; until
then no install can store a connection. Findings 9 and 10 belong to the next
accessibility pass.

QA left the task status at `in-review`; the main session moves it.

## Resolution log

- 2026-12-18 - Review written; findings 1-10 open.
- 2026-12-21 - backend-developer: findings 1-6 and 8-10 fixed (9 and 10 checked in
  the browser only; a key cut short by the provider is still not redacted).
  Finding 7: the registry now refuses plain fields whose name is on the audit
  secret-name list, but `private_key` is not on that list (REV-0004
  finding 3). `passkey-item.tsx` still has the low contrast. Main session: checked the fixes and reran the gate, 1508 tests pass.
