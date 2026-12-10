---
id: ADR-0001
title: Record decisions and work in docs/
type: decision
status: accepted
owner: software-architect
deciders: [user]
created: 2026-12-10
updated: 2026-12-10
related: []
superseded_by:
tags: [process, documentation]
---

# ADR-0001: Record decisions and work in `docs/`

## Context

The CRM is built by a team of role agents (`.claude/agents/`) working
across many sessions. Without a shared, durable record, plans, task status
and the reasons behind technical choices get lost between sessions and
agents.

## Options considered

1. **Keep context in chat only** - no setup, but lost between sessions and
   invisible to other agents.
2. **External tracker (Jira, Linear, etc.)** - rich tooling, but needs
   accounts and integrations and lives apart from the code.
3. **Markdown in `docs/` with fixed types, IDs, statuses and templates** -
   versioned with the code, readable by every agent, no extra tooling.

## Decision

We will keep requirements, plans, tasks, decisions (ADRs), designs, reviews,
progress logs and guides in `docs/`, following [RULES.md](../RULES.md) and
the templates in [templates/](../templates/).

## Consequences

- **Positive:** one source of truth that agents and the user can read; status
  is visible on the task board; decisions keep their rationale.
- **Negative / trade-offs:** agents must keep indexes in sync by hand; there
  is no automatic validation of front matter yet.
- **Follow-up work:** none.
