---
id: LOG-2026-12-29-technician-on-the-way
title: Technician on the way
type: log
status: final
owner: main-session
created: 2026-12-29
updated: 2026-12-29
related: [TASK-0300, DES-0029]
tags: [scheduling, technicians, email, phase-2]
---

# 2026-12-29: Technician on the way

## Summary

Technicians press "On my way" on a job, and the customer gets an email with the expected
arrival.

## Done

- TASK-0300: Tell the customer by email that the technician is on the way → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0300 | new  | in-review |

## Decisions made

- Email instead of SMS for now (user, 2026-12-29). DES-0029 is a draft for the user.

## Blockers / risks

- SMS needs a provider.

## Next steps

- Try it on the test site with a dummy job after the deploy.
