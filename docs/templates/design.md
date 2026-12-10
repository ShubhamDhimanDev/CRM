---
id: DES-0000
title: <What is being designed>
type: design
status: draft # draft | approved | implemented | superseded
owner: software-architect # or database-engineer
area: backend # backend | frontend | database | infrastructure | cross-cutting
created: YYYY-MM-DD
updated: YYYY-MM-DD
related: [] # REQ/ADR/PLAN ids
superseded_by:
tags: []
---

# DES-0000: <Title>

## Context & goals

<What this design solves; link the requirement and relevant ADRs.>

## Domain model

```mermaid
erDiagram
    TEAM ||--o{ CONTACT : owns
```

## Database schema

| Table | Column | Type | Null | Index / FK | Notes |
| ----- | ------ | ---- | ---- | ---------- | ----- |

## Application structure

<Models, controllers, requests, policies, actions, jobs, events; folder layout.>

## Request / data flow

<Key flows, Inertia pages and the props each receives.>

## Authorization & tenancy

<Policies, roles, tenant scoping rules.>

## Performance & scale

<Indexes, pagination, eager loading, queues, caching.>

## Open questions

- <...>
