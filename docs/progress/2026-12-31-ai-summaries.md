---
id: LOG-2026-12-31-ai-summaries
title: AI summaries of deals and drafts of answers
type: log
status: final
owner: main-session
created: 2026-12-31
updated: 2026-12-31
related: [TASK-0450, TASK-0451, DES-0045]
tags: [ai, integrations, phase-3]
---

# 2026-12-31: AI summaries of deals and drafts of answers

## Summary

Claude can sum up a deal and draft the answer to a chat or an email. Both appear only after an
account of Anthropic is connected.

## Done

- TASK-0450: Connect Claude and sum up deals → in review
- TASK-0451: Draft answers to chats and emails with AI → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0450 | new  | in-review |
| TASK-0451 | new  | in-review |

## Decisions made

- none; DES-0045 is a draft for the user.

## Blockers / risks

- No Anthropic account exists, so nothing was tried with real answers.
- Names and messages of customers go to Anthropic. The privacy notice has to say so first.
- Every summary and draft costs money at Anthropic.

## Next steps

- The user decides whether to connect an account, and tries it with a real one.
