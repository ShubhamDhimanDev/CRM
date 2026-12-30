---
id: DES-0034
title: SMS, click-to-call and leads from missed calls
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-30
updated: 2026-12-30
related:
    [
        REQ-0001,
        DES-0001,
        DES-0004,
        DES-0005,
        DES-0007,
        DES-0008,
        DES-0014,
        DES-0029,
        DES-0033,
        TASK-0340,
        TASK-0341,
        TASK-0342,
        TASK-0343,
        TASK-0344,
    ]
superseded_by:
tags: [sms, phone, twilio, campaigns, leads, phase-2]
---

# DES-0034: SMS, click-to-call and leads from missed calls

## Context & goals

Features #12 (click-to-call and call log), #13 (leads from missed calls) and the SMS parts of
#25, #31, #32 and #56 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

**The provider is Twilio, for SMS and calls** (user decision 2026-12-30). No account exists yet,
so everything was built and tested with simulated answers of Twilio. All of it stays off until
an admin connects an account.

## Decisions

| ID  | Decision                                                                                               | Reason                                                                                             |
| --- | ------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------- |
| T1  | Modules only know contracts (`MessageChannel`, `TelephonyProvider`); Twilio is an adapter              | Another provider needs no change elsewhere ([DES-0004](DES-0004-integration-adapters-webhooks.md)) |
| T2  | Click-to-call rings the user's own phone first, then the customer, who sees the number of the business | No phone in the browser, no app, works on every phone                                              |
| T3  | Calls are not recorded                                                                                 | Laws on recording differ by state; nobody asked for it                                             |
| T4  | A missed call joins the open deal of a known customer, otherwise it is a lead                          | One customer, one deal at a time                                                                   |
| T5  | A caller who hides their number makes no lead                                                          | Nobody could call back                                                                             |
| T6  | A consent to SMS is separate from the one to emails                                                    | Same rule as [DES-0033](DES-0033-email-campaigns.md): only who agreed to it                        |
| T7  | STOP ends all marketing, by email too, and messages about bookings and quotes go on                    | The safe reading of what the customer wants                                                        |
| T8  | SMS campaigns go out from 9:00 to 20:00 in the timezone of the business                                | Nobody wants offers at night                                                                       |
| T9  | Staff alerts by SMS are for hot leads and missed calls only                                            | Each one costs money; the rest has push and email                                                  |

## Database schema

| Table                | Column                                         | Type       | Null | Index / FK      | Notes                                 |
| -------------------- | ---------------------------------------------- | ---------- | ---- | --------------- | ------------------------------------- |
| `users`              | `phone`                                        | string(16) | yes  |                 | E.164; own phone for calls and alerts |
| `phone_calls`        | `provider`, `external_id`                      | string     | mix  | unique together | Id of the call at the provider        |
| `phone_calls`        | `direction`, `phone`                           | string     | no   |                 | The phone of the customer             |
| `phone_calls`        | `contact_id`, `context_*`, `user_id`           | bigint     | yes  | FK              |                                       |
| `phone_calls`        | `outcome`, `seconds`, `started_at`, `ended_at` | mixed      | mix  |                 | Working rows, deleted after 90 days   |
| `customer_messages`  | `delivered_at`                                 | datetime   | yes  |                 | From the delivery report              |
| `email_campaigns`    | `channel`                                      | string     | no   |                 | `email` or `sms`                      |
| `marketing_consents` | `phone`                                        | string(16) | yes  | index           | Either `email` or `phone` is set      |

The lasting record of a call is the timeline entry (`activities.call`), as for a call logged by hand.

## Application structure

- Activities owns calls: `StartPhoneCall`, `RecordIncomingCall`, `EndPhoneCall`,
  `SettleUnreportedCall`. `CustomerCallMissed` tells Leads and the alert of the deal's owner.
- Communications owns SMS: `ReceiveCustomerText`, `RecordMessageDelivery`, `StaffSmsChannel`.
  `TextFromStranger` tells Leads.
- Integrations: `Adapters\Twilio`. A webhook handler that has to reply with instructions
  implements `AnswersWebhook`; the other providers still get an empty answer.
- Leads: `CapturePhoneLead`, into the lead source `phone` ("Missed calls and SMS").

## Request / data flow

**Calling a customer.** The button on the timeline creates a `phone_calls` row and asks Twilio to
call the user. When they pick up, Twilio calls the customer. The result comes back by webhook
and is logged with its length.

**A call comes in.** Twilio asks the CRM what to do. The answer rings all phones under Admin,
Phone calls at once. When nobody answers, the caller hears a sentence. When a caller hangs up,
Twilio may report only the end of the call, so the call counts as missed a minute later unless
a result came.

**An SMS comes in.** From a known number it goes on the timeline of the open deal or contact and
its owner is told. From an unknown number it becomes a lead. Pictures are only mentioned.

**An SMS goes out.** Messages to customers go by email and SMS, as before, wherever a template has
an SMS text. The packs now have one for the acknowledgement of a lead, the booking messages and
"technician on the way".

**An SMS campaign.** As an email campaign, without a subject. The CRM adds the name of the business
and "Reply STOP to opt out", or a link when the sender is a name that takes no replies. The page
shows how many SMS each text takes. Results show delivered instead of opened.

## Security

- Every webhook is checked against the signature of Twilio, over the address with its query and
  all values. The address comes from `APP_URL`, not from the request.
- Calls and delivery reports need an https address.
- The auth token is stored encrypted, as other keys.
- 10 calls a minute per user. The setup steps tell the admin to allow only their own countries at
  Twilio, against running up a bill.
- Starting a call needs the right to write on the timeline of the record. For Claude
  ([DES-0014](DES-0014-claude-admin-mcp-server.md)) it is a sensitive action.

## Open questions

- **Not checked with a real account.** To check first: the reports after a caller hangs up, and
  the exact error codes.
- A voicemail that picks up counts as an answered call. The time to ring has to stay below it; a
  "press a key to accept" step would close this for good.
- A call without any result, such as when the user never picks up, is not logged.
- An SMS sender that is a name has to be registered in Australia first. A number does not.
- Staff cannot write a free SMS to a customer yet; the inbox for WhatsApp is the place for it.
- Everybody shares one number. Numbers per campaign, to see which ad brings calls, are open.
