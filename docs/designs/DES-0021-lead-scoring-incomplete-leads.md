---
id: DES-0021
title: Lead scoring, high-score alerts and unfinished forms
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-28
updated: 2026-12-29
related: [TASK-0210, TASK-0211, REQ-0001, DES-0003, DES-0007, DES-0008]
superseded_by:
tags: [leads, scoring, notifications, privacy]
---

# DES-0021: Lead scoring, high-score alerts and unfinished forms

> **Approved 2026-12-29 by the user.**

## Context & goals

Features #18, #25 and #4 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md),
Phase 2. It extends the Leads module of [DES-0007](DES-0007-crm-core-domain-schema.md).

- Staff see which leads to call first, and why.
- Managers hear about the best ones at once.
- A visitor who leaves a form half done can still be called, when they agreed.

Nothing here names an industry: urgency and quantity are custom fields that the
mobile-service pack brings, with the rules for them.

## Scoring

The settings group `leads.scoring` (Admin > Lead scoring) holds the **bands** and the
**rules**. The default bands are Hot from 60 points, Warm from 30 and Cold from 0.

| Rule about | Fits when                                                                          |
| ---------- | ---------------------------------------------------------------------------------- |
| `channel`  | The lead came through one of the channels                                          |
| `source`   | It came from one of the lead sources                                               |
| `field`    | A custom field of the deal has one of the options, or a number of at least so much |
| `response` | The customer wrote an email, was reached by phone, or sent another enquiry         |

- The points of every rule that fits are added up and kept between 0 and 100. A rule
  can take points away. One kind of response counts once.
- Only open deals are scored. A closed deal keeps the score it had.
- A deal is scored at once when it comes in, its fields are saved, the customer
  responds or it is reopened. All open deals are scored after the settings change and
  every night at 03:40, in jobs of 500 deals on the `reports` queue.
- Imported leads are scored together when the import ends, not one by one
  (amended 2026-12-29, [TASK-0142](../tasks/TASK-0142-mysql-performance-pass.md)).
- The score, its band and what gave points are on the deal page, on the new leads of
  the dashboard (band only) and in the deals list, where one can sort and filter.

## Alert

Notification type `leads.high_score`: in the app, by email and by push, as each user
chose. There is no SMS provider yet; an SMS channel can be added to the type later.

- Told are the managers of the lead's team who may see it, otherwise the Owners.
- Each band says whether its leads are told about. Hot is, by default.
- Once per deal, also when it cools down and gets hot again.
- Nobody is told about imported leads, about leads they typed in themselves, or after a
  change of the rules: that could be hundreds of alerts at once.

## Unfinished forms

Off for every form until somebody switches it on in the lead source.

1. The embedded form shows a box that is **not ticked**. Its text can be changed.
2. Only when the visitor ticks it and typed an email address or phone number, the form
   is sent to `POST capture/{key}/unfinished` as they leave the page.
3. It is kept as a submission with status `draft`. Sending the form replaces it, and
   taking the tick away deletes it.
4. 30 minutes later `leads:unfinished` makes a lead of it, marked as not finished. The
   mark goes when the customer sends a form.

Choices about privacy:

- **Consent first.** Nothing leaves the page before the tick. Copying what somebody
  types without asking is not allowed in many countries, and visitors do not expect it.
- Only the fields of the form and the campaign details are kept, together with the text
  the visitor agreed to.
- What is refused is not stored, and the answer is always the same (204).
- The customer gets no automatic answer to a form they did not send.
- What was typed is deleted from the inbound log after 30 days. The lead itself stays,
  like any other, and can be erased ([DES-0013](DES-0013-erase-personal-data.md)).
- Not together with a captcha: its answer works only once, so it cannot protect both
  posts. The limits on posts per visitor and per form apply.

## Database schema

| Table               | Column                                                                    | Notes                                                       |
| ------------------- | ------------------------------------------------------------------------- | ----------------------------------------------------------- |
| `lead_scores`       | `deal_id` (unique), `score`, `band`, `reasons`, `alerted_at`, `scored_at` | New. Deleted with the deal; indexes on score and band       |
| `lead_submissions`  | `is_incomplete`, `consent_text`                                           | `external_id` is `draft:<random id>` while it is unfinished |
| `lead_attributions` | `is_incomplete`                                                           | Until the customer sends a form                             |

## Authorization

- The settings need `platform.settings.update`, a lead source `leads.source.update`.
- Whoever may see a deal may see its score.
- Claude reaches both through the actions that existed already.

## Known limits

- Somebody who sends the form more than 30 minutes after leaving it joins the lead that
  was made, and gets no automatic answer.
- Taking the tick away after that does not remove the lead. Staff erase it on request.
- The website's own forms cannot do this, only the embedded form.
- The board does not show the band.

## Open questions

- none
