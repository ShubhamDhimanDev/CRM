---
id: DES-0003
title: Authorization, teams, record visibility, invitations and the audit log
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-10
updated: 2026-12-26
related:
    [
        TASK-0003,
        TASK-0016,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0002,
        DES-0004,
        ADR-0004,
        ADR-0007,
        ADR-0009,
        REV-0006,
        REV-0008,
        TASK-0068,
    ]
amended_by:
    [
        TASK-0016,
        REV-0006,
        REV-0008,
        REV-0019,
        TASK-0024,
        REV-0007,
        TASK-0068,
        TASK-0063,
        TASK-0141,
        DES-0013,
        TASK-0142,
    ]
superseded_by:
tags: [authorization, permissions, roles, teams, visibility, invitations, audit]
---

# DES-0003: Authorization, teams, record visibility, invitations and the audit log

> **Amended 2026-12-26 by [TASK-0142](../tasks/TASK-0142-mysql-performance-pass.md)
> (speed of permission checks):** Platform binds its own registrar in place of
> spatie's, `Platform\Access\IndexedPermissionRegistrar`. It finds a permission by
> guard and name in the list spatie has loaded, because spatie's own index works
> only with spatie's model class. It keeps no answers about users and is made again
> whenever that list is loaded anew, so when a change applies stays the same.

