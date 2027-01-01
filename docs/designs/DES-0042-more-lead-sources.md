---
id: DES-0042
title: Google Ads lead forms and Messenger chats
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-31
updated: 2026-12-31
related: [REQ-0001, DES-0004, DES-0007, DES-0036, TASK-0420, TASK-0421]
tags: [leads, google-ads, messenger, integrations, phase-3]
---

# DES-0042: Google Ads lead forms and Messenger chats

## Context & goals

Feature #15 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md): "business-listing
messages, search-ad lead forms". Both are off until an account is connected. No account exists
yet, so everything was tried with simulated leads, messages and answers only.

## Options considered

| Question                  | Chosen                                                | Not chosen, and why                                                                                                      |
| ------------------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Search-ad lead forms      | The webhook of a Google Ads lead form                 | The Google Ads API: needs a developer token and a sign-in, and has to be asked again and again                           |
| Messages from the listing | The apps behind Google's Chat button                  | Google's own Business Messages: [Google ended them on 31 July 2024](https://support.google.com/business/answer/14919056) |
| Which app was missing     | Facebook Messenger, as a second app on the page Chats | WhatsApp and SMS, the two other choices of Google, are built already (DES-0036, DES-0034)                                |
| Lead forms of Microsoft   | Not built                                             | No documentation of a way to send leads to other systems was found                                                       |

## Google Ads lead forms

- The administrator makes up a key and enters it in the CRM and in each lead form at Google.
  Google does not sign its calls; the key in the call is the proof, and is never stored with it.
- Every form is a lead source of its own, like a Meta form, and starts switched off. Google does
  not list its forms, so "Send test data" at Google makes a form known. A test makes no lead.
- Leads of a form that is off are kept for 30 days and can be taken in later.
- Google's own questions go to the contact, all others to the message. A question that appears
  later is added; what an administrator changed stays.
- Google sends no names of forms and campaigns, only numbers. The source can be renamed.
- The Google click id makes the channel "paid search". A lead without one falls under the rule
  "Form on an ad platform", which says paid social unless the rule is changed.

## Messenger

- Messages come to the page Chats and follow the rules of
  [DES-0036](DES-0036-whatsapp-chats-meta-conversions.md): somebody new becomes a lead, others
  are filed under their open deal.
- Messenger gives no phone number or email address. Meta gives the name only to an app it
  reviewed for that; without it the contact is called "Unknown customer".
- **24 hours:** after that Messenger takes no answer at all; there are no templates. Meta's
  exception for staff, 7 days with the tag `HUMAN_AGENT`, needs another review and is not built.
- A chat from an ad names the ad and counts as paid social.
- Meta reports what was read for the whole chat up to a moment, not for one message.
- Files are fetched only from servers of Meta, without the token, up to 25 MB. Their kind is
  read from the content, as Meta does not name it.
- **One webhook address:** a Meta app has one address for everything about pages. When the app
  already sends leads of ads, messages arrive at the address of Meta and are handed on.
- Disconnecting Meta lead forms ends the subscription of the whole app to the page. Messenger
  on the same app then shows an error at the next check and has to be subscribed again.

## Application structure

- `Integrations/Adapters/GoogleAds` implements `AdLeadSource`; `canListForms()` is new there.
- `Integrations/Adapters/Messenger` implements `ChatProvider`; `textMax()` and `hasTemplates()`
  are new there. `RecordChatProgress` in Communications stores what was delivered and read.
- No new tables, permissions or settings.

## Personal data

Google and Meta send what customers entered or wrote. The CRM sends Google nothing, and Meta the
answers of staff. See [Privacy and personal data](../guides/privacy-and-personal-data.md).

## Open questions

- A Messenger chat from the Google listing cannot be told from one that began on Facebook.
- Not built: sending photos, conversion events for Messenger ads, Instagram messages.
- Nothing was tried with a real Google Ads account or Facebook page.
