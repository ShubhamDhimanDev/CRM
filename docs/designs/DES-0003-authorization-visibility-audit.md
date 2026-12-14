---
id: DES-0003
title: Authorization, teams, record visibility, invitations and the audit log
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-10
updated: 2026-12-14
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
    ]
amended_by: [TASK-0016]
superseded_by:
tags: [authorization, permissions, roles, teams, visibility, invitations, audit]
---

# DES-0003: Authorization, teams, record visibility, invitations and the audit log

> **Amended 2026-12-14 by [TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md)
> (details in
> [DES-0002, amendment 2026-12-14](DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering)):**
> the Platform permissions gain `platform.commerce_settings.update` (tax,
> payment terms and bank details, numbering), granted by default to
> `admin` and `accounts`.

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
Gate::before(user, ability, arguments):
  1. module = PermissionRegistry::moduleOf(ability)          // "leads.lead.create" -> leads
          ?? ModuleRegistry::moduleOfClass(arguments[0])      // policy ability on a model
     if module and not ModuleRegistry::isEnabled(module): return false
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
| Accept                  | Guest route `GET/POST /invitations/{token}`, rate limiter `invitations` (10 per minute per IP). Platform `Actions\AcceptInvitation` locks the row, rejects expired, revoked or accepted invitations, creates the user with the invitation email (not editable), name and password (`Password::defaults()`), sets `email_verified_at`, assigns roles, teams and primary team, marks it accepted, signs the user in; audited as `platform.invitation.accepted` |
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

- 2FA enforcement per role (REQ-0001 open question) - design hook noted,
  nothing built until the client decides.
