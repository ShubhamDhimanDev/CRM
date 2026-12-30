---
id: LOG-2026-12-30-whatsapp-chats-meta-conversions
title: WhatsApp chats and conversion events to Meta
type: log
status: final
owner: main-session
created: 2026-12-30
updated: 2026-12-30
related: [TASK-0360, TASK-0361, TASK-0362, TASK-0363, DES-0036]
tags: [whatsapp, meta, integrations, phase-2]
---

# 2026-12-30: WhatsApp chats and conversion events to Meta

## Summary

Customers can write in WhatsApp and staff answer in the CRM; somebody new becomes a lead. The
CRM can tell Meta which leads of its ads became customers. Both wait for an account, and the
second one also for a decision.

## Done

- TASK-0360: Connect a WhatsApp Business number and receive its messages → in review
- TASK-0361: Read and answer chats in the CRM → in review
- TASK-0362: Turn a new WhatsApp chat into a lead → in review
- TASK-0363: Tell Meta which leads of its ads became customers → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0360 | new  | in-review |
| TASK-0361 | new  | in-review |
| TASK-0362 | new  | in-review |
| TASK-0363 | new  | in-review |

## Decisions made

- none; DES-0036 is a draft for the user. Conversion events are off by default.

## Blockers / risks

- No Meta app and no WhatsApp Business account exist, so nothing was tried with real messages.
- Meta charges for templates, and for answers above a free monthly amount.
- Conversion events share customer data with Meta. The privacy notice has to say so first.

## Next steps

- The user decides about conversion events and creates the WhatsApp Business account.
- Try both with a real number and dataset.
