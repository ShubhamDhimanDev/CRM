---
id: ADR-0008
title: Release versioning and support policy
type: decision
status: accepted
owner: software-architect
deciders: [user, software-architect]
created: 2026-12-10
updated: 2026-12-10
related: [ADR-0002, ADR-0004, ADR-0006, ADR-0007]
superseded_by:
tags: [release, versioning, upgrades, support, process]
---

# ADR-0008: Release versioning and support policy

## Context

Every brand runs its own install of the same core
([ADR-0004](ADR-0004-single-brand-install-deployment.md)), possibly with a
pack and client extensions
([ADR-0006](ADR-0006-customisation-and-extensibility.md)). Installs are
upgraded manually and will not all run the same version. On 2026-12-10 the
user decided: **major versions 1, 2, 3, ...; support the current major plus
the two previous majors.** Example: 5.x stays supported until 8.x is
released; when 8.x ships, 5.x is dropped. Packs and extensions declare
compatible core majors.

## Options considered

1. **Semantic versioning, N and N-2 support, one-major-at-a-time upgrades**
   (chosen).
2. **Semantic versioning, N and N-2 support, installs may skip majors.**
    - Cons: every release would have to carry all upgrade steps and
      compatibility shims from three majors back, and every skip combination
      would need testing.
3. **Calendar versioning, latest only.** Ruled out by the user's support
   window.

## Decision

**Accepted by the user on 2026-12-10.**

### 1. Version numbers

Core releases use semantic versioning `MAJOR.MINOR.PATCH`:

| Part      | Contains                                                                                                                                                                                                               |
| --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **MAJOR** | Breaking changes: removal or change of an extension point, event payload, public Action/contract or setting; PHP, Laravel or MySQL minimum raised; schema changes needing manual steps; removal of deprecated features |
| **MINOR** | New features, new modules, additive migrations, new settings with defaults, deprecations (with a replacement)                                                                                                          |
| **PATCH** | Bug and security fixes only; no new settings, no breaking migrations                                                                                                                                                   |

Something deprecated in major N may be removed no earlier than major N+1.

### 2. Support window: N, N-1, N-2

| Major         | Security fixes | Bug fixes                              | New features | Upgrade path to N             |
| ------------- | -------------- | -------------------------------------- | ------------ | ----------------------------- |
| N (current)   | yes            | yes                                    | yes          | -                             |
| N-1           | yes            | yes (significant bugs)                 | no           | yes                           |
| N-2           | yes            | critical bugs only (data loss, outage) | no           | yes                           |
| N-3 and older | no             | no                                     | no           | none (best effort, paid work) |

- When major N+1 ships, N-2 becomes unsupported. Example: when 8.0.0 ships,
  5.x is dropped; 6.x and 7.x stay supported.
- Fixes land in the current major first and are back-ported as patch
  releases to supported older majors where they apply.
- Recommended cadence: at most one or two majors per year, so a supported
  install has at least 18 months before it must upgrade.

### 3. Branches and tags

This extends [ADR-0002](ADR-0002-dev-main-branching-workflow.md):

- The current major is released from `main`: the user merges `dev` into
  `main` and tags `vX.Y.Z` on `main`.
- When a new major ships, a support branch `support/<N>.x` is cut from the
  last tag of the previous major. Back-ported fixes go to that branch and
  are tagged there (`v6.4.3`). Agents prepare back-ports on short-lived
  branches; only the user merges and tags.
- Installs always run a tag, never a branch.
- The version is also stored in the core (for example `config/crm.php`
  `version`), bumped in the release commit; a CI check that the tag and the
  stored version match is a devops follow-up.

### 4. Upgrade path rules

- **Within a major:** an install may jump from any minor/patch to any later
  minor/patch of the same major in one step.
- **Across majors: one major at a time, no skipping.** An install first
  upgrades to the latest release of its current major, then to the next
  major (5.latest -> 6.x -> 7.x). An N-2 install reaches N in two hops.
- Reason: each major may remove deprecated code, upgrade steps and
  compatibility shims of the previous major, and may squash old migrations.
  Keeping every path from N-2 directly to N would multiply test and support
  cost.

### 5. Compatibility declarations

- **Extensions** declare `extra.crm.core-majors` in their `composer.json`
  (for example `[6, 7]`) ([ADR-0006](ADR-0006-customisation-and-extensibility.md)).
- **Packs** live in the core and declare `core-majors` in their manifest; a
  core release only ships packs that support its major. The field exists so
  that packs can later be distributed separately without a format change.
- Majors are integers, so the check needs no version-constraint library.

### 6. What `crm:upgrade` checks

Before running anything, `crm:upgrade`
([ADR-0004](ADR-0004-single-brand-install-deployment.md)):

1. reads the installed version (stored in the database) and the target
   version (in the code);
2. refuses a downgrade, and refuses a jump of more than one major or a major
   jump from a release that is not the latest of its major;
3. refuses if any installed extension or the applied pack does not list the
   target major in `core-majors`;
4. then runs migrations and the pending versioned upgrade steps, and records
   the new installed version.

A failed check stops the upgrade before migrations run, with a message naming
the blocking extension, pack or version.

### 7. Changelog and upgrade notes

Kept in `docs/guides/` (type GUIDE), so they follow
[RULES.md](../RULES.md):

- `docs/guides/changelog.md`: one section per release (added, changed,
  deprecated, removed, fixed, security), newest first.
- `docs/guides/upgrade-to-v<N>.md`: one guide per major with breaking
  changes, manual steps and extension-author notes.

If release documents grow large, a dedicated `docs/releases/` folder can be
requested later (new docs folders need approval).

## Consequences

- **Positive:** clients get a predictable support window; upgrade steps and
  shims only need to bridge one major; extension and pack compatibility is
  checked automatically before migrations.
- **Negative / trade-offs:** back-porting to up to two older majors costs
  time; installs far behind need several upgrade hops; support branches add
  branch management beyond ADR-0002.
- **Follow-up work:** `config/crm.php` version and the `crm:upgrade` checks
  (with the install/upgrade DES); devops GUIDE for release tagging and
  back-ports; first `docs/guides/changelog.md` at the first release.
