---
id: ADR-0002
title: Work on dev, merge to main manually on GitHub
type: decision
status: accepted
owner: software-architect
deciders: [user]
created: 2026-12-10
updated: 2026-12-10
related: [ADR-0001]
superseded_by:
tags: [process, git, deployment]
---

# ADR-0002: Work on `dev`, merge to `main` manually on GitHub

## Context

The project needs a simple, safe flow from development to production. The
user deploys from `main` and wants to control what reaches it.

## Options considered

1. **Trunk-based on `main`** - simplest, but every commit is a deploy candidate.
2. **`dev` → `main` with manual merge** - all work lands on `dev`; the user
   reviews and merges to `main` on GitHub, then deploys.
3. **Full Git Flow (release/hotfix branches)** - more ceremony than the team needs now.

## Decision

We will use two long-lived branches:

- `main` - production. Only the user updates it, by merging `dev` into
  `main` on GitHub. Deployments are made from `main`.
- `dev` - integration branch. All agent and session work is committed here
  (or on short-lived branches cut from `dev` and merged back into `dev`).

Agents never commit to, merge into, rebase or force-push `main`, never
push without the user's go-ahead, and never deploy.

## Consequences

- **Positive:** the user gates every release; `main` always matches what is deployed.
- **Negative / trade-offs:** `dev` can drift from `main` if merges are infrequent.
- **Follow-up work:** add the GitHub remote; optionally protect `main` on GitHub.