> **Amended 2026-12-26 by [DES-0013](DES-0013-erase-personal-data.md):** the audit
> log has one exception to "append-only", and there is one more permission; see
> [the amendment](#amendment-2026-12-26-erasing-personal-data).

> **Amended 2026-12-14 by [TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md)
> (details in
> [DES-0002, amendment 2026-12-14](DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering)):**
> the Platform permissions gain `platform.commerce_settings.update` (tax,
> payment terms and bank details, numbering), granted by default to
> `admin` and `accounts`.

> **Amended 2026-12-14 by [REV-0006](../reviews/REV-0006-task-0017-permissions-registry.md)
> (finding 1, privilege escalation through delegated admin permissions;
> approved by the user 2026-12-14):** delegation limits D1-D8. Only an
> active Owner assigns, removes or changes a privileged role (`owner`,
> `admin`, or any role granting an access-management permission), hands out
> `platform.user.update`, `platform.user.invite`, `platform.role.update` or
> `platform.team.update`, or manages a user who holds a privileged role.
> Everyone else can only give, take or edit access within their own grants,
> and never their own access or a role they hold. Role keys never change.
> Invitations are checked when sent and again when accepted. Every access
> Action takes one authorization lock and decides on fresh database reads.
> This replaces the "Roles" rule "Only an Owner may grant or revoke `owner`
> or change the `admin` role's grants. Admins manage non-system roles.",
> extends "System roles cannot be deleted or renamed by key" to every role,
> and adds D2, D3 and D6 to the "Invite" row of "Users and invitations".
> Details, code changes and tests:
> [Amendment 2026-12-14](#amendment-2026-12-14-delegation-limits).
>
> **Approved 2026-12-14 by the user** (relayed by the main session): the
> delegation-limits amendment as designed, with the recommended answer to
> all four of its decisions: (1) only the Owner makes or removes Admins and
> manages other Admins' accounts; (2) only the Owner hands out all four
> access-management permissions; (3) role keys are fixed for every role,
> custom roles included; (4) resending an invitation makes the resender the
> inviter. See
> [Decisions for the user](#decisions-for-the-user).

> **Amended 2026-12-17 by [REV-0008](../reviews/REV-0008-task-0019-teams-record-visibility.md)
> (finding 2; approved by the user 2026-12-17):**
> `platform.user.update` governs a user's team memberships, managed teams
> and primary team (`UpdateUserTeams`), as the "Platform permissions" text
> above already says. `platform.team.update` governs the team tree only.
> Details:
> [Amendment 2026-12-17: Who changes a user's teams](#amendment-2026-12-17-who-changes-a-users-teams).

> **Amended 2026-12-17 by [REV-0008](../reviews/REV-0008-task-0019-teams-record-visibility.md)
> (finding 1, stale visible team ids after a membership change):** the
> visible-team-ids cache key gains a per-user member version. A membership
> change rotates that version after commit, instead of forgetting the
> user's entry. Details:
> [Amendment 2026-12-17: Member version in the visible-teams cache](#amendment-2026-12-17-member-version-in-the-visible-teams-cache).

> **Amended 2026-12-21 by [REV-0019](../reviews/REV-0019-task-0025-invitation-acceptance-page.md)
> (finding 1; approved by the user 2026-12-21):** the `invitations` rate
> limit goes from 10 to 30 requests a minute per IP, opening and submitting
> counted together. A failed submit counts twice, and people in one office
> often share an address. The 40-character token still makes guessing
> impractical.

> **Amended 2026-12-21 by [TASK-0024](../tasks/TASK-0024-users-teams-admin-ui.md)
> (approved by the user 2026-12-21):** every invitation needs at least one
> role, and a non-Owner invites people into, adds people to and moves only
> their own teams and the sub-teams of those (D9). Details:
> [Amendment 2026-12-21: Who may be invited where](#amendment-2026-12-21-who-may-be-invited-where).

> **Amended 2026-12-22 by [REV-0007](../reviews/REV-0007-task-0018-module-registry-navigation.md)
> (findings 1, 2 and 5):** "Gate order" step 1 refuses a check when any module
> it touches is off: the module its name starts with, declared or not, and the
> modules of all its arguments. It also runs for guests, who then go straight
> to the policies. The `module:<key>` middleware always runs before `can:`, so
> a disabled module answers 404.
>
> **Amended 2026-12-22 by [TASK-0068](../tasks/TASK-0068-contacts-ui.md):**
> `RecordVisibility` gains `permits(User, string $permission): bool` for
> checks with no record in mind (menu items, buttons, page panels): a
> scoped ability passes at any scope, any other goes through the gate.
> `$user->can()` with a scoped ability's name is always false, because only
> its `.own`, `.team` and `.all` names are stored. The navigation registry
> uses `permits()` for item permissions.
>
> **Amended 2026-12-23 by [TASK-0063](../tasks/TASK-0063-meta-connection-webhook.md)
> (REV-0004 finding 3):** redaction compares names without case, `_`, `-` and
> spaces, so `x-api-key` and `apiKey` match `apikey`. The words are
> `password`, `passphrase`, `secret`, `token`, `apikey`, `accesskey`,
> `privatekey`, `authorization` and `credentials`.
>
> **Amended 2026-12-26 by [TASK-0141](../tasks/TASK-0141-two-factor-per-role.md)
> (user decision 2026-12-26):** two-factor login is required for `owner` and
> `admin`. `roles.requires_two_factor` (boolean, default false) holds it, and only
> an active Owner changes it (`SetRoleTwoFactor`, audited as
> `platform.role.two_factor_changed`). The middleware `EnsureTwoFactorIsSetUp` in
> the `web` group leads a user of such a role to the security settings until an
> authenticator app is confirmed; JSON requests get 403. A passkey alone does not
> count, because its user can still sign in with the password only.
> `crm:two-factor:reset` lets somebody back in who lost phone and recovery codes
> (`platform.user.two_factor_reset`).

## Context & goals

Turns [ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md)
into a buildable design for the Platform module
([TASK-0003](../tasks/TASK-0003-design-authorization-visibility-audit.md),
plan row #3), plus invitation-only onboarding (REQ-0001 A3) and the
append-only audit log (REQ-0001 #65). It gates TASK-0014 (migrations),
TASK-0015 (audit writer), TASK-0017 (permissions), TASK-0019 (teams and
visibility), TASK-0020 (users and invitations) and the admin UIs
TASK-0023/0024/0026.

Constraints carried in: single-brand install, no tenancy (ADR-0004);
`spatie/laravel-permission` with teams off (ADR-0009); module keys and
public surface from [DES-0001](DES-0001-module-map-phase-1.md); settings and
registries from [DES-0002](DES-0002-platform-settings-admin-registries.md);
SQLite and MySQL portability (ADR-0007). Checked in the repository on
2026-12-10: `config/fortify.php` enables `Features::registration()`;
`App\Models\User` has an integer `id`, 2FA columns and passkeys.

## Decisions

| #   | Decision                                                                                                                                                                                                                                                                                                                         | Why                                                                                            |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| A1  | **Platform owns one `Gate::before`** that runs, in order: (1) deny if the ability belongs to a disabled module, (2) allow the Owner, (3) answer registered permission names with spatie's `hasPermissionTo`, (4) otherwise defer to policies. Spatie's own gate hook is turned off (`register_permission_check_method = false`). | Guarantees the module check runs first (ADR-0009 section 5) regardless of provider boot order. |
| A2  | **Permissions are declared in code through a registry and synced into spatie's table**; each declaration names the roles that get it by default. Sync only adds permissions and default grants, never removes grants an admin changed.                                                                                           | Upgrades stay additive (ADR-0004 section 5); the matrix stays admin data.                      |
| A3  | **A role keeps at most one scope per scoped ability**; saving the matrix stores only the chosen scope. Across several roles the widest scope wins.                                                                                                                                                                               | Unambiguous matrix and checks.                                                                 |
| A4  | **Visible team ids are computed in PHP** from a cached copy of the whole team tree (id, parent) plus the user's memberships, cached per user under a tree version.                                                                                                                                                               | No recursive SQL (portable), tiny data at S1-S3, one cache read per request.                   |
| A5  | **The primary team is a column on `users`** (`primary_team_id`), not a flag on the membership pivot.                                                                                                                                                                                                                             | Enforces "exactly one primary" without partial unique indexes (not portable to MySQL).         |
| A6  | **Teams are archived, never deleted**; users are deactivated, never deleted (Phase 1).                                                                                                                                                                                                                                           | Records and audit rows in other modules keep valid references.                                 |
| A7  | **Invitations use a random token stored only as a SHA-256 hash**, single use, expiring after 7 days, revocable; acceptance verifies the email.                                                                                                                                                                                   | Revocation and single use are not possible with plain signed URLs.                             |
| A8  | **Audit rows are written synchronously in the same transaction** as the change, by a model trait for attribute changes and by explicit Actions for business events. Rows are never updated or deleted by the application.                                                                                                        | An audit entry cannot be lost when the change commits, and cannot be edited.                   |
| A9  | **Polymorphic references use an enforced morph map** with aliases `<module-key>.<model>` (for example `pipelines.deal`), registered by each module's provider.                                                                                                                                                                   | Stable `subject_type` values across refactors; also used by timeline and tasks.                |
| A10 | **The user's permission names are a once prop keyed by an authorization version**, so the client refreshes them on the next request after any role, matrix or team change.                                                                                                                                                       | Keeps ADR-0009's once prop and meets REQ-0001 #64 "changes on the next request".               |

## Domain model

```mermaid
erDiagram
    USER }o--o{ ROLE : "model_has_roles (spatie)"
    ROLE }o--o{ PERMISSION : "role_has_permissions (spatie)"
    USER }o--o{ TEAM : "team_user (member, manager)"
    USER }o--o| TEAM : "primary_team_id"
    TEAM |o--o{ TEAM : "parent_id (tree)"
    USER ||--o{ INVITATION : "invited_by"
    INVITATION }o--o| USER : "accepted_user_id"
    USER ||--o{ AUDIT_LOG : "actor_id"
```

Scoped records in other modules carry `owner_id -> users.id` and
`team_id -> teams.id` (DES-0001).

## Database schema

> **2026-12-10 - database-engineer - schema reviewed:** confirmed the
> architect's draft with non-behavioural corrections: every FK to `teams` and
> every FK to `users` outside the `team_user` pivot is now `restrictOnDelete`
> (was `nullOnDelete` on `users.primary_team_id`,
> `invitations.primary_team_id`, `invitations.accepted_user_id` and
> `audit_logs.actor_id`); `audit_logs.changes` renamed to `diff` (collides
> with Eloquent's `$changes` property); added the `audit_logs` index
> (`subject_type`, `id`) for the viewer's record-type filter; `team_user`
> user index widened to (`user_id`, `team_id`); FK columns indexed explicitly
> (SQLite does not create FK indexes); `roles.label` gets `default('')`
> (SQLite cannot add a NOT NULL column without one); added the index map,
> portability notes and audit growth notes below. No behaviour changed.
> `database-engineer` writes the migrations in TASK-0014.

All types are portable to SQLite and MySQL 8 (ADR-0007): no DB enums
(string columns with PHP backed enums), no partial indexes, no recursive SQL,
JSON only for unfiltered data. Migrations live in
`app/Modules/Platform/Database/Migrations` (ADR-0005) and every one runs on
both engines from `migrate:fresh` and rolls back.

**Delete behaviour.** Teams are archived and users deactivated, never deleted
(A6). Every FK to `teams`, and every FK to `users` except the `team_user`
pivot, is `restrictOnDelete`, so an accidental hard delete fails instead of
silently rewriting history. `team_user.user_id` is `cascadeOnDelete`
(membership rows mean nothing without the user). Removing a user for good
(for example a data-erasure request) is not in Phase 1 and needs its own
design.

**General column rules.**

- Every FK column is indexed explicitly (MySQL creates the index with the
  FK; SQLite does not). Where a composite index starts with the FK column it
  serves as that index.
- `timestamp` columns (MySQL `TIMESTAMP`, range ends 2038-01-19) hold only
  past or near-future instants here; far-future dates in other modules use
  `dateTime`. All times are stored in UTC (`app.timezone` stays `UTC`).
- String lengths match Form Request limits (strict mode); writers truncate
  snapshot strings (`*_label`, `user_agent`) to the column length.

**Spatie tables** (`permissions`, `roles`, `model_has_permissions`,
`model_has_roles`, `role_has_permissions`) are created by the package's
published migration with teams off, unchanged. A separate Platform migration
that runs after it adds the `roles` columns:

| Table   | Column        | Type        | Null | Index / FK               | Notes                                                                 |
| ------- | ------------- | ----------- | ---- | ------------------------ | --------------------------------------------------------------------- |
| `roles` | `name`        | (spatie)    | no   | unique with `guard_name` | Used as the stable role **key** (`owner`, `agent`, ...)               |
| `roles` | `label`       | string(100) | no   |                          | Display name; packs may relabel (for example "Fitter"). `default('')` |
| `roles` | `description` | string(255) | yes  |                          |                                                                       |
| `roles` | `is_system`   | boolean     | no   |                          | `default(false)`; true for `owner` and `admin` (not deletable)        |

`model_has_permissions` stays empty: direct user permissions are not used
(ADR-0009). `model_has_roles.model_type` stores the User morph alias (A9), so
the alias is registered before the first role assignment (`crm:install`).
The last-Owner guard's `lockForUpdate` reads `model_has_roles` by `role_id`,
which is the leading column of spatie's primary key (`role_id`, `model_id`,
`model_type`).

**Teams and users:**

| Table       | Column            | Type                      | Null | Index / FK                                           | Notes                                                                                   |
| ----------- | ----------------- | ------------------------- | ---- | ---------------------------------------------------- | --------------------------------------------------------------------------------------- |
| `teams`     | `id`              | bigint unsigned increment | no   | PK                                                   |                                                                                         |
| `teams`     | `name`            | string(100)               | no   |                                                      | Unique among siblings, validated in the Action (a unique index cannot cover root teams) |
| `teams`     | `type`            | string(50)                | no   |                                                      | Admin label: branch, region, team, ...                                                  |
| `teams`     | `parent_id`       | foreignId -> `teams.id`   | yes  | index; FK `restrictOnDelete`                         | Tree; max depth 5; cycles rejected by the Action                                        |
| `teams`     | `archived_at`     | timestamp                 | yes  |                                                      | Archived teams keep visibility of their old records                                     |
| `teams`     | timestamps        |                           |      |                                                      |                                                                                         |
| `team_user` | `id`              | bigint unsigned increment | no   | PK                                                   |                                                                                         |
| `team_user` | `team_id`         | foreignId -> `teams.id`   | no   | unique (`team_id`, `user_id`); FK `restrictOnDelete` |                                                                                         |
| `team_user` | `user_id`         | foreignId -> `users.id`   | no   | index (`user_id`, `team_id`); FK `cascadeOnDelete`   |                                                                                         |
| `team_user` | `is_manager`      | boolean                   | no   |                                                      | `default(false)`; used for escalation and team alerts                                   |
| `team_user` | timestamps        |                           |      |                                                      |                                                                                         |
| `users`     | `primary_team_id` | foreignId -> `teams.id`   | yes  | index; FK `restrictOnDelete`                         | Must be one of the user's memberships (Action rule)                                     |
| `users`     | `deactivated_at`  | timestamp                 | yes  |                                                      | Deactivated users cannot sign in. No index: `users` stays small                         |

The two `users` columns are added by a Platform migration (the `users` table
comes from the shared kernel). `teams` has no index on `archived_at`: the
whole tree (`id`, `parent_id`) is read once into the cache (A4).

**Invitations:**

| Table         | Column             | Type                      | Null | Index / FK                   | Notes                                            |
| ------------- | ------------------ | ------------------------- | ---- | ---------------------------- | ------------------------------------------------ |
| `invitations` | `id`               | bigint unsigned increment | no   | PK                           |                                                  |
| `invitations` | `email`            | string(255)               | no   | index                        | Lower-cased                                      |
| `invitations` | `name`             | string(255)               | yes  |                              | Pre-filled on the acceptance page                |
| `invitations` | `role_names`       | json                      | no   |                              | Role keys to assign on acceptance                |
| `invitations` | `team_ids`         | json                      | no   |                              | Teams to join (`[]` when none)                   |
| `invitations` | `primary_team_id`  | foreignId -> `teams.id`   | yes  | index; FK `restrictOnDelete` |                                                  |
| `invitations` | `token_hash`       | char(64)                  | no   | unique                       | SHA-256 (lower-case hex) of the emailed token    |
| `invitations` | `invited_by`       | foreignId -> `users.id`   | no   | index; FK `restrictOnDelete` | Same `<verb>_by` naming as `settings.updated_by` |
| `invitations` | `expires_at`       | timestamp                 | no   |                              | Created + 7 days                                 |
| `invitations` | `accepted_at`      | timestamp                 | yes  |                              |                                                  |
| `invitations` | `accepted_user_id` | foreignId -> `users.id`   | yes  | index; FK `restrictOnDelete` |                                                  |
| `invitations` | `revoked_at`       | timestamp                 | yes  |                              |                                                  |
| `invitations` | timestamps         |                           |      |                              |                                                  |

`role_names` and `team_ids` are opaque to the database (no FK). A role or
team removed or archived between invite and acceptance is therefore not
caught by a constraint; `AcceptInvitation` must re-check them (TASK-0020).

**Audit log:**

| Table        | Column          | Type                      | Null | Index / FK                                                               | Notes                                                                                             |
| ------------ | --------------- | ------------------------- | ---- | ------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------- |
| `audit_logs` | `id`            | bigint unsigned increment | no   | PK                                                                       | Monotonic; used for cursor pagination                                                             |
| `audit_logs` | `occurred_at`   | datetime(3), UTC          | no   | index                                                                    | `dateTime('occurred_at', precision: 3)`; millisecond precision                                    |
| `audit_logs` | `event`         | string(100)               | no   | index (`event`, `id`)                                                    | `<module-key>.<subject>.<verb>`, for example `pipelines.deal.won`                                 |
| `audit_logs` | `actor_type`    | string(20)                | no   |                                                                          | `user`, `system`, `customer`, `integration` (PHP backed enum)                                     |
| `audit_logs` | `actor_id`      | foreignId -> `users.id`   | yes  | index (`actor_id`, `id`); FK `restrictOnDelete`                          | Set when `actor_type = user`                                                                      |
| `audit_logs` | `actor_label`   | string(255)               | yes  |                                                                          | Snapshot (user name and email, `crm:upgrade`, `stripe webhook`, customer email); truncated to 255 |
| `audit_logs` | `subject_type`  | string(100)               | yes  | index (`subject_type`, `id`); index (`subject_type`, `subject_id`, `id`) | Morph alias (A9)                                                                                  |
| `audit_logs` | `subject_id`    | bigint unsigned           | yes  |                                                                          | No FK: the subject may be in any module's table                                                   |
| `audit_logs` | `subject_label` | string(255)               | yes  |                                                                          | Snapshot, so entries stay readable after changes; truncated to 255                                |
| `audit_logs` | `diff`          | json                      | yes  |                                                                          | `{"before": {...}, "after": {...}}`, changed keys only, redacted                                  |
| `audit_logs` | `context`       | json                      | yes  |                                                                          | Extra facts (reason, bulk count, related ids)                                                     |
| `audit_logs` | `source`        | string(20)                | no   |                                                                          | `web`, `queue`, `console`, `webhook` (PHP backed enum)                                            |
| `audit_logs` | `request_id`    | char(36)                  | yes  |                                                                          | UUID from the request Context; inherited by queued jobs. Not indexed (no viewer filter)           |
| `audit_logs` | `ip_address`    | string(45)                | yes  |                                                                          | IPv4 or IPv6                                                                                      |
| `audit_logs` | `user_agent`    | string(255)               | yes  |                                                                          | Truncated to 255                                                                                  |

No `created_at`/`updated_at`: the `AuditLog` model sets
`CREATED_AT = 'occurred_at'`, `UPDATED_AT = null` and
`$dateFormat = 'Y-m-d H:i:s.v'` (otherwise Eloquent drops the milliseconds).
`actor_id` is `restrictOnDelete`, not `nullOnDelete`, because a `SET NULL`
cascade would rewrite audit rows (A8).

Index map (every viewer query is `ORDER BY id DESC` with a cursor on `id`):

| Index                                | Serves                                              |
| ------------------------------------ | --------------------------------------------------- |
| PK `id`                              | Unfiltered newest-first list                        |
| (`actor_id`, `id`)                   | Filter by user; FK index                            |
| (`event`, `id`)                      | Filter by event                                     |
| (`subject_type`, `id`)               | Filter by record type                               |
| (`subject_type`, `subject_id`, `id`) | History of one record (record panel, subject link)  |
| (`occurred_at`)                      | Date-range filter; finding the id bounds of a range |

Combined filters use the most selective index and filter the rest. For a
date range the viewer keeps the exact `occurred_at` predicate and may add
`id` bounds looked up through the `occurred_at` index, so the scan stays on
the PK; TASK-0026 confirms the plans with `EXPLAIN` on MySQL.

**Audit growth.** Expect roughly 0.5-2 KB per row including indexes, so
10 million rows is in the order of 10-20 GB. Writers keep rows small: bulk
operations store counts and the filter in `context`, not every id. Retention:
kept indefinitely in Phase 1; archival is a scale step (S3). When it comes,
it is a scheduled job that copies or exports and then deletes in `id` order
in small chunks (`WHERE id < ?`, a few thousand rows per statement), run
with a separate maintenance DB user, because the optional production
hardening gives the application DB user no `UPDATE`/`DELETE` grant on
`audit_logs` (devops guide). MySQL partitioning is not used: partitioned
InnoDB tables cannot have foreign keys, and SQLite has no partitioning.

## Application structure

### Permission registry

Platform `Contracts\PermissionRegistry`, filled from each module provider's
`boot()` (extensions the same way):

```php
$permissions->resource('pipelines', 'deal', label: 'Deals')
    ->abilities(['create', 'assign', 'mark_won', 'mark_lost', 'reopen'], defaultRoles: ['admin', 'manager', 'agent'])
    ->scoped(['view', 'update', 'delete', 'export'], defaults: ['admin' => 'all', 'manager' => 'team', 'agent' => 'own']);
```

(Indicative syntax; TASK-0017 fixes it.)

| Rule             | Design                                                                                                                                                                                                                                                                                                                       |
| ---------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Naming           | `<module-key>.<resource>.<ability>[.<scope>]`, lower case, snake_case parts; scoped abilities expand to `.own`, `.team`, `.all`                                                                                                                                                                                              |
| Labels           | From the registry (code); not stored in the DB                                                                                                                                                                                                                                                                               |
| Sync             | Platform `Actions\SyncPermissions`, run by `crm:install`, `crm:upgrade` and `php artisan crm:permissions:sync`: creates missing permissions (guard `web`); on first creation grants them to the declared default roles if those roles exist; reports orphans; deletes orphans only with `--prune` (major releases, ADR-0008) |
| Granting         | Roles only. Users never get direct permissions                                                                                                                                                                                                                                                                               |
| Disabled modules | Their permissions stay in the DB and in role grants; the matrix hides them; checks deny them (A1)                                                                                                                                                                                                                            |

**Platform permissions (Phase 1):** `platform.settings.update`,
`platform.module.update`, `platform.user.view`, `platform.user.invite`,
`platform.user.update` (roles, teams, deactivate), `platform.role.view`,
`platform.role.update`, `platform.team.view`, `platform.team.update`,
`platform.audit.view`, `platform.custom_field.update`, `platform.tag.update`.
Other modules declare theirs in their own designs (DES-0001 lists the
resources).

### Roles

| Key                | System | Default intent (each module's declarations set the exact grants)     |
| ------------------ | ------ | -------------------------------------------------------------------- |
| `owner`            | yes    | Allowed everything by the gate (A1 step 2); matrix column read-only  |
| `admin`            | yes    | All `platform.*`, all `<module>.settings.update`, all records `.all` |
| `manager`          | no     | Records `.team`; assign; export `.team`; dashboard                   |
| `agent`            | no     | Records `.own`; create; no export                                    |
| `field_technician` | no     | Own bookings and jobs; no finance                                    |
| `accounts`         | no     | Billing and payments `.all`; deals and contacts view `.all`          |

Packs may relabel roles and add role templates (TASK-0005). Rules enforced by
Platform Actions (not policies, so they also bind the Owner):

- System roles cannot be deleted or renamed by key; non-system roles can be
  deleted only when no user holds them.
- Only an Owner may grant or revoke `owner` or change the `admin` role's
  grants. Admins manage non-system roles.
- Nobody can change their own roles (no self-escalation).
- **Last-Owner guard:** removing `owner` from, or deactivating, the last
  active Owner is refused. The check locks the Owner role assignments
  (`lockForUpdate`) so two concurrent requests cannot both pass.

Matrix: permissions grouped by module and resource (rows) x roles (columns);
scoped abilities show a selector `none / own / team / all`. Platform
`Actions\UpdateRolePermissions` stores the selection (A3), audits the diff,
resets spatie's cache and bumps the authorization version.

### Gate order (A1)

```
Gate::before(user or guest, ability, arguments):
  1. modules = first part of the ability, if a registered module  // "leads.lead.create" -> leads
             + ModuleRegistry::moduleOfClass(each argument)        // policy ability on a model
     if any of them is not enabled: return false
     if guest: return null
  2. if user is active Owner: return true
  3. if PermissionRegistry::has(ability): return user->hasPermissionTo(ability)
  4. return null  // policies decide
```

Deactivated users never reach the gate (sign-in blocked; an
`EnsureUserIsActive` middleware logs out existing sessions).

### Record visibility

| Piece                                        | Contract                                                                                                                                                                                                                                                                     |
| -------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Contracts\HasVisibility` (models)           | `visibilityOwnerColumns(): array` (default `['owner_id']`; a module may add, for example, `assigned_to_id`), `visibilityTeamColumn(): ?string` (default `'team_id'`)                                                                                                         |
| Trait `Contracts\Concerns\AppliesVisibility` | Shipped next to the contract, inside Platform's public `Contracts` namespace (DES-0001 public surface, no new namespace). Adds `scopeVisibleTo(Builder $query, User $user, string $permission)` where `$permission` has no scope suffix, for example `'pipelines.deal.view'` |
| `Contracts\RecordVisibility` (service)       | `scopeFor(User, string $permission): ?VisibilityScope` (widest granted, `All` for the Owner, null if none); `allows(User, string $permission, HasVisibility $record): bool`; `visibleTeamIds(User): list<int>`                                                               |

`visibleTo` behaviour:

| Scope  | Query constraint                                                        |
| ------ | ----------------------------------------------------------------------- |
| none   | `whereRaw('1 = 0')`                                                     |
| `own`  | any owner column = user id                                              |
| `team` | any owner column = user id **or** team column in `visibleTeamIds(user)` |
| `all`  | no constraint                                                           |

Policies call `RecordVisibility::allows()` for scoped abilities and
`$user->can('<non-scoped permission>')` plus `allows()` for actions on a
visible record (for example `mark_won` needs `pipelines.deal.mark_won` and
`update` scope on that deal).

**Visible team ids** = the user's teams (archived included) plus all their
descendants. Cached:

| Cache key                                       | Content                     | Invalidation                                                     |
| ----------------------------------------------- | --------------------------- | ---------------------------------------------------------------- |
| `platform:teams:tree:{treeVersion}`             | all `(id, parent_id)` pairs | `treeVersion` is bumped on team create, move or archive          |
| `platform:teams:visible:{treeVersion}:{userId}` | the user's visible ids      | new `treeVersion`, or forgotten on that user's membership change |
| `platform:authz-version`                        | integer                     | bumped on any matrix, role-assignment or team change (A10)       |

All per-request reads are memoised; writes invalidate after commit.

**Frontend:** `auth.permissions` is `Inertia::once(...)` with a custom once
key that includes the authorization version and the user id (A10; use the
custom-key API from the Inertia v3 once-props docs). Buttons and menu items
hide on missing permissions; the server always decides.

### Users and invitations

| Flow                    | Design                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Registration off        | Remove `Features::registration()` from `config/fortify.php`; `/register` returns 404; no register links (A3). `tests/Feature/Auth/RegistrationTest.php` is updated deliberately (PLAN-0001 risk list)                                                                                                                                                                                                                                                        |
| First Owner             | Only `crm:install` creates it (TASK-0005), verified, with role `owner`                                                                                                                                                                                                                                                                                                                                                                                       |
| Invite                  | `platform.user.invite`; Platform `Actions\InviteUser`: rejects existing users and pending invitations for the same email (resend instead); validates roles (A-rules above) and teams; stores the hash of a 40-character random token; queues `InvitationNotification` with `/invitations/{token}`; audited                                                                                                                                                   |
| Resend / revoke         | Resend issues a new token and expiry (old one dies); revoke sets `revoked_at`; both audited                                                                                                                                                                                                                                                                                                                                                                  |
| Accept                  | Guest route `GET/POST /invitations/{token}`, rate limiter `invitations` (30 per minute per IP). Platform `Actions\AcceptInvitation` locks the row, rejects expired, revoked or accepted invitations, creates the user with the invitation email (not editable), name and password (`Password::defaults()`), sets `email_verified_at`, assigns roles, teams and primary team, marks it accepted, signs the user in; audited as `platform.invitation.accepted` |
| Deactivate / reactivate | `platform.user.update`; last-Owner guard; deactivated users are excluded from assignment rules (Leads reads `deactivated_at`)                                                                                                                                                                                                                                                                                                                                |
| 2FA per role            | Not built; REQ-0001 open question. If decided, a role flag checked by a middleware                                                                                                                                                                                                                                                                                                                                                                           |

### Audit log

**Writers:**

| Writer                                                    | Records                                                                                                                                                       |
| --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Trait `Contracts\Concerns\RecordsAudit` on audited models | `created`, `updated`, `deleted`, `restored` with changed attributes only; event `<module-key>.<model>.<verb>`                                                 |
| Platform `Actions\RecordAudit(AuditEntry)`                | Business events with meaning beyond a column change: `pipelines.deal.won`, `platform.role.permissions_changed`, `contacts.contact.merged`, exports, imports   |
| Bulk operations (query-builder updates)                   | Must call `RecordAudit` once with a summary in `context` (count, filter, change), because model events do not fire                                            |
| Fortify event listeners (Platform)                        | `platform.auth.login`, `platform.auth.login_failed`, `platform.auth.logout`, `platform.auth.password_changed`, `platform.auth.two_factor_enabled`/`_disabled` |

All writers run inside the caller's transaction (A8). The `AuditLog` model
refuses `update` and `delete` (throws), and there are no edit or delete
routes.

**Request metadata:** Platform middleware `CaptureRequestContext` puts
`request_id` (UUID), IP, user agent and actor id into hidden `Context`;
queued jobs inherit it, so work started by a user is attributed to that
user with `source = queue`. Webhook processing sets `actor_type =
integration` and the provider as `actor_label` (DES-0004). Customer actions
through signed links (quote acceptance, payment) use `actor_type = customer`.

**Redaction** (the one rule; DES-0004 refers to it):

| What                                                                                                | Stored as                                        |
| --------------------------------------------------------------------------------------------------- | ------------------------------------------------ |
| Attributes in the model's `$hidden` (password, remember token, 2FA secret and codes)                | `"[redacted]"` (change is visible, value is not) |
| Attributes cast `encrypted`, `encrypted:array`, `encrypted:object` or `AsEncrypted...`              | `"[redacted]"`                                   |
| Attribute names matching `password`, `secret`, `token`, `api_key`, `credentials` (case-insensitive) | `"[redacted]"`                                   |
| Strings longer than 1,000 characters                                                                | first 1,000 characters + `"…"`                   |
| Models may add more names through `auditRedact(): array`                                            | `"[redacted]"`                                   |

**Viewer** (`platform.audit.view`, TASK-0026): filters by user, record type
(morph alias), event, date range; newest first with cursor pagination on
`id`; shows actor, subject (link when the record still exists), event, time
in the install timezone and the before/after diff. Read-only.

### Architecture tests (in addition to DES-0001's)

| Test                                                                                                                 | How                                                                                                                                                                                         |
| -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Spatie\Permission` classes are used only in `App\Modules\Platform` and `App\Models\User` (for the `HasRoles` trait) | Pest `arch()->expect('Spatie\Permission')->toOnlyBeUsedIn([...])`                                                                                                                           |
| Spatie write methods are called only in Platform                                                                     | A unit test scans `app/` outside `app/Modules/Platform` for `assignRole(`, `removeRole(`, `syncRoles(`, `givePermissionTo(`, `revokePermissionTo(`, `syncPermissions(` and fails on any hit |
| Audit log rows are never updated                                                                                     | Feature test: updating or deleting an `AuditLog` throws                                                                                                                                     |

## Request / data flow

```mermaid
sequenceDiagram
  participant A as Admin (browser)
  participant C as InvitationController
  participant I as InviteUser
  participant Q as Queue
  participant N as New user
  participant X as AcceptInvitation
  A->>C: POST invite (email, roles, teams)
  C->>I: authorize platform.user.invite, validate
  I->>I: create invitation (token hash), RecordAudit
  I-->>Q: InvitationNotification (after commit)
  Q-->>N: email with /invitations/{token}
  N->>X: POST name + password
  X->>X: lock row, checks, create verified user, roles, teams, RecordAudit
  X-->>N: signed in, redirect to dashboard
```

## Authorization & tenancy

- No tenancy (ADR-0004). Teams are visibility data only: never a global
  scope, never part of cache keys for other modules, never in job context.
- Effective access = module enabled AND permission granted AND record in
  scope (ADR-0009); implemented by A1, the policies and `visibleTo`.
- Every list, search and export uses `visibleTo`; each has a test proving
  that an `own` user cannot see others' records and a `team` user cannot see
  another team's records (ADR-0009, PLAN-0001 #36/#67).

## Performance & scale

- Permission checks: spatie's cached permission map (install cache store;
  Redis from S2), no queries per check.
- `visibleTo`: one `IN (...)` over cached team ids; scoped tables index
  `owner_id` and `team_id` with their sort column (each module's DES).
- Audit: one insert per change inside the transaction; composite indexes end
  with `id` for cursor pagination; JSON columns are never filtered; growth
  and archival notes are in the schema section.
- Teams tree and visible ids: in-memory per request after one cache read.

## Open questions

- None. 2FA per role was decided on 2026-12-26 (see the amendment at the top).

## Amendment 2026-12-14: Delegation limits

**Status:** approved by the user on 2026-12-14 (proposed by
`software-architect` the same day), with the recommended answer to all four
"Decisions for the user". These rules replace the "Roles" rules named in the
note under the title. Until they are implemented, the roles and users admin
screens (TASK-0023/0024) must not let anyone delegate
`platform.user.update` or `platform.role.update` (REV-0006 verdict).

**Why.** [REV-0006](../reviews/REV-0006-task-0017-permissions-registry.md)
finding 1: the code follows the "Roles" rules above, and those rules let a
non-Owner escalate once an Admin delegates the user or role permissions.
(a) A holder of `platform.user.update` gave the Admin role to an
accomplice, who then held `platform.role.update`. (b) A holder of
`platform.role.update` added a permission they lacked to a role they hold.
The rules below close these paths and the others listed under "Paths
closed".

### Terms

| Term                         | Meaning                                                                                                                                                                                                                  |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Active Owner                 | Holds `owner` and `deactivated_at` is null, read fresh from the database (D8)                                                                                                                                            |
| Access-management permission | A declaration flagged `managesAccess`. Phase 1: `platform.user.update`, `platform.user.invite`, `platform.role.update`, `platform.team.update`. They decide who holds what and who sees which team's records             |
| Privileged role              | `owner`, `admin` (the system roles), or any role that grants an access-management permission                                                                                                                             |
| Access Action                | A Platform Action that changes roles, grants, role assignments, invitations or a user's active state: `CreateRole`, `UpdateRole`, `DeleteRole`, `UpdateRolePermissions`, `UpdateUserRoles`, and TASK-0020's user Actions |
| Actor's grants               | The union of the permissions of every role the actor holds, read fresh from the database. Module state is ignored (grants are data). An active Owner holds everything                                                    |
| Within the actor's grants    | Every unscoped permission (and every undeclared stored name) is in the actor's grants by name; every scoped permission is held by the actor at the same or a wider scope (`own` < `team` < `all`)                        |

### Rules

These bind every access Action. "Owner" means an active Owner. In the
second column is the sentence the admin UI shows as help.

| #   | Rule (for the admin)                                      | Precise rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| --- | --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| D1  | A deactivated account changes nothing.                    | Every access Action refuses an actor whose `deactivated_at` is set, Owners included. (Sign-in blocking and `EnsureUserIsActive`, TASK-0020, stay the first line; D1 also covers a live session and queued work, REV-0006 finding 5.)                                                                                                                                                                                                                                                                                           |
| D2  | Only the Owner decides who manages access.                | Only an Owner may: assign or remove a privileged role (in `UpdateUserRoles` or an invitation); change the grants, label or description of a privileged role, or delete one; grant or remove an access-management permission on any role; manage a user who holds a privileged role (roles, teams, primary team, deactivate, reactivate).                                                                                                                                                                                       |
| D3  | You can only hand out what you hold yourself.             | A non-Owner may only: assign or remove roles that are within their grants; change, relabel or delete a role whose grants, before and after the change, are within their grants; manage a user whose roles, before and after, are within their grants; send, resend or revoke an invitation whose roles are within their grants.                                                                                                                                                                                                |
| D4  | You can't change your own access.                         | Nobody changes their own roles or deactivates themselves (Owners included; existing rule). A non-Owner also does not change their own teams or primary team, and does not change, relabel or delete a role they hold. The Owner is exempt from the last two because they already hold everything and see every record.                                                                                                                                                                                                         |
| D5  | A role keeps its key; labels are unique.                  | A role's key (`roles.name`) never changes after creation, for every role (was: system roles only). No two roles share a label, compared case-insensitively (`lower(label)`, portable to SQLite and MySQL).                                                                                                                                                                                                                                                                                                                     |
| D6  | An invitation is only as good as its inviter.             | `InviteUser`, `ResendInvitation` and `RevokeInvitation` apply D1-D3 to the invitation's roles with the actor. Resend makes the resender the inviter (`invited_by`; the audit entry keeps the previous one). `AcceptInvitation` re-checks, inside the lock, that the inviter is still active, still holds `platform.user.invite`, and could still assign every role (D2, D3 with the inviter's grants and the roles' grants as they are now). If not, acceptance is refused and nothing is written; an allowed user can resend. |
| D7  | Installs, upgrades and packs are trusted; people are not. | A `null` actor is trusted system code: `crm:install`, `crm:upgrade`, `SyncPermissions`, pack seeders, and `AcceptInvitation` after its D6 check. D1-D4 are skipped for it; D5 still applies. A `null` actor while a user is signed in (`auth()->check()`) is a programming error (`LogicException`). A declaration flagged `managesAccess` must be unscoped and may name only `admin` as a default role; a pack's role templates may not grant an access-management permission.                                                |
| D8  | Access changes happen one at a time, on current data.     | Every access Action opens its transaction with the **authorization lock** (`SELECT id FROM roles WHERE name = 'owner' AND guard_name = ? FOR UPDATE`) as the transaction's first statement, then reads the actor, the actor's grants, the roles and the target user from the database (never from spatie's cached map or loaded relations), re-checks that the actor holds the Action's own permission, decides, and writes. Nested Actions reuse the outer lock.                                                              |

Unchanged and still enforced: the Owner column of the matrix is read-only;
system roles cannot be deleted; a role held by a user cannot be deleted;
the last-Owner guard. D2 replaces the separate "only an Owner may grant or
revoke `owner` or change `admin`" checks (both roles are privileged).

**What an Admin can still do:** create roles; set their grants within the
Admin's own grants, except access-management permissions; relabel and
delete such roles; assign and remove them for users who hold no
privileged role and whose roles are within the Admin's grants; deactivate,
reactivate and change the teams of those users; invite people with such
roles; everything else the Admin role holds (settings, modules, the team
tree, audit log, records). **What only the Owner can do:** make or unmake
Owners and Admins; manage the accounts of Owners, Admins and other
privileged-role holders; change the Admin role or any privileged role;
create an "HR"-style role that manages users, roles, invitations or teams.
If the Owner narrows the Admin role (for example removes billing), the
Admin can no longer hand out those permissions or assign roles that carry
them.

### Paths closed

| Path                                                                                                  | Closed by                                                                                                                                                                                    |
| ----------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Give an accomplice `admin` or `owner` (REV-0006 probe a)                                              | D2                                                                                                                                                                                           |
| Give an accomplice a role carrying permissions the actor lacks, or a wider scope                      | D3                                                                                                                                                                                           |
| Create a role with permissions the actor lacks, then assign it                                        | D3 at the matrix save; D3 again at assignment                                                                                                                                                |
| Give an accomplice user, role, invitation or team management so they act on the actor's behalf        | D2: access-management permissions and the roles carrying them are Owner-only                                                                                                                 |
| Chains through two or more accomplices                                                                | Only Owner-chosen users hold access management (D2), each is capped by their own grants (D3), so a group never exceeds the union of its members' grants and never gains a new access manager |
| Widen a role the actor holds (REV-0006 probe b)                                                       | D4; also D2 (the role carries `platform.role.update`, so it is privileged) and D3                                                                                                            |
| Widen a role an accomplice holds                                                                      | D3: only permissions the actor already holds; the accomplice gains nothing beyond the actor                                                                                                  |
| Reactivate a deactivated Owner or Admin accomplice                                                    | D2 (target holds a privileged role); D3                                                                                                                                                      |
| Deactivate the other Owners or Admins to take over                                                    | D2; last-Owner guard                                                                                                                                                                         |
| Change the actor's own teams to widen `team` scope                                                    | D4; `platform.team.update` is Owner-delegated (D2)                                                                                                                                           |
| Delete or rename roles so a key now means a bigger role (invitations and packs store keys)            | D5 (keys never change); D6 acceptance re-check; D2/D3 on delete                                                                                                                              |
| Relabel a role to look like another ("Admin") and have the Owner assign it                            | D5 unique labels; D2/D3 decide which roles the actor may relabel; the UI badges system and privileged roles                                                                                  |
| Invite a second account (or an accomplice) with more power or as Admin                                | D6 with D2/D3                                                                                                                                                                                |
| Invitation accepted after the inviter lost power, was deactivated, or the role gained permissions     | D6 acceptance re-check                                                                                                                                                                       |
| Two requests each pass a check on old data (Owner revokes while the actor grants); stale spatie cache | D8: one lock serialises access changes; fresh reads; the Action's permission is re-checked fresh                                                                                             |
| A deactivated user with a live session or a queued job acting for them                                | D1                                                                                                                                                                                           |
| Code passes `null` as actor from a controller and skips every rule                                    | D7 tripwire                                                                                                                                                                                  |
| An upgrade or pack hands access management to a non-admin template                                    | D7: registry and pack validation                                                                                                                                                             |
| Direct user permissions                                                                               | Unchanged: not used; spatie writes only inside Platform (architecture test)                                                                                                                  |

**Accepted, by design:** anyone may share what they hold with others they
can manage (audited); a holder of `platform.team.update` can move teams and
so widen their own `team` scope, which is why only the Owner grants it.

### Enforcement

New Platform class `Policies\AccessRules` (next to `PermissionGate`; no new
folder) and readonly `Data\HeldGrants`. Indicative API:

```php
final class AccessRules
{
    /** D8: lock the `owner` role row; LogicException outside a transaction. Re-entrant. */
    public function lock(): void;

    /**
     * D7 tripwire, D1, and a fresh re-check of $permission. Null for system work.
     *
     * @throws AuthorizationException
     */
    public function actor(?User $actor, string $permission): ?HeldGrants;

    /** D2 and D3 on roles being added or removed (also invitation roles). @param iterable<Role> $roles */
    public function ensureCanAssign(HeldGrants $actor, iterable $roles): void;

    /** D4 (self), D2 and D3 on the target's current roles. */
    public function ensureCanManageUser(HeldGrants $actor, User $target): void;

    /** D4 (held role), D2 and D3 on the role's current grants. */
    public function ensureCanManageRole(HeldGrants $actor, Role $role): void;

    /** D2 on access-management names, D3 on the rest. @param list<string> $permissionNames */
    public function ensureCanGrant(HeldGrants $actor, array $permissionNames): void;

    // Read-only helpers for the admin UI (no lock, advisory only):
    // canManageUser(), canManageRole(), assignableRoles(), changeableRows()
}
```

`HeldGrants` holds the actor id, whether they are an active Owner, their role
ids and permission names (one query: `model_has_roles` joined to
`role_has_permissions` and `permissions` for `model_type = 'platform.user'`),
and `covers(string $permissionName): bool` (Owner: always; scoped names via
`PermissionRegistry::definitionOf()` and `VisibilityScope::isWiderThan()`).
Role grants and privileged status are read fresh the same way. Refusals are
also logged at `warning` (actor id, Action, rule), because the audit row
rolls back with the transaction.

**Order inside every access Action:**

1. Existing input checks that need no data (Owner column read-only, system
   role not deletable, own roles, D5 key unchanged).
2. `DB::transaction`: `lock()` first, then `actor()` (D7, D1, permission).
3. Resolve roles and the target inside the lock (move `rolesNamed()` in).
4. `ensureCanManageUser` / `ensureCanManageRole`, then `ensureCanAssign` /
   `ensureCanGrant` on the computed change.
5. Existing guards (last-Owner, held-role delete), write, audit, refresh.

**Concurrency.** The lock row always exists after install. On MySQL 8 the
locking read waits for any other access Action to commit; because it is the
transaction's first statement, the plain reads that follow take their
snapshot after it and see the latest committed grants. All access Actions
take the lock before any other lock (the role row in `DeleteRole`, the
Owner assignments in the last-Owner guard), so there is one lock order and
no deadlock between them. Access changes are rare admin work, so
serialising them costs nothing noticeable. On SQLite (development)
`FOR UPDATE` is not emitted; SQLite has one writer, and a stale read fails
the write with a busy error rather than writing. `SyncPermissions` and
packs need no lock: they run during `crm:install`/`crm:upgrade` and only add
defaults chosen in code.

### Errors the user sees

The admin screens offer only what the server allows (helpers above), so
these appear only on a stale page or in a race. `AuthorizationException`
becomes a 403 (the app's 403 page; TASK-0021 may turn admin 403s into a
toast and a redirect back). `ValidationException` (422) shows under the
field in the form. Roles are named by label; permissions by registry label,
with the scope for scoped ones ("View deals (all)").

| Rule                | Exception, field              | Message                                                                                                                                              |
| ------------------- | ----------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| D1                  | 403                           | Your account is deactivated.                                                                                                                         |
| D8 permission check | 403                           | You do not have permission to do this.                                                                                                               |
| D2, role chosen     | 403                           | Only an Owner may assign or remove the :role role.                                                                                                   |
| D2, user            | 403                           | Only an Owner may manage :user, who holds the :role role.                                                                                            |
| D2, role changed    | 403                           | Only an Owner may change the :role role.                                                                                                             |
| D2, matrix row      | 403                           | Only an Owner may grant or remove ":permission".                                                                                                     |
| D3, roles chosen    | 422, `roles`                  | You can only assign roles whose permissions you hold yourself. Not allowed: :roles.                                                                  |
| D3, matrix rows     | 422, `permissions`            | You can only grant permissions you hold yourself, at the same or a narrower scope. Not allowed: :permissions.                                        |
| D3, user            | 403                           | You can only manage users whose roles are within your own permissions.                                                                               |
| D3, role            | 403                           | You can only change roles whose permissions you hold yourself.                                                                                       |
| D4                  | 403                           | You cannot change your own roles. / You cannot deactivate your own account. / You cannot change your own teams. / You cannot change a role you hold. |
| D5                  | 422, `name` / `label`         | The key of a role cannot be changed. / Another role already uses this label.                                                                         |
| D6, acceptance      | 422, `token`                  | This invitation can no longer be accepted. Ask for a new one.                                                                                        |
| D7                  | `LogicException` (500, a bug) | Pass the signed-in user as the actor.                                                                                                                |

### Code changes (backend-developer)

All in `app/Modules/Platform/`:

| File                                                    | Change                                                                                                                                                                                                                  |
| ------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Data/PermissionDefinition.php`                         | New last constructor parameter `public bool $managesAccess = false`                                                                                                                                                     |
| `Contracts/PermissionRegistry.php`                      | `assertValid()`: a `managesAccess` declaration must be unscoped and its `defaultRoles` may contain only `admin` (`InvalidArgumentException`); new `accessManagementNames(): list<string>`                               |
| `Providers/PlatformServiceProvider.php`                 | `platformPermissions()`: `managesAccess: true` on `platform.user.update`, `platform.user.invite`, `platform.role.update`, `platform.team.update`                                                                        |
| `Policies/AccessRules.php`, `Data/HeldGrants.php` (new) | As in "Enforcement"                                                                                                                                                                                                     |
| `Actions/UpdateUserRoles.php`                           | Lock, `actor(..., 'platform.user.update')`, `rolesNamed()` inside the lock, `ensureCanManageUser`, `ensureCanAssign` on added roles; the Owner-role check at lines 58-63 becomes part of D2; last-Owner guard unchanged |
| `Actions/UpdateRolePermissions.php`                     | Lock, `actor(..., 'platform.role.update')`, `ensureCanManageRole`, then `ensureCanGrant` on the names granted and revoked; the Admin check at lines 55-57 becomes part of D2; the Owner column rule unchanged           |
| `Actions/CreateRole.php`                                | Lock, `actor(..., 'platform.role.update')`, D5 label rule                                                                                                                                                               |
| `Actions/UpdateRole.php`                                | Lock, `actor()`, `ensureCanManageRole`; the key check (line 46) applies to every role, not only system roles; D5 label rule; the system-role Owner check becomes part of D2                                             |
| `Actions/DeleteRole.php`                                | Lock (before the existing role-row lock), `actor()`, `ensureCanManageRole`                                                                                                                                              |
| `Contracts/Concerns/RoleValidationRules.php`            | Label distinct, case-insensitive, ignoring the role's own id                                                                                                                                                            |
| `Enums/DefaultRole.php`, `Policies/PermissionGate.php`  | No behaviour change. The gate keeps `DefaultRole::isActiveOwner()` per request; access Actions use `AccessRules` (docblock note only)                                                                                   |

Knock-on for tasks not built yet (the owners apply them; no task file is
changed by this amendment):

| Task                     | Must do                                                                                                                                                                                                 |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| TASK-0020 users, invites | `InviteUser`, `ResendInvitation`, `RevokeInvitation` (D1-D3, D6, D8; resend sets `invited_by`); `AcceptInvitation` (D6 under the lock); deactivate, reactivate, user teams and primary team (D1-D4, D8) |
| TASK-0019 teams          | Team membership Actions refuse a non-Owner changing their own memberships or primary team (D4)                                                                                                          |
| TASK-0023/0024 admin UI  | Show only assignable roles, manageable users and roles, changeable matrix rows (read-only helpers); badge system and privileged roles; show the messages above                                          |
| TASK-0027 packs          | The `roles` section seeder rejects templates that grant an access-management permission (D7); key and label rules (D5) apply                                                                            |

### Tests that must prove each rule

Feature tests in `tests/Feature/Modules/Platform/` unless noted. Every
refusal asserts that nothing changed and no audit row was written.

| Rule | Tests                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| ---- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| D1   | Dataset over the five role Actions: a deactivated Admin is refused (403); a deactivated Owner is refused too                                                                                                                                                                                                                                                                                                                                                                                                                              |
| D2   | `UpdateUserRolesTest`: a non-Owner (Admin; custom role with `platform.user.update`) cannot assign or remove `admin`, `owner` or a role carrying an access-management permission; cannot change the roles of a user holding one; an Owner can. `UpdateRolePermissionsTest`: a non-Owner cannot grant or remove any of the four access-management permissions (dataset), cannot change `admin` or a privileged custom role; an Owner can. `UpdateRoleTest`, `DeleteRoleTest`: a non-Owner cannot relabel or delete a privileged custom role |
| D3   | `UpdateRolePermissionsTest`: refused when granting a permission the actor lacks (422, listed), when widening a scope past the actor's (`.team` holder sets `.all`), when the role already holds a permission the actor lacks (403); allowed to set a narrower scope (`.all` holder sets `.team`). `UpdateUserRolesTest`: refused when assigning or removing a role beyond the actor's grants, and when the target holds such a role; allowed within. `UpdateRoleTest`, `DeleteRoleTest`: refused for a role beyond the actor's grants     |
| D4   | `UpdateRolePermissionsTest`: a non-Owner cannot change a role they hold, even adding a permission they hold (REV-0006 probe b). `UpdateRoleTest`: cannot relabel a role they hold. An Owner who also holds `admin` can change `admin`. Existing own-roles test stays                                                                                                                                                                                                                                                                      |
| D5   | `UpdateRoleTest`: changing a non-system role's key is refused (the first test changes only label and description); `CreateRoleTest`, `UpdateRoleTest`: a label used by another role in different case is refused                                                                                                                                                                                                                                                                                                                          |
| D7   | Unit `PermissionRegistryTest`: a `managesAccess` declaration that is scoped or defaults to a role other than `admin` is rejected. Dataset over the role Actions: a `null` actor while a user is signed in throws `LogicException`; existing `null`-actor tests keep passing                                                                                                                                                                                                                                                               |
| D8   | Dataset over the role Actions: the Action calls `AccessRules::lock()` before deciding (spy). Fresh reads: revoke a permission from the actor's role directly in the database without clearing spatie's cache, then the actor is refused both the Action (permission re-check) and granting that permission. MySQL 8 two-session probe by QA when MySQL is available (with REV-0006 finding 3)                                                                                                                                             |
| All  | New `EscalationPathsTest.php`: the REV-0006 probes (a) and (b), and a chain (Owner gives D a custom role with user and role management; D creates a role with a permission D lacks, fails; D assigns a role within D's grants to A; A then cannot assign or edit anything; D cannot make A an Admin)                                                                                                                                                                                                                                      |
| D6   | With TASK-0020: invite with a role beyond the inviter (422) or a privileged role (403); resend and revoke apply the same; resend sets `invited_by`; acceptance refused after the inviter is deactivated, loses a needed permission or the role gains one; an Owner's invitation to Admin is accepted                                                                                                                                                                                                                                      |

### Decisions for the user

**Decided 2026-12-14 by the user:** the recommended answer to all four
(1 yes, 2 all four permissions, 3 yes, 4 yes).

1. **Admins no longer make Admins** or manage other Admins' accounts; only
   the Owner does. Recommended: yes (one root of trust; Admins cannot lock
   each other out).
2. **Only the Owner hands out access management** (all four permissions),
   so an Admin cannot create an "HR" role. Alternative: Owner-only for
   `platform.team.update` alone, D3 for the other three. Recommended: all
   four; simpler to explain and a second wall if a D3 check has a bug.
3. **Role keys never change**, for custom roles too (labels still do).
   Recommended: yes; it also removes half of REV-0006 finding 4.
4. **Resend makes the resender the inviter.** Recommended: yes.

### Open questions (amendment)

- An install with a single Owner who is unavailable has nobody who can
  manage Admins. Owner recovery is an operator task on the server (a console
  command run with a `null` actor); worth a small task before the first
  release. Not designed here.
- Future settings that affect sign-in or account recovery (mail transport,
  SSO, 2FA policy) must be Owner-only or carry their own access-management
  permission. Phase 1 has none (mail transport stays in `.env`).

## Amendment 2026-12-17: Who changes a user's teams

**Status:** approved by the user on 2026-12-17 (proposed by
`software-architect` the same day to resolve
[REV-0008](../reviews/REV-0008-task-0019-teams-record-visibility.md)
finding 2). It needed approval because it changes which permission allows
an action. TASK-0020 and TASK-0024 change memberships only through
`UpdateUserTeams`. The text above is unchanged; where they differ, this
section wins.

**Decided 2026-12-17 by the user** (relayed by the main session): the
recommended option. `platform.user.update` ("Manage users") governs a
user's memberships, managed teams and primary team, and
`platform.team.update` covers the team tree only.

**Problem.** `UpdateUserTeams` requires `platform.team.update` ("Create,
move and archive teams and change memberships"). But
`platform.user.update` is labelled "Change users' roles and teams", and
this design lists it as "(roles, teams, deactivate)". A holder of only
`platform.user.update` is refused. Both permissions are
access-management permissions that only the Owner hands out (D2), so
neither choice lets anyone escalate. The problem is that two permissions
claim the same action.

**Decision: `platform.user.update` governs memberships.**

| Option                                                                        | Verdict                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| ----------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **`platform.user.update`** for a user's teams, managed teams and primary team | **Chosen.** Matches this design's approved text and the permission's label. Teams are part of a user's access, like roles: they decide which records the user sees. `UpdateUserTeams` already applies the user-management checks (D2 and D3 on the target's roles, D4 for the actor's own teams). Invitations already set teams with `platform.user.invite`, not `platform.team.update`, so a user's teams are managed by user permissions from invitation to edit |
| `platform.team.update` (the code today)                                       | Rejected: an admin with "Manage users" but not "Manage teams" could change a user's roles but not their teams. It would also mean rewriting the approved label and this design's text                                                                                                                                                                                                                                                                              |
| Both permissions                                                              | Rejected: stricter on paper, but harder to explain, and gives no extra protection because both are Owner-only                                                                                                                                                                                                                                                                                                                                                      |

**Who notices.** Nobody with the default roles: the Owner holds
everything, and the Admin role holds both permissions. Only custom roles
are affected: a role with "Manage teams" alone can no longer change
memberships, and a role with "Manage users" alone now can. Only the Owner
can create either role (D2).

**Resulting rules:**

| Permission             | Governs                                                                          | Description shown in the matrix                                                 |
| ---------------------- | -------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| `platform.user.update` | A user's roles, teams, managed teams and primary team; deactivate and reactivate | Unchanged: "Change users' roles and teams, and deactivate or reactivate users." |
| `platform.team.update` | The team tree: create, rename, move and archive teams                            | "Create, rename, move and archive teams." (drops "and change memberships")      |
| `platform.team.view`   | See the tree and each team's members                                             | Unchanged                                                                       |

- **One membership path.** After a user is created, only
  `UpdateUserTeams` writes `team_user` and `users.primary_team_id`.
  `AcceptInvitation` and `crm:install` call it with a `null` actor (D7).
  The users admin page edits teams on the user's form. The team page lists
  members (`platform.team.view`). If it offers add or remove member, those
  controls call `UpdateUserTeams` for that user, and only holders of
  `platform.user.update` who can manage that user see them.
- In "Paths closed", the row "Change the actor's own teams to widen `team`
  scope" now rests on D4 and on `platform.user.update` being Owner-only
  (D2). The note under "Accepted, by design" still holds: a holder of
  `platform.team.update` can move teams, and so widen their own `team`
  scope, which is why only the Owner grants it.
- In "Knock-on for tasks not built yet", the TASK-0019 row's D4 rule now
  applies under `platform.user.update`.

**Code changes** (`backend-developer`, with `tester` for
the tests). The project manager schedules this as the REV-0008 finding 2
follow-up, before TASK-0020 builds the user Actions:

| File                                                                            | Change                                                                                                                                                                                  |
| ------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app/Modules/Platform/Actions/UpdateUserTeams.php`                              | `actor($actor, 'platform.user.update', ...)` instead of `platform.team.update`; docblock                                                                                                |
| `app/Modules/Platform/Providers/PlatformServiceProvider.php`                    | `platform.team.update` description: "Create, rename, move and archive teams." Labels come from code, so no migration or sync is needed                                                  |
| `tests/Feature/Modules/Platform/UpdateUserTeamsTest.php`, `AccessRulesTest.php` | Actor fixtures use `platform.user.update`. The test that refuses a holder of only `platform.user.update` flips to allowed; add one that refuses a holder of only `platform.team.update` |
| TASK-0020 (when built)                                                          | User editing and invitation acceptance call `UpdateUserTeams`; no second membership Action                                                                                              |
| TASK-0024 (when built)                                                          | Membership controls depend on `platform.user.update` and on the target being manageable; tree controls depend on `platform.team.update`                                                 |

## Amendment 2026-12-17: Member version in the visible-teams cache

**Status:** decided by `software-architect` on 2026-12-17 to resolve
[REV-0008](../reviews/REV-0008-task-0019-teams-record-visibility.md)
finding 1 (Major). The fix is already in
`app/Modules/Platform/Queries/TeamTree.php`. No product behaviour changes
against this design: it makes the approved promise reliable ("changes on
the next request", REQ-0001 #64). This replaces the "Visible team ids"
cache table under "Record visibility". The text above is unchanged.

**Problem.** Forgetting `platform:teams:visible:{treeVersion}:{userId}`
after commit does not stop a racing reader. Say a request reads
`team_user` before the commit and stores its result after the entry was
forgotten. The old ids then come back under the current key and last
until the 24-hour TTL. QA reproduced this: a user removed from every team
still reached the old team.

**Decision.** Use the same pattern as the tree: version the key, never
forget it. Each user gets a member version, a random ULID. Readers read
both versions **before** they read the database, and changes **replace** a
version after commit. A reader that raced a change can then only write
under the old versions, where nothing reads it again. Random strings
rather than counters mean an evicted version key cannot bring back an older
entry.

| Cache key                                                       | Content                          | Invalidation                                                          |
| --------------------------------------------------------------- | -------------------------------- | --------------------------------------------------------------------- |
| `platform:teams:tree-version`                                   | the tree version (ULID)          | replaced after commit on team create, move or archive                 |
| `platform:teams:member-version:{userId}`                        | the user's member version (ULID) | replaced after commit when that user's memberships change             |
| `platform:teams:tree:{treeVersion}`                             | all `(id, parent_id)` pairs      | a new tree version                                                    |
| `platform:teams:visible:{treeVersion}:{memberVersion}:{userId}` | the user's visible ids           | a new tree version or a new member version                            |
| `platform:authz-version`                                        | integer                          | unchanged: bumped on any matrix, role-assignment or team change (A10) |

Version keys never expire. Entries expire after a day, so the keys of old
versions do not pile up. Reads stay memoised per request and per queued
job. The cache store must be shared by all web and worker processes (the
`database` store at S1, Redis when an install adds it, ADR-0004), as it
already must for the tree version.

**Code and test follow-ups.** Code: none beyond the fix in `TeamTree.php`.
The review asked for a test that interleaves a reader with a membership
change, like QA's probe (`tester`, as part of the REV-0008 finding 1 fix).
QA confirms it when closing the finding.

## Amendment 2026-12-21: Who may be invited where

Approved by the user 2026-12-21, built with
[TASK-0024](../tasks/TASK-0024-users-teams-admin-ui.md).

- **A role is required.** `InviteUser` and its Form Request refuse an
  invitation without a role ("Choose at least one role."). Someone without a
  role can sign in but do nothing.
- **D9: you can only invite into your own teams.** A non-Owner may invite
  people only into teams they are a member of, or sub-teams of those: the
  teams whose records they can see themselves. Otherwise an invitation could
  open records the inviter cannot see. An Owner may invite into any team. A
  non-Owner in no team can still invite people without a team.
- **Where it is checked.** `AccessRules::ensureCanInviteIntoTeams()` in
  `InviteUser`, `ResendInvitation` (for the person resending) and
  `AcceptInvitation` (for the inviter, as in D6), on fresh reads inside the
  authorization lock. Revoking does not check teams. A refusal is a 422 on
  `teams`: "You can only invite people into your own teams. Not allowed:
  :teams."
- **Open invitations.** One sent before this rule with a team outside the
  inviter's own is refused on acceptance until an Owner, or a member of that
  team, resends it. One without a role can still be accepted until it
  expires, but not resent: revoke it and invite the person again.

### D9 also covers adding and moving

Approved by the user 2026-12-21 after
[REV-0020](../reviews/REV-0020-task-0024-users-teams-admin-ui.md) showed two
ways around the invitation limit. "Own teams" means the same as above, and an
Owner is not limited.

- **Adding an existing person.** `UpdateUserTeams` lets a non-Owner add
  someone only to their own teams (`AccessRules::ensureCanAddToTeams()`, on
  the newly joined teams). A refusal is a 422 on `teams`: "You can only add
  people to your own teams. Not allowed: :teams."
- **Moving a team.** `MoveTeam` lets a non-Owner move only their own teams
  (`AccessRules::ensureCanMoveTeam()`). A refusal is a 422 on `team`: "You
  can only move your own teams and the teams under them." This replaces the
  note under "Accepted, by design" and its repeat in the amendment about
  `platform.user.update`: a holder of `platform.team.update` can no longer
  widen their own `team` scope by moving teams.
- **Not limited, because it opens no records the actor cannot see:** keeping
  or ending a membership in another team, choosing the primary team or
  managers among teams the person is already in, where one's own team is
  moved to, and creating, renaming or archiving teams.
- **What follows.** Someone who is in no team can add nobody to a team and
  move no team, even one they just created. An Owner puts them in the right
  team first; for an Admin of the whole company that is the top team.

## Amendment 2026-12-26: Erasing personal data

Approved by the user on 2026-12-26 with
[DES-0013](DES-0013-erase-personal-data.md).

- **Audit log.** When the personal data of a contact is erased,
  `Platform\Actions\ScrubAuditEntries` empties `subject_label`, `diff` and
  `context` of the entries about the erased records, and `ip_address` and
  `user_agent` of entries made by a customer. Event, time and staff member stay.
  Nothing else changes an entry, and none is deleted. A database user without
  `UPDATE` on `audit_logs` gets it for these five columns only.
- **Permission.** `contacts.contact.erase` has no scope and is given to Admin by
  default. The user must also be able to see the contact, and confirms the
  password.
