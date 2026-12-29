---
id: DES-0007
title: CRM core domain and schema (contacts, deals, pipelines, leads intake, activities, search, import/export)
type: design
status: approved
owner: software-architect
area: backend
created: 2026-12-10
updated: 2026-12-29
related:
    [
        TASK-0007,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        DES-0004,
        DES-0005,
        DES-0006,
        ADR-0004,
        ADR-0005,
        ADR-0007,
        ADR-0009,
        TASK-0049,
        TASK-0050,
        TASK-0051,
        TASK-0068,
    ]
amended_by:
    [
        DES-0009,
        DES-0010,
        DES-0011,
        TASK-0049,
        TASK-0050,
        TASK-0051,
        TASK-0052,
        TASK-0053,
        TASK-0054,
        TASK-0055,
        TASK-0057,
        TASK-0068,
        TASK-0071,
        TASK-0072,
        TASK-0073,
        TASK-0076,
        TASK-0056,
        TASK-0074,
        TASK-0075,
        TASK-0058,
        TASK-0059,
        TASK-0060,
        TASK-0062,
        TASK-0061,
        TASK-0078,
        TASK-0066,
        TASK-0065,
        TASK-0064,
        TASK-0095,
        TASK-0139,
        TASK-0142,
        TASK-0153,
    ]
superseded_by:
tags:
    [
        contacts,
        pipelines,
        deals,
        leads,
        activities,
        tasks,
        search,
        import,
        export,
    ]
---

# DES-0007: CRM core domain and schema

> **Extended 2026-12-28 by [DES-0021](DES-0021-lead-scoring-incomplete-leads.md):**
> lead scoring, alerts about the best leads, and forms that visitors did not finish.
>
> **Amended 2026-12-11 by [DES-0009](DES-0009-money-tax-catalogue-quotes-numbering.md):**
> `deals.value` is `decimal(19, 4)` with the `AsMoney` cast, rounded to the
> currency's minor units on write, in the DES-0009 M9 basis; this replaces
> K19's provisional `decimal(15, 2)`.
>
> **Amended 2026-12-11 by [DES-0010](DES-0010-scheduling-bookings.md):**
> field technicians see job details on the booking page and get no deal
> visibility through bookings (replaces "deals they are assigned to through
> bookings are added by Scheduling in TASK-0011"). Pipelines publishes
> `DealDeleted(dealId)` after commit when a deal is soft-deleted; Scheduling
> and Quotes listen to it.
>
> **Amended 2026-12-11 by [DES-0011](DES-0011-invoices-payments-gateways.md):**
> Pipelines gains the `DealDeletionGuard` contract: `DeleteDeal` asks every
> registered guard before soft-deleting and refuses with the guard's
> message. Billing implements it, so a deal with any issued invoice cannot
> be deleted.
>
> **Amended 2026-12-22 by [TASK-0049](../tasks/TASK-0049-contacts-backend.md):**
> Contacts gains the `ContactDeletionGuard` contract (registered with
> `ContactDeletionGuards`), because Contacts cannot read `deals`:
> `DeleteContact` asks every guard before soft-deleting and refuses with the
> guard's message. Pipelines implements it in TASK-0051, refusing while the
> contact has non-deleted deals. `ContactAccessContributor` (K5) widens
> viewing only: `contacts.contact.update` and `.delete` follow the
> own/team/all rule alone, and a user with `.all` skips the contributor
> condition. Contact text filters use `LIKE` with escaped wildcards, as
> custom field text filters do (case-insensitive on MySQL).
>
> **Amended 2026-12-22 by [TASK-0050](../tasks/TASK-0050-pipelines-stages-backend.md):**
> The default pipeline cannot be archived (make another the default
> first), and archived pipelines and stages can be brought back
> (`UnarchivePipeline`, `UnarchiveStage`; refused when the stage's purpose
> was taken meanwhile). Stage purposes are keyed `<module>.<name>`, only
> open stages take one, and purposes of switched-off modules are not
> offered for new mappings. A pipeline without given stages starts with
> New, Won and Lost. Reordering pipelines or stages is one audit entry
> (`pipelines.pipeline.reordered`, `pipelines.stage.reordered`). A pack
> pipeline naming a purpose that is not registered yet stays pending (the
> DES-0006 rule), so the mobile-service pipelines are seeded once Quotes
> and Scheduling exist.
>
> **Amended 2026-12-22 by [TASK-0051](../tasks/TASK-0051-deals-backend.md):**
> The deal Actions take the actor first (null for the system), and
> `CreateDeal` also takes an optional owner and team: the owner defaults to
> the actor (none for lead capture's system actor), the team to the owner's
> primary team, the pipeline to the default pipeline and a blank title to the
> contact's name. Deal values are never negative and need the install
> currency set. A user sees a contact when they can see one of its deals
> (`ContactsThroughDeals`); a contact with non-deleted deals cannot be
> deleted (`ContactsWithDeals`). Other modules add deal page panels through
> `DealPanelRegistry`. The `pipelines.deals` list opens on open deals by
> default, using list default filters (DES-0005 amendment of the same day).
>
> **Amended 2026-12-22 by [TASK-0068](../tasks/TASK-0068-contacts-ui.md):**
> Contacts gains `ContactPanelRegistry`, because Contacts reads no other
> module's tables: modules add panels to the contact page (component name,
> props, module, permission). Pipelines adds the contact's deals (those the
> user can see, open first, at most 20). The frontend maps each panel's
> component name to a component in `components/record-panels`.
>
> **Amended 2026-12-22 by [TASK-0052](../tasks/TASK-0052-timeline-backend.md):**
> Activities gains `TimelineTargetRegistry`, so it serves deal timelines
> without knowing Pipelines: a module registers a record's morph alias, how
> to find its contact, and whether its timeline lists by contact or by
> context; viewing the record (its policy) allows reading the timeline and
> adding notes and calls. Routes: `GET timeline/{target}/{id}` (JSON, cursor),
> `POST timeline/{target}/{id}/notes|calls`, `PUT|DELETE notes/{note}`,
> `DELETE calls/{call}`. Entry types carry `isManual` (notes, calls). Note
> and call-log edits and deletions are audited by the actions rather than by
> `RecordsAudit` on `Activity`, so system entries add no audit rows. A call
> counts as contact whatever its outcome; `last_activity_at` follows the
> newest entry on the deal. `activities.note.manage` defaults to Admin.
> Pipelines writes its system entries through `Actions\DealTimeline`.
>
> **Amended 2026-12-22 by [TASK-0054](../tasks/TASK-0054-lead-capture-manual-entry.md):**
> `CaptureLead` takes the submission and a mapped `LeadData`. Captures run one
> at a time under a cache lock. On a deal the lead is added to, only an empty
> value and empty custom fields are filled. Custom field values that do not
> fit are refused for manual entry and left out (named on the timeline entry)
> for every other source. The `lead_sources` section is in the `core` pack.
> `POST /deals` belongs to Leads (`leads.deals.store`), because Pipelines does
> not know Leads. Activities registers `contacts.possible_duplicate`; its
> entry does not name the other contact. `dedupe_window_hours` 0 switches the
> repeat rule off. The repeat rule (K9) also applies to deals added by hand
> (user decision 2026-12-22).
>
> **Amended 2026-12-22 by [TASK-0055](../tasks/TASK-0055-board-backend-move-stage.md):**
> missing required fields are refused with errors keyed like the deal form
> (`value`, `custom_fields.<key>`); a required custom field archived since is
> ignored. `PATCH /deals/{deal}/stage` accepts those fields and saves them
> with the move. `PATCH /deals/{deal}/pipeline` moves a deal to another
> pipeline. `GET /pipelines/{pipeline}/board/stages/{stage}` returns a
> column's next cards. `AdvanceDealToPurpose` skips the required-field check.
>
> **Amended 2026-12-22 by [TASK-0072](../tasks/TASK-0072-board-page-ui.md):**
> `GET /pipelines` (`pipelines.board.index`) is the board's menu address and
> redirects to the default pipeline's board.
>
> **Amended 2026-12-23 by [TASK-0073](../tasks/TASK-0073-board-drag-drop-ui.md):**
> the board shows open moves from its own state instead of Inertia's
> optimistic updates, which do not reach cards loaded by scrolling. The
> behaviour is the same: a move shows at once and is undone when refused.
>
> **Amended 2026-12-23 by [TASK-0057](../tasks/TASK-0057-search-providers-quick-search.md):**
> the endpoint is `GET /search?term=` (`platform.search`). MySQL's default
> stopwords are treated like short words, because they are not in the
> full-text index either. When a term also has indexed words, short words and
> stopwords are matched with `LIKE '%word%'` inside what those find; the
> prefix `LIKE` is for terms with no indexed word. A deal is also found by
> `#` and its number. The term is the `search` part of a list's address and is
> not kept in saved views.
>
> **Amended 2026-12-23 by [TASK-0071](../tasks/TASK-0071-deal-page-forms-ui.md):**
> `GET /search` accepts `only=<record type>`, for a form that looks for one
> type, such as the contact of a new deal. The deal page has an optional
> `assignment` prop with the active owners and teams, for users who may assign.
>
> **Amended 2026-12-23 by [TASK-0053](../tasks/TASK-0053-tasks-backend.md):**
> whoever a task is assigned to may complete it with only
> `activities.task.view`; everything else needs the permissions below. The
> `accounts` role gets `activities.task.view.own`. "My tasks" has a fourth
> group for tasks without a due date. A timeline entry may say itself whether
> it counts as contact, because that depends on the task's type. Timeline
> targets also give a record's team, title and address. `OverdueTasks` and
> `AgendaForUser` wait for the timed jobs of DES-0008.
>
> **Amended 2026-12-23 by [TASK-0076](../tasks/TASK-0076-tasks-ui.md):**
> `GET /tasks/all` shows the `activities.tasks` list and `GET /tasks/{task}`
> gives one task as JSON. The deal and contact pages load their open tasks
> with `GET /timeline/{target}/{id}/tasks` after the page, instead of the deal
> page's deferred prop, because Contacts cannot use Activities.
>
> **Amended 2026-12-23 by [TASK-0056](../tasks/TASK-0056-won-lost-reopen-lost-reasons.md):**
> a lost deal must also have the fields its lost stage requires, because
> admins can set them. Winning, losing and reopening do not dispatch
> `DealStageChanged` or write a "stage changed" entry. Reopening does not
> check the stage's required fields and is refused while the pipeline is
> archived. The three events also carry who did it.
>
> **Amended 2026-12-23 by [TASK-0074](../tasks/TASK-0074-won-lost-dialogs-lost-reasons-ui.md):**
> `GET /deals/lost-reasons` gives the active lost reasons as JSON, so the
> dialog works the same on the board and on the deal page.
>
> **Amended 2026-12-23 by [TASK-0075](../tasks/TASK-0075-timeline-ui.md):**
> the timeline is not a deferred prop of the deal page. The deal and contact
> pages load it from `GET /timeline/{target}/{id}`, which also returns the
> choices of the call form, because Contacts cannot use Activities. The
> cursor carries the time with its milliseconds.
>
> **Amended 2026-12-23 by [TASK-0058](../tasks/TASK-0058-attribution-channels-service-areas.md):**
> all conditions of a channel rule must hold, and alternatives are separate
> rules; `has_referrer` and `has_utm` replace "no referrer and no UTM". The
> `core` pack has 12 rules: it adds paid links on social sites (`cpc` with a
> social `utm_source`) and links tagged as social to the ones listed below.
> The channel list gains `other`, for a lead no rule matches. A source's
> default channel applies to leads that say nothing about how they arrived,
> and a referrer on the landing page's own site is ignored. A lead without a
> postcode or locality, or with only a kind of detail no area lists, is not
> flagged out of area. An area's places are audited as
> `leads.service_area.locations_changed`, with ranges. The "escalated"
> column waits for the escalation (M3).
>
> **Amended 2026-12-23 by [TASK-0059](../tasks/TASK-0059-form-capture-endpoint-spam.md):**
> a form with captcha on accepts posts while no captcha provider is available
> or the provider cannot answer, and logs a warning, so an integration in
> trouble never costs a lead. A post from a website that is not allowed, or
> without a name, valid email or phone number, is stored as
> `rejected_invalid`. UTM values, click ids, referrer and landing page need no
> field mapping. Submissions that wait longer than 15 minutes are queued again.
>
> **Amended 2026-12-23 by [TASK-0060](../tasks/TASK-0060-embed-script-form-sources.md):**
> `lead_sources.options` also holds `fields`, the ordered list of the mapped
> fields with label and required for the embedded form (MySQL does not keep
> the order of `field_map`), and `submit_label`. A form can only be switched
> on when a name, an email or a phone number is mapped. An archived source
> that is brought back is switched off. The embed script of a form that takes
> no posts is empty and answers 200, so the website logs no error.
>
> **Amended 2026-12-23 by [TASK-0062](../tasks/TASK-0062-auto-assignment-engine.md):**
> a matching assignment rule without an active user is passed over, so the
> next matching rule or the default decides; an archived team counts as not
> set. The conditions are `pipelines`, `sources`, `service_areas` and
> `channels`. A lead entered by hand with "apply assignment rules" stays with
> its creator when no rule and no default decides. The round-robin turn is
> not audited.
>
> **Amended 2026-12-23 by [TASK-0061](../tasks/TASK-0061-duplicates-merge.md):**
> name, email, phone, address and owner are each chosen as a whole; without a
> choice the survivor's value stays, or the other's fills the gap, also for
> custom fields. A filled-in custom field value that the field no longer
> accepts is left out and named in the audit entry; a chosen one is refused. A
> phone number keeps the country it was read with. Activities also re-points
> notes, calls and tasks written on the contact itself, and registers and
> writes the `contacts.merged` entry, because Contacts does not know Activities.
> Contacts merged earlier into the loser point to the survivor. Participants
> also have a label and a count, for the merge page. The moved deals and tasks
> get no audit entries of their own; the merge's entry has the counts.
>
> **Amended 2026-12-23 by [TASK-0078](../tasks/TASK-0078-merge-ui.md):**
> the merge page is `GET /contacts/{contact}/merge/{other}`, with the same
> access as the merge; when one of the two is merged already, it leads to the
> surviving contact. The page sends a choice for every value that differs.
>
> **Amended 2026-12-23 by [TASK-0066](../tasks/TASK-0066-csv-export.md):**
> there is no `Exporter` contract: a list is exported when its definition
> names an `exportPermission`, and `ExportList` answers its route. Both the
> view and the export scope limit the rows. Only exports of more than 1,000
> rows have a run; `export_runs` also has `sort` and `search`. A queued export
> fails when a filter or column no longer exists or the user may no longer
> export. Dates with a time are written in the install's timezone as
> `Y-m-d H:i`, numbers plain. Audit events: `contacts.contact.exported`,
> `pipelines.deal.exported`.
>
> **Amended 2026-12-23 by [TASK-0065](../tasks/TASK-0065-csv-import.md):**
> importing contacts needs the new `contacts.contact.import` (admins);
> `leads.import.run` is for leads. The mapping goes by column position, and
> the options are declared by each importer. An import is a chain of jobs of
> at most 500 rows or 30 seconds instead of one long job. Imports are strict
> like manual entry: a wrong or missing required value rejects the row.
> "Update existing contacts" only fills in missing details, never overwrites.
> `import_runs` also has `failure_reason`, and `file_path` is null after the
> cleanup, 7 days after the end (`platform:prune-imports`). Audit events:
> `pipelines.deal.imported`, `contacts.contact.imported`. `ImportFinished`
> (Platform) replaces `LeadImportCompleted`.
>
> **Amended 2026-12-29 by [TASK-0142](../tasks/TASK-0142-mysql-performance-pass.md):**
> a job of an import takes at most 5 seconds instead of 30, because one worker
> does all queues and a new-lead alert waits for it. `LeadCaptured` says whether
> the lead is imported; such a lead queues no alert and no automation.
>
> **Amended 2026-12-23 by [TASK-0064](../tasks/TASK-0064-meta-lead-fetch-mapping.md):**
> each form of an ad platform is a lead source of its own, with the key
> `{platform}_{form id}` and the form's details in `options.ad_form`. A lead of
> a source that is off is stored as `rejected_invalid` with the reason
> `source_inactive`; it can be taken in once the source is on. Switching an
> `ad_platform` source on needs a mapped name, email or phone, like a form.
> `payload` holds the ad's details under `_ad`, beside the answers.
>
> **Amended 2026-12-26 by [TASK-0095](../tasks/TASK-0095-catalogue-import-bulk-price.md):**
> `Importer::fields()` takes the user who imports, so that an importer can leave
> out fields they may not fill in, such as cost prices.
>
> **Amended 2026-12-26 by [TASK-0139](../tasks/TASK-0139-lead-task-settings-pages.md)
> (settings pages built):** `leads.capture`, `leads.channels` and
> `activities.task_types` have a page each. The key of a channel or task type is
> made from its first name and never changes. The channel `other` cannot be
> removed, nor one that a channel rule, an assignment rule or the default of a
> source still uses. A removed task type stays on the tasks that have it.
>
> **Amended 2026-12-26 by [TASK-0142](../tasks/TASK-0142-mysql-performance-pass.md)
> (speed of the contacts list):** the contact contributor (K5) uses the id-set
> form from the start, not only at S2. The correlated `EXISTS` took seconds with
> 24,000 contacts on SQLite. MySQL still has to be measured.
>
> **Amended 2026-12-26 by [TASK-0153](../tasks/TASK-0153-pack-saved-views.md):** the
> deals list has the filter `contacted` (yes or no), which reads
> `first_contacted_at`.

## Context & goals

Second half of plan row #6 ([TASK-0007](../tasks/TASK-0007-design-crm-core-domain-schema.md)).
Designs the records every M1 task builds on: contacts (Contacts), deals,
pipelines, stages and lost reasons (Pipelines), intake, attribution,
channel rules, service areas and assignment (Leads), timeline and tasks
(Activities), quick search, and CSV import/export runs (Platform frameworks).
SOW refs #5, #6, #9, #14, #16, #17, #19, #21, #22, #26, #28, #34, #35,
#37, #61, A1.

Fixed by earlier decisions: module ownership and the dependency matrix
([DES-0001](DES-0001-module-map-phase-1.md) D2, D5, D6), visibility through
`HasVisibility` / `visibleTo` and audit ([DES-0003](DES-0003-authorization-visibility-audit.md)),
custom fields, tags and the list registry ([DES-0005](DES-0005-custom-fields-tags-saved-views.md)),
pack sections seeded by their owning module ([DES-0006](DES-0006-install-upgrade-pack-format.md)),
webhook ingestion calling `CaptureLead` ([DES-0004](DES-0004-integration-adapters-webhooks.md)),
portability rules ([ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md)).

## Decisions

| #   | Decision                                                                                                                                                                                                                                                                                                                                   | Why                                                                                                                                                                                 |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| K1  | **D3 resolved: one record.** A captured lead **is a deal** (`deals`, Pipelines) in the first open stage of its pipeline. There is no separate lead table. Leads stores how the deal arrived (`lead_attributions`, 1:1) and every inbound attempt (`lead_submissions`).                                                                     | The SOW board starts at "New Lead" and #19/#21/#34 treat lead and deal as one thing; one board, one list, one visibility rule, one timeline, no conversion step.                    |
| K2  | Rejected for Phase 1: a separate pre-pipeline lead entity with "convert to deal". It doubles lists, permissions, timelines, exports and merge participants, and the SOW has no qualification step. Junk or unqualified leads are marked lost with a reason (the generic pack adds "Spam / not a lead").                                    | -                                                                                                                                                                                   |
| K3  | **The UI noun is configurable**: setting `pipelines.labels` (`singular`, `plural`, default "Deal"/"Deals"); the mobile-service pack sets "Lead"/"Leads". Code, routes, permissions and morph aliases always say `deal`.                                                                                                                    | Universal core (other industries say Opportunity, Job, Enquiry) without a second entity.                                                                                            |
| K4  | **Deal status is stored** (`status`: open, won, lost) next to `stage_id`, kept equal to the stage type by Pipelines Actions.                                                                                                                                                                                                               | Lists, the dashboard and the board filter by status through indexes without joining stages.                                                                                         |
| K5  | **Contacts are scoped records** (`owner_id`, `team_id`), and a user also sees a contact when they can see one of its deals, through a `ContactAccessContributor` contract owned by Contacts and implemented by Pipelines.                                                                                                                  | Repeat customers attach to existing contacts (#16) owned by someone else; the agent working the new deal must see the contact. No upward dependency.                                |
| K6  | **One email and one phone per contact in Phase 1**, each with a normalised, indexed column (`email_normalized`, `phone_e164`). Merge lets the user choose the surviving values; the loser's values stay in the audit entry.                                                                                                                | Meets #16 with simple indexes; several channels per contact is a Phase 2 extension (#23 companies and assets).                                                                      |
| K7  | **Activities link to the worked record through `context`** (morph) besides their `subject` (morph) and `contact_id`. A deal's timeline is `context = deal`; a contact's timeline is `contact_id = contact`.                                                                                                                                | Quote, booking and invoice entries appear on the deal and the contact timeline without Activities knowing those modules.                                                            |
| K8  | **Capture is asynchronous**: the public endpoint validates, stores a `lead_submissions` row and returns 202; a queued job runs `CaptureLead`. Manual entry and imports call `CaptureLead` directly.                                                                                                                                        | The endpoint stays fast under spam bursts; failed processing is retried from the stored submission.                                                                                 |
| K9  | **Repeat submissions within a window attach to the open deal**: if the matched contact has an open deal in the same pipeline created within `leads.capture.dedupe_window_hours` (default 24), the submission is added to that deal's timeline instead of creating a new deal.                                                              | Double-submitted forms and "I sent the form and also called" do not create duplicate deals; genuinely new enquiries still do.                                                       |
| K10 | **Channels are keys from a settings list**, derived by ordered channel rules; the deal stores the key.                                                                                                                                                                                                                                     | Saved views and reports filter on stable keys (`paid_social`); labels can be renamed.                                                                                               |
| K11 | **Quick search** is a Platform `SearchProviderRegistry`; Contacts and Pipelines register providers. MySQL uses `FULLTEXT` (`whereFullText`) on name/title columns; email and phone use indexed prefix matches on the normalised columns; SQLite uses `LIKE`. All providers apply `visibleTo`.                                              | One engine-aware query class (ADR-0007), modules keep ownership of their search.                                                                                                    |
| K12 | **Custom text fields in quick search: opt-in per field**, by `config.searchable = true` on `text` fields (no schema change to DES-0005). Search adds an indexed **prefix** match on `custom_field_values (field_id, value_string)` for searchable fields only. The mobile-service pack marks `vehicle_registration` searchable.            | Searching by an identifier such as a vehicle registration is a real need; prefix matching on the existing index is cheap on both engines; free-text "contains" stays a list filter. |
| K13 | **Stages and pipelines are archived, never deleted**, and a stage holding deals cannot be archived (#22). Lost reasons, sources, service areas and assignment rules are archived too.                                                                                                                                                      | They are referenced by deals, history and audit entries (Phase 1 rule).                                                                                                             |
| K14 | **Stage history is a table** (`deal_stage_changes`) in addition to the timeline and audit.                                                                                                                                                                                                                                                 | Cheap now, impossible to back-fill later; Phase 2 funnel and time-in-stage reports need it.                                                                                         |
| K15 | **Won is final in Phase 1; lost can be reopened** (#37) into a chosen open stage. Reopening clears the current lost reason on the deal; the history keeps it.                                                                                                                                                                              | Won deals may already have invoices (#43).                                                                                                                                          |
| K16 | **A deleted automation-created task is not re-created**: the soft-deleted task keeps its (`origin`, `origin_ref`) key on purpose, so a retried or re-run automation step finds the key and creates nothing.                                                                                                                                | User decision 2026-12-11; deleting a generated follow-up is a deliberate user choice that automation must respect.                                                                  |
| K17 | **Manual timeline entries (notes and call logs) are soft-deleted** (`activities.deleted_at`) and the deletion is audited; deleted entries are hidden from timelines. System entries (stage changes, captures, messages and other producer entries) cannot be deleted.                                                                      | User decision 2026-12-11; a mistaken or sensitive note can be removed from view while the audit log keeps who removed what.                                                         |
| K18 | **Lead sources have an admin on/off switch** (`is_active`) distinct from archiving. An inactive or archived source rejects submissions. Activating a `form` or `ad_platform` source requires a non-empty `field_map`; the pack's `website` source is seeded inactive. The `manual` and `import` sources cannot be deactivated or archived. | User decision 2026-12-11; admins can pause a form without losing it, and an unmapped form cannot create empty leads.                                                                |
| K19 | **`deals.value` follows the install-wide money rule that TASK-0008 defines for every module**, which must support currencies with 3 minor-unit digits (for example KWD). The `decimal(15, 2)` column below is provisional and is replaced by that rule.                                                                                    | User decision 2026-12-11; one money rule for deals, quotes, invoices and payments.                                                                                                  |
| K20 | **Board cards are ordered by time in stage** (`stage_entered_at` descending, then `id` descending: the most recently moved-in card first). Phase 1 has no manual drag ordering within a column and no `position` column on `deals`; manual order is a possible later addition.                                                             | User decision 2026-12-11; served by the existing (`stage_id`, `stage_entered_at`, `id`) index, no re-numbering writes on every drag.                                                |

## Domain model

```mermaid
erDiagram
    CONTACT ||--o{ DEAL : "has"
    PIPELINE ||--o{ PIPELINE_STAGE : "has"
    PIPELINE_STAGE ||--o{ DEAL : "holds"
    PIPELINE ||--o{ DEAL : "contains"
    LOST_REASON ||--o{ DEAL : "explains (lost)"
    DEAL ||--o{ DEAL_STAGE_CHANGE : "history"
    DEAL ||--|| LEAD_ATTRIBUTION : "arrived via (Leads)"
    LEAD_SOURCE ||--o{ LEAD_ATTRIBUTION : "source"
    LEAD_SOURCE ||--o{ LEAD_SUBMISSION : "receives"
    LEAD_SUBMISSION }o--o| DEAL : "created or attached to"
    SERVICE_AREA ||--o{ SERVICE_AREA_LOCATION : "covers"
    SERVICE_AREA ||--o{ LEAD_ATTRIBUTION : "matched"
    ASSIGNMENT_RULE ||--o{ ASSIGNMENT_RULE_USER : "rotates"
    CONTACT ||--o{ ACTIVITY : "timeline"
    DEAL ||--o{ ACTIVITY : "context"
    DEAL ||--o{ TASK : "context"
    USER ||--o{ DEAL : "owns"
    USER ||--o{ TASK : "owns"
    TEAM ||--o{ DEAL : "scopes"
```

### Deal lifecycle

```mermaid
stateDiagram-v2
    [*] --> Open: CaptureLead / CreateDeal (first open stage)
    Open --> Open: MoveDealToStage (open stage, required fields checked)
    Open --> Won: MarkDealWon (final value, won stage)
    Open --> Lost: MarkDealLost (reason, note if required)
    Lost --> Open: ReopenDeal (chosen open stage)
    Won --> [*]
```

| Transition         | Action (Pipelines)                           | Rules                                                                                                                                                                                                         | Side effects                                                                                                                                                                      |
| ------------------ | -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| create             | `CreateDeal(DealData)`                       | Pipeline active; stage = first open stage unless given; contact required                                                                                                                                      | `deal_stage_changes` row; audit; `DealCreated`                                                                                                                                    |
| move (open)        | `MoveDealToStage(deal, stage)`               | Deal open; target stage open, same pipeline, not archived; target stage's `required_fields` filled                                                                                                            | `stage_entered_at`; history row; timeline `pipelines.stage_changed` (counts as contact, #26); audit; `DealStageChanged`                                                           |
| change pipeline    | `MoveDealToPipeline(deal, pipeline, ?stage)` | Deal open; default first open stage of the target                                                                                                                                                             | as move                                                                                                                                                                           |
| won                | `MarkDealWon(deal, value)`                   | Deal open; final value required (decimal >= 0); won stage's required fields filled                                                                                                                            | `value`, `won_at`, `closed_at`, stage = won stage; `CloseOpenTasksFor(deal, 'deal_won')`; timeline; audit `pipelines.deal.won`; `DealWon` (alerts and the invoice trigger listen) |
| lost               | `MarkDealLost(deal, reason, ?note)`          | Deal open; active lost reason required; note required when the reason has `requires_note`                                                                                                                     | `lost_reason_id`, `lost_note`, `lost_at`, `closed_at`; close open tasks; timeline; audit; `DealLost`                                                                              |
| reopen             | `ReopenDeal(deal, stage)`                    | Deal lost; `pipelines.deal.reopen` on the record; target open stage                                                                                                                                           | clears `lost_reason_id`, `lost_note`, `lost_at`, `closed_at`; history; timeline keeps the lost reason; audit; `DealReopened`                                                      |
| owner change       | `ChangeDealOwner(deal, ?user, ?team)`        | `pipelines.deal.assign` on the record; active user; team defaults to the new owner's primary team                                                                                                             | timeline `pipelines.owner_changed`; audit; `DealOwnerChanged`                                                                                                                     |
| stage purpose move | `AdvanceDealToPurpose(deal, purpose)`        | Used by Quotes (`quote_sent`) and Scheduling (`booked`, `job_completed`); moves only forward (target position greater than current) and only open deals; no-op if the pipeline has no stage with that purpose | as move, actor `system`                                                                                                                                                           |

Dragging a card onto a won or lost column opens the won or lost dialog
(#21); the board never moves a deal to a closed stage without it.

## Database schema

> **2026-12-11 - database-engineer - schema reviewed:** confirmed the
> architect's draft, which follows the conventions from the DES-0003 and DES-0005 reviews
> (FKs to `users`/`teams` `restrictOnDelete`, FK columns indexed, no DB
> enums, partial indexes or CHECK constraints, JSON only for unfiltered data,
> UTC, decimals as strings, keys within MySQL's 3,072-byte limit, morph
> aliases, archive instead of delete). Non-behavioural corrections: contact
> scope indexes end with the list sort (`created_at`, `id`) like the deal
> indexes; `tasks` gets (`status`, `due_at`, `id`) for overdue/reminder scans
> and its `created_by` index is widened to match the `owner_id` index (both
> are "own" columns); `activities` subject index ends with `id`; opaque
> identifiers (`lead_sources.public_key`, `lead_submissions.external_id`,
> `tasks.origin_ref`) use `utf8mb4_bin` on MySQL; service-area postcodes
> stored trimmed and upper-cased (ADR-0007 matching rule); explicit defaults
> on booleans and the split `assignment_rules` row; added the notes below
> (board closed columns, NULL-safe sorts, FULLTEXT setup and term
> sanitising, the K5 contributor at S2, escalation scans, pruning,
> millisecond timestamps, key sizes). Behavioural points are left as open
> questions for the user (not applied). Migrations go in each module's
> `Database/Migrations` (plan rows 40, 42, 44, 50, 52, 55, 64).
>
> **2026-12-11 - software-architect - user decisions applied:** the user
> approved the recommended answers to the five behavioural questions from
> the review above (all five are now resolved): (1) manual timeline entries
> (notes and call logs) are soft-deleted with an audited deletion and hidden
> from timelines (K17; adds `activities.deleted_at`, not indexed);
> (2) board cards are ordered by time in stage, with no manual ordering and
> no `position` column in Phase 1 (K20); (3) lead sources get an
> `is_active` switch, `default(false)`, distinct from archiving, and
> activation requires a non-empty field map (K18; adds
> `lead_sources.is_active`); (4) `deals.value` follows TASK-0008's
> install-wide money rule, which must support 3 minor-unit digits; the
> current column is provisional (K19); (5) deleted automation-created tasks
> are not re-created because the soft-deleted row keeps its (`origin`,
> `origin_ref`) key (K16). The two added columns follow the conventions
> above and need no further schema review.

### Contacts (module `contacts`)

| Table      | Column                           | Type                       | Null | Index / FK                                                    | Notes                                                                                                                                                  |
| ---------- | -------------------------------- | -------------------------- | ---- | ------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `contacts` | `id`                             | bigint unsigned increment  | no   | PK                                                            |                                                                                                                                                        |
| `contacts` | `first_name`                     | string(100)                | no   |                                                               | `default('')`                                                                                                                                          |
| `contacts` | `last_name`                      | string(100)                | yes  |                                                               |                                                                                                                                                        |
| `contacts` | `display_name`                   | string(255)                | no   | index (`display_name`, `id`); FULLTEXT (MySQL)                | Set by the Action: name, else email, else phone                                                                                                        |
| `contacts` | `email`                          | string(255)                | yes  |                                                               | As entered                                                                                                                                             |
| `contacts` | `email_normalized`               | string(255)                | yes  | index                                                         | Trimmed, lower-cased (no provider-specific rules such as Gmail dots)                                                                                   |
| `contacts` | `phone`                          | string(40)                 | yes  |                                                               | As entered                                                                                                                                             |
| `contacts` | `phone_e164`                     | string(16)                 | yes  | index                                                         | `giggsey/libphonenumber-for-php` (approved); default region = `platform.business` country, else the locale's region; unparseable numbers leave it null |
| `contacts` | `address_line1`, `address_line2` | string(255)                | yes  |                                                               |                                                                                                                                                        |
| `contacts` | `locality`                       | string(100)                | yes  |                                                               |                                                                                                                                                        |
| `contacts` | `region`                         | string(100)                | yes  |                                                               |                                                                                                                                                        |
| `contacts` | `postcode`                       | string(20)                 | yes  |                                                               |                                                                                                                                                        |
| `contacts` | `country_code`                   | char(2)                    | yes  |                                                               | ISO 3166-1 alpha-2                                                                                                                                     |
| `contacts` | `owner_id`                       | foreignId -> `users.id`    | yes  | index (`owner_id`, `created_at`, `id`); FK `restrictOnDelete` | Scoped record (ADR-0009); index serves own-scope lists newest first                                                                                    |
| `contacts` | `team_id`                        | foreignId -> `teams.id`    | yes  | index (`team_id`, `created_at`, `id`); FK `restrictOnDelete`  |                                                                                                                                                        |
| `contacts` | `merged_into_id`                 | foreignId -> `contacts.id` | yes  | index; FK `restrictOnDelete`                                  | Set on the merged-away contact, which is then soft-deleted; old links redirect                                                                         |
| `contacts` | `created_by`                     | foreignId -> `users.id`    | yes  | index; FK `restrictOnDelete`                                  | Null for captured/imported                                                                                                                             |
| `contacts` | timestamps, `deleted_at`         |                            |      | index (`created_at`, `id`)                                    | Soft delete; deleting is refused while non-deleted deals reference the contact                                                                         |

### Pipelines (module `pipelines`)

| Table             | Column            | Type                        | Null | Index / FK                                                                              | Notes                                                                                                                              |
| ----------------- | ----------------- | --------------------------- | ---- | --------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| `pipelines`       | `id`              | bigint unsigned increment   | no   | PK                                                                                      |                                                                                                                                    |
| `pipelines`       | `key`             | string(64)                  | no   | unique                                                                                  | Slug; pack key or generated from the name; immutable                                                                               |
| `pipelines`       | `name`            | string(100)                 | no   |                                                                                         |                                                                                                                                    |
| `pipelines`       | `position`        | unsigned integer            | no   |                                                                                         | `default(0)`                                                                                                                       |
| `pipelines`       | `is_default`      | boolean                     | no   |                                                                                         | `default(false)`; exactly one, enforced by the Action (no partial unique index)                                                    |
| `pipelines`       | `archived_at`     | timestamp                   | yes  |                                                                                         | Refused while it holds open deals                                                                                                  |
| `pipelines`       | timestamps        |                             |      |                                                                                         |                                                                                                                                    |
| `pipeline_stages` | `id`              | bigint unsigned increment   | no   | PK                                                                                      |                                                                                                                                    |
| `pipeline_stages` | `pipeline_id`     | foreignId -> `pipelines.id` | no   | unique (`pipeline_id`, `key`); index (`pipeline_id`, `position`); FK `restrictOnDelete` |                                                                                                                                    |
| `pipeline_stages` | `key`             | string(64)                  | no   |                                                                                         | Slug within the pipeline; immutable                                                                                                |
| `pipeline_stages` | `name`            | string(100)                 | no   |                                                                                         |                                                                                                                                    |
| `pipeline_stages` | `type`            | string(10)                  | no   |                                                                                         | `StageType`: `open`, `won`, `lost`. Exactly one won and one lost per pipeline, at least one open (Action rules)                    |
| `pipeline_stages` | `purpose`         | string(50)                  | yes  |                                                                                         | Registered stage purpose (`quotes.quote_sent`, `scheduling.booked`, `scheduling.job_completed`); unique per pipeline (Action rule) |
| `pipeline_stages` | `position`        | unsigned integer            | no   |                                                                                         | `default(0)`; won and lost always sort last                                                                                        |
| `pipeline_stages` | `required_fields` | json                        | yes  |                                                                                         | List of field keys required to enter: `value`, `cf.<key>`                                                                          |
| `pipeline_stages` | `archived_at`     | timestamp                   | yes  |                                                                                         | Refused while deals are in the stage (#22)                                                                                         |
| `pipeline_stages` | timestamps        |                             |      |                                                                                         |                                                                                                                                    |
| `lost_reasons`    | `id`              | bigint unsigned increment   | no   | PK                                                                                      |                                                                                                                                    |
| `lost_reasons`    | `key`             | string(64)                  | no   | unique                                                                                  |                                                                                                                                    |
| `lost_reasons`    | `label`           | string(100)                 | no   |                                                                                         |                                                                                                                                    |
| `lost_reasons`    | `requires_note`   | boolean                     | no   |                                                                                         | `default(false)`; "Other (note required)"                                                                                          |
| `lost_reasons`    | `position`        | unsigned integer            | no   |                                                                                         | `default(0)`                                                                                                                       |
| `lost_reasons`    | `archived_at`     | timestamp                   | yes  |                                                                                         |                                                                                                                                    |
| `lost_reasons`    | timestamps        |                             |      |                                                                                         |                                                                                                                                    |

| Table                | Column                           | Type                              | Null | Index / FK                                                                 | Notes                                                                                                                                                                              |
| -------------------- | -------------------------------- | --------------------------------- | ---- | -------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `deals`              | `id`                             | bigint unsigned increment         | no   | PK                                                                         |                                                                                                                                                                                    |
| `deals`              | `title`                          | string(255)                       | no   | FULLTEXT (MySQL)                                                           | Default "<contact display name> - <source name>"                                                                                                                                   |
| `deals`              | `contact_id`                     | foreignId -> `contacts.id`        | no   | index (`contact_id`, `status`); FK `restrictOnDelete`                      |                                                                                                                                                                                    |
| `deals`              | `pipeline_id`                    | foreignId -> `pipelines.id`       | no   | index (`pipeline_id`, `status`, `created_at`, `id`); FK `restrictOnDelete` |                                                                                                                                                                                    |
| `deals`              | `stage_id`                       | foreignId -> `pipeline_stages.id` | no   | index (`stage_id`, `stage_entered_at`, `id`); FK `restrictOnDelete`        | Board column query                                                                                                                                                                 |
| `deals`              | `status`                         | string(10)                        | no   | index (`status`, `created_at`, `id`); index (`status`, `closed_at`)        | `DealStatus` = stage type (K4)                                                                                                                                                     |
| `deals`              | `value`                          | decimal(15, 2)                    | yes  |                                                                            | **Provisional, replaced by TASK-0008's money rule** (K19; must support 3 minor-unit digits). Expected value; final value when won. Install currency (`platform.regional.currency`) |
| `deals`              | `priority`                       | string(10)                        | no   |                                                                            | `DealPriority`: `low`, `normal`, `high`; `default('normal')`                                                                                                                       |
| `deals`              | `owner_id`                       | foreignId -> `users.id`           | yes  | index (`owner_id`, `status`, `created_at`, `id`); FK `restrictOnDelete`    | Null = unassigned queue                                                                                                                                                            |
| `deals`              | `team_id`                        | foreignId -> `teams.id`           | yes  | index (`team_id`, `status`, `created_at`, `id`); FK `restrictOnDelete`     |                                                                                                                                                                                    |
| `deals`              | `stage_entered_at`               | datetime                          | no   |                                                                            |                                                                                                                                                                                    |
| `deals`              | `first_contacted_at`             | datetime                          | yes  |                                                                            | First activity that counts as contact (#26, #61)                                                                                                                                   |
| `deals`              | `last_activity_at`               | datetime                          | yes  |                                                                            | Sortable list column                                                                                                                                                               |
| `deals`              | `won_at`, `lost_at`, `closed_at` | datetime                          | yes  |                                                                            | `closed_at` = won or lost time                                                                                                                                                     |
| `deals`              | `lost_reason_id`                 | foreignId -> `lost_reasons.id`    | yes  | index; FK `restrictOnDelete`                                               |                                                                                                                                                                                    |
| `deals`              | `lost_note`                      | string(1000)                      | yes  |                                                                            |                                                                                                                                                                                    |
| `deals`              | `created_by`                     | foreignId -> `users.id`           | yes  | index; FK `restrictOnDelete`                                               | Null for captured/imported                                                                                                                                                         |
| `deals`              | timestamps, `deleted_at`         |                                   |      |                                                                            | Soft delete                                                                                                                                                                        |
| `deal_stage_changes` | `id`                             | bigint unsigned increment         | no   | PK                                                                         |                                                                                                                                                                                    |
| `deal_stage_changes` | `deal_id`                        | foreignId -> `deals.id`           | no   | index (`deal_id`, `id`); FK `restrictOnDelete`                             |                                                                                                                                                                                    |
| `deal_stage_changes` | `from_stage_id`                  | foreignId -> `pipeline_stages.id` | yes  | index; FK `restrictOnDelete`                                               | Null on creation                                                                                                                                                                   |
| `deal_stage_changes` | `to_stage_id`                    | foreignId -> `pipeline_stages.id` | no   | index (`to_stage_id`, `changed_at`); FK `restrictOnDelete`                 |                                                                                                                                                                                    |
| `deal_stage_changes` | `changed_by`                     | foreignId -> `users.id`           | yes  | index; FK `restrictOnDelete`                                               | Null for system                                                                                                                                                                    |
| `deal_stage_changes` | `changed_at`                     | datetime                          | no   |                                                                            |                                                                                                                                                                                    |

### Leads (module `leads`)

| Table                    | Column                                                 | Type                               | Null | Index / FK                                                                                     | Notes                                                                                                                                                                                        |
| ------------------------ | ------------------------------------------------------ | ---------------------------------- | ---- | ---------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `lead_sources`           | `id`                                                   | bigint unsigned increment          | no   | PK                                                                                             |                                                                                                                                                                                              |
| `lead_sources`           | `key`                                                  | string(64)                         | no   | unique                                                                                         | Slug                                                                                                                                                                                         |
| `lead_sources`           | `name`                                                 | string(100)                        | no   |                                                                                                | Shown as "source"                                                                                                                                                                            |
| `lead_sources`           | `type`                                                 | string(20)                         | no   |                                                                                                | `SourceType`: `form`, `ad_platform`, `manual`, `import`                                                                                                                                      |
| `lead_sources`           | `public_key`                                           | string(64)                         | yes  | unique                                                                                         | Form key used by the endpoint and embed script (random, rotatable); `utf8mb4_bin` on MySQL                                                                                                   |
| `lead_sources`           | `pipeline_id`                                          | foreignId -> `pipelines.id`        | yes  | index; FK `restrictOnDelete`                                                                   | Target pipeline; null = default pipeline                                                                                                                                                     |
| `lead_sources`           | `field_map`                                            | json                               | yes  |                                                                                                | Incoming field -> target (`contact.first_name`, `deal.title`, `cf.<key>`, `attribution.utm_source`, `message`)                                                                               |
| `lead_sources`           | `options`                                              | json                               | yes  |                                                                                                | Captcha on/off, honeypot field name, allowed origins, success redirect, default tags, default channel                                                                                        |
| `lead_sources`           | `is_active`                                            | boolean                            | no   |                                                                                                | `default(false)`; admin on/off switch (K18). Seeds set it explicitly (`manual`, `import` true; `website` false). Activation of `form`/`ad_platform` sources requires a non-empty `field_map` |
| `lead_sources`           | `archived_at`                                          | timestamp                          | yes  |                                                                                                | Archived sources reject submissions like inactive ones                                                                                                                                       |
| `lead_sources`           | timestamps                                             |                                    |      |                                                                                                |                                                                                                                                                                                              |
| `lead_submissions`       | `id`                                                   | bigint unsigned increment          | no   | PK                                                                                             | Every inbound attempt (form, ad platform, manual, import row)                                                                                                                                |
| `lead_submissions`       | `source_id`                                            | foreignId -> `lead_sources.id`     | no   | unique (`source_id`, `external_id`); index (`source_id`, `received_at`); FK `restrictOnDelete` | Idempotency for ad-platform leads (several NULL `external_id` allowed)                                                                                                                       |
| `lead_submissions`       | `external_id`                                          | string(191)                        | yes  |                                                                                                | Provider lead id; `utf8mb4_bin` on MySQL                                                                                                                                                     |
| `lead_submissions`       | `status`                                               | string(20)                         | no   | index (`status`, `received_at`)                                                                | `SubmissionStatus`: `pending`, `created`, `attached`, `rejected_spam`, `rejected_invalid`, `failed`                                                                                          |
| `lead_submissions`       | `deal_id`                                              | foreignId -> `deals.id`            | yes  | index; FK `restrictOnDelete`                                                                   | Created or attached deal                                                                                                                                                                     |
| `lead_submissions`       | `payload`                                              | json                               | no   |                                                                                                | Received fields after redaction of captcha tokens                                                                                                                                            |
| `lead_submissions`       | `rejection`                                            | string(255)                        | yes  |                                                                                                | Reason for rejected/failed                                                                                                                                                                   |
| `lead_submissions`       | `ip_address`                                           | string(45)                         | yes  |                                                                                                |                                                                                                                                                                                              |
| `lead_submissions`       | `user_agent`                                           | string(255)                        | yes  |                                                                                                |                                                                                                                                                                                              |
| `lead_submissions`       | `received_at`                                          | datetime                           | no   |                                                                                                | Rejected rows pruned after 30 days, others after 365 days (`model:prune`)                                                                                                                    |
| `lead_submissions`       | `processed_at`                                         | datetime                           | yes  |                                                                                                |                                                                                                                                                                                              |
| `lead_attributions`      | `id`                                                   | bigint unsigned increment          | no   | PK                                                                                             | First touch of the deal (1:1)                                                                                                                                                                |
| `lead_attributions`      | `deal_id`                                              | foreignId -> `deals.id`            | no   | unique; FK `restrictOnDelete`                                                                  |                                                                                                                                                                                              |
| `lead_attributions`      | `source_id`                                            | foreignId -> `lead_sources.id`     | no   | index (`source_id`, `deal_id`); FK `restrictOnDelete`                                          |                                                                                                                                                                                              |
| `lead_attributions`      | `channel`                                              | string(50)                         | no   | index (`channel`, `deal_id`)                                                                   | Channel key (K10)                                                                                                                                                                            |
| `lead_attributions`      | `utm_source`, `utm_medium`, `utm_campaign`             | string(255)                        | yes  | index (`utm_campaign`, `deal_id`)                                                              | Filterable                                                                                                                                                                                   |
| `lead_attributions`      | `utm_term`, `utm_content`                              | string(255)                        | yes  |                                                                                                |                                                                                                                                                                                              |
| `lead_attributions`      | `referrer`, `landing_page`                             | text                               | yes  |                                                                                                | URLs can exceed index limits; not filtered                                                                                                                                                   |
| `lead_attributions`      | `click_ids`                                            | json                               | yes  |                                                                                                | `{gclid, gbraid, wbraid, fbclid, msclkid, ttclid, ...}`; the channel captures "paid"                                                                                                         |
| `lead_attributions`      | `campaign_id`, `adset_id`, `ad_id`, `form_external_id` | string(100)                        | yes  |                                                                                                |                                                                                                                                                                                              |
| `lead_attributions`      | `campaign_name`                                        | string(255)                        | yes  | index (`campaign_name`, `deal_id`)                                                             | #9 filter                                                                                                                                                                                    |
| `lead_attributions`      | `adset_name`, `ad_name`, `form_name`                   | string(255)                        | yes  |                                                                                                | Shown and filterable (`LIKE`, small sets)                                                                                                                                                    |
| `lead_attributions`      | `postcode`                                             | string(20)                         | yes  |                                                                                                | Service location used for the area check                                                                                                                                                     |
| `lead_attributions`      | `locality`                                             | string(100)                        | yes  |                                                                                                |                                                                                                                                                                                              |
| `lead_attributions`      | `service_area_id`                                      | foreignId -> `service_areas.id`    | yes  | index; FK `restrictOnDelete`                                                                   | Matched zone (assignment "by zone")                                                                                                                                                          |
| `lead_attributions`      | `out_of_area`                                          | boolean                            | no   | index (`out_of_area`, `deal_id`)                                                               | #6 filter; false when no areas are configured                                                                                                                                                |
| `lead_attributions`      | `escalated_at`                                         | datetime                           | yes  |                                                                                                | Escalation fired (once per deal, #26)                                                                                                                                                        |
| `lead_attributions`      | `captured_at`                                          | datetime                           | no   |                                                                                                |                                                                                                                                                                                              |
| `channel_rules`          | `id`                                                   | bigint unsigned increment          | no   | PK                                                                                             |                                                                                                                                                                                              |
| `channel_rules`          | `key`                                                  | string(64)                         | no   | unique                                                                                         |                                                                                                                                                                                              |
| `channel_rules`          | `name`                                                 | string(100)                        | no   |                                                                                                |                                                                                                                                                                                              |
| `channel_rules`          | `position`                                             | unsigned integer                   | no   |                                                                                                | `default(0)`; first match wins                                                                                                                                                               |
| `channel_rules`          | `conditions`                                           | json                               | no   |                                                                                                | Evaluated in PHP: click-id present, `utm_medium` in, `utm_source` in, referrer domain in, source type is, no referrer and no UTM                                                             |
| `channel_rules`          | `channel`                                              | string(50)                         | no   |                                                                                                | Channel key from `leads.channels`                                                                                                                                                            |
| `channel_rules`          | `is_active`                                            | boolean                            | no   |                                                                                                | `default(true)`                                                                                                                                                                              |
| `channel_rules`          | timestamps                                             |                                    |      |                                                                                                |                                                                                                                                                                                              |
| `service_areas`          | `id`                                                   | bigint unsigned increment          | no   | PK                                                                                             | A zone                                                                                                                                                                                       |
| `service_areas`          | `key`                                                  | string(64)                         | no   | unique                                                                                         |                                                                                                                                                                                              |
| `service_areas`          | `name`                                                 | string(100)                        | no   |                                                                                                |                                                                                                                                                                                              |
| `service_areas`          | `archived_at`                                          | timestamp                          | yes  |                                                                                                |                                                                                                                                                                                              |
| `service_areas`          | timestamps                                             |                                    |      |                                                                                                |                                                                                                                                                                                              |
| `service_area_locations` | `id`                                                   | bigint unsigned increment          | no   | PK                                                                                             |                                                                                                                                                                                              |
| `service_area_locations` | `service_area_id`                                      | foreignId -> `service_areas.id`    | no   | index; FK `cascadeOnDelete`                                                                    | Rows are configuration, replaced as a set by the admin                                                                                                                                       |
| `service_area_locations` | `postcode`                                             | string(20)                         | yes  | index (`postcode`)                                                                             | Exact match; stored trimmed and upper-cased, and `MatchServiceArea` normalises the input the same way (ADR-0007); the admin UI expands numeric ranges ("2000-2234") into rows                |
| `service_area_locations` | `locality_normalized`                                  | string(100)                        | yes  | index (`locality_normalized`)                                                                  | Lower-cased, trimmed                                                                                                                                                                         |
| `assignment_rules`       | `id`                                                   | bigint unsigned increment          | no   | PK                                                                                             |                                                                                                                                                                                              |
| `assignment_rules`       | `key`                                                  | string(64)                         | no   | unique                                                                                         |                                                                                                                                                                                              |
| `assignment_rules`       | `name`                                                 | string(100)                        | no   |                                                                                                |                                                                                                                                                                                              |
| `assignment_rules`       | `position`                                             | unsigned integer                   | no   |                                                                                                | `default(0)`; first match wins                                                                                                                                                               |
| `assignment_rules`       | `conditions`                                           | json                               | no   |                                                                                                | Any of: pipeline ids, source ids, service area ids, channel keys (empty = always)                                                                                                            |
| `assignment_rules`       | `strategy`                                             | string(20)                         | no   |                                                                                                | `AssignmentStrategy`: `round_robin`, `fixed`                                                                                                                                                 |
| `assignment_rules`       | `team_id`                                              | foreignId -> `teams.id`            | yes  | index; FK `restrictOnDelete`                                                                   | Team to set; null = assignee's primary team                                                                                                                                                  |
| `assignment_rules`       | `last_assigned_user_id`                                | foreignId -> `users.id`            | yes  | index; FK `restrictOnDelete`                                                                   | Round-robin pointer, updated under `lockForUpdate` on the rule row                                                                                                                           |
| `assignment_rules`       | `is_active`                                            | boolean                            | no   |                                                                                                | `default(true)`                                                                                                                                                                              |
| `assignment_rules`       | `archived_at`                                          | timestamp                          | yes  |                                                                                                |                                                                                                                                                                                              |
| `assignment_rules`       | timestamps                                             |                                    |      |                                                                                                |                                                                                                                                                                                              |
| `assignment_rule_users`  | `id`                                                   | bigint unsigned increment          | no   | PK                                                                                             |                                                                                                                                                                                              |
| `assignment_rule_users`  | `assignment_rule_id`                                   | foreignId -> `assignment_rules.id` | no   | unique (`assignment_rule_id`, `user_id`); FK `cascadeOnDelete`                                 |                                                                                                                                                                                              |
| `assignment_rule_users`  | `user_id`                                              | foreignId -> `users.id`            | no   | index; FK `restrictOnDelete`                                                                   |                                                                                                                                                                                              |
| `assignment_rule_users`  | `position`                                             | unsigned integer                   | no   |                                                                                                | `default(0)`; rotation order                                                                                                                                                                 |

### Activities (module `activities`)

| Table        | Column                   | Type                       | Null | Index / FK                                                            | Notes                                                                                                                                         |
| ------------ | ------------------------ | -------------------------- | ---- | --------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| `activities` | `id`                     | bigint unsigned increment  | no   | PK                                                                    | Timeline entries; append-only except manual entries (notes edited by their author; notes and call logs soft-deleted, K17)                     |
| `activities` | `type`                   | string(64)                 | no   |                                                                       | Timeline entry type key (registry), for example `activities.note`, `pipelines.stage_changed`                                                  |
| `activities` | `subject_type`           | string(100)                | no   | index (`subject_type`, `subject_id`, `id`)                            | Where it happened (morph alias)                                                                                                               |
| `activities` | `subject_id`             | bigint unsigned            | no   |                                                                       |                                                                                                                                               |
| `activities` | `context_type`           | string(100)                | yes  | index (`context_type`, `context_id`, `occurred_at`, `id`)             | The worked record whose timeline shows it (K7), usually `pipelines.deal`                                                                      |
| `activities` | `context_id`             | bigint unsigned            | yes  |                                                                       |                                                                                                                                               |
| `activities` | `contact_id`             | foreignId -> `contacts.id` | yes  | index (`contact_id`, `occurred_at`, `id`); FK `restrictOnDelete`      | Contact timeline                                                                                                                              |
| `activities` | `actor_id`               | foreignId -> `users.id`    | yes  | index; FK `restrictOnDelete`                                          | Null for system/customer                                                                                                                      |
| `activities` | `occurred_at`            | datetime(3)                | no   |                                                                       | Model `$dateFormat = 'Y-m-d H:i:s.v'` (as `audit_logs`), else milliseconds are dropped                                                        |
| `activities` | `summary`                | string(255)                | no   |                                                                       | One line, rendered at write time                                                                                                              |
| `activities` | `body`                   | text                       | yes  |                                                                       | Note text or call notes (plain text with line breaks; no HTML)                                                                                |
| `activities` | `properties`             | json                       | yes  |                                                                       | Type data: call direction/outcome/duration, from/to stage, message id                                                                         |
| `activities` | `counts_as_contact`      | boolean                    | no   |                                                                       | `default(false)`; sets first-response time (#26, #61)                                                                                         |
| `activities` | timestamps, `deleted_at` |                            |      |                                                                       | Soft delete for manual entries only (K17); deleted entries are hidden from timelines; `deleted_at` stays out of the indexes (residual filter) |
| `tasks`      | `id`                     | bigint unsigned increment  | no   | PK                                                                    |                                                                                                                                               |
| `tasks`      | `title`                  | string(255)                | no   |                                                                       |                                                                                                                                               |
| `tasks`      | `type`                   | string(30)                 | no   |                                                                       | Key from setting `activities.task_types` (default call, email, message, site_visit, other)                                                    |
| `tasks`      | `description`            | text                       | yes  |                                                                       |                                                                                                                                               |
| `tasks`      | `due_at`                 | datetime                   | yes  |                                                                       | UTC; for date-only tasks the end of that day in the install timezone                                                                          |
| `tasks`      | `due_has_time`           | boolean                    | no   |                                                                       | `default(false)`                                                                                                                              |
| `tasks`      | `status`                 | string(12)                 | no   | index (`status`, `due_at`, `id`)                                      | `TaskStatus`: `open`, `completed`, `cancelled`; index serves `.all` overdue lists and due/overdue scans across users                          |
| `tasks`      | `owner_id`               | foreignId -> `users.id`    | no   | index (`owner_id`, `status`, `due_at`, `id`); FK `restrictOnDelete`   | Assignee; "My tasks", overdue, daily agenda                                                                                                   |
| `tasks`      | `team_id`                | foreignId -> `teams.id`    | yes  | index (`team_id`, `status`, `due_at`, `id`); FK `restrictOnDelete`    | Context deal's team, else assignee's primary team                                                                                             |
| `tasks`      | `context_type`           | string(100)                | yes  | index (`context_type`, `context_id`, `status`)                        | Linked record (deal)                                                                                                                          |
| `tasks`      | `context_id`             | bigint unsigned            | yes  |                                                                       |                                                                                                                                               |
| `tasks`      | `contact_id`             | foreignId -> `contacts.id` | yes  | index; FK `restrictOnDelete`                                          |                                                                                                                                               |
| `tasks`      | `origin`                 | string(100)                | yes  | unique (`origin`, `origin_ref`)                                       | Automation idempotency, for example `quotes.follow_up` + `quote:15:day:3`                                                                     |
| `tasks`      | `origin_ref`             | string(191)                | yes  |                                                                       | `utf8mb4_bin` on MySQL; soft-deleted tasks keep their key on purpose, so a deleted automation task is not re-created (K16)                    |
| `tasks`      | `completed_at`           | datetime                   | yes  |                                                                       |                                                                                                                                               |
| `tasks`      | `completed_by`           | foreignId -> `users.id`    | yes  | index; FK `restrictOnDelete`                                          |                                                                                                                                               |
| `tasks`      | `cancel_reason`          | string(50)                 | yes  |                                                                       | `deal_won`, `deal_lost`, `manual`                                                                                                             |
| `tasks`      | `created_by`             | foreignId -> `users.id`    | yes  | index (`created_by`, `status`, `due_at`, `id`); FK `restrictOnDelete` | Also an "own" column, so creators see tasks they assigned; mirrors the `owner_id` index so `owner_id = ? OR created_by = ?` can use both      |
| `tasks`      | timestamps, `deleted_at` |                            |      |                                                                       | Soft delete                                                                                                                                   |

### Import and export runs (module `platform`, A1, #14)

| Table         | Column                                                                             | Type                      | Null | Index / FK                                          | Notes                                                                         |
| ------------- | ---------------------------------------------------------------------------------- | ------------------------- | ---- | --------------------------------------------------- | ----------------------------------------------------------------------------- |
| `import_runs` | `id`                                                                               | bigint unsigned increment | no   | PK                                                  |                                                                               |
| `import_runs` | `importer`                                                                         | string(100)               | no   |                                                     | Registered importer key, for example `leads.deals`, `contacts.contacts`       |
| `import_runs` | `status`                                                                           | string(20)                | no   |                                                     | `pending`, `mapping`, `queued`, `running`, `completed`, `failed`, `cancelled` |
| `import_runs` | `file_path`                                                                        | string(255)               | no   |                                                     | Private disk                                                                  |
| `import_runs` | `original_filename`                                                                | string(255)               | no   |                                                     |                                                                               |
| `import_runs` | `mapping`                                                                          | json                      | yes  |                                                     | Column -> field key                                                           |
| `import_runs` | `options`                                                                          | json                      | yes  |                                                     | Source, pipeline, default owner, update existing contacts (yes/no)            |
| `import_runs` | `total_rows`, `processed_rows`, `created_count`, `updated_count`, `rejected_count` | unsigned integer          | no   |                                                     | `default(0)`; `processed_rows` is the resume checkpoint                       |
| `import_runs` | `report_path`                                                                      | string(255)               | yes  |                                                     | Error/row report CSV                                                          |
| `import_runs` | `started_by`                                                                       | foreignId -> `users.id`   | no   | index (`started_by`, `id`); FK `restrictOnDelete`   |                                                                               |
| `import_runs` | `started_at`, `finished_at`                                                        | datetime                  | yes  |                                                     |                                                                               |
| `import_runs` | timestamps                                                                         |                           |      |                                                     |                                                                               |
| `export_runs` | `id`                                                                               | bigint unsigned increment | no   | PK                                                  |                                                                               |
| `export_runs` | `exporter`                                                                         | string(100)               | no   |                                                     | Registered exporter key = list key                                            |
| `export_runs` | `status`                                                                           | string(20)                | no   |                                                     | `queued`, `running`, `completed`, `failed`                                    |
| `export_runs` | `filters`, `columns`                                                               | json                      | no   |                                                     | Snapshot of the list state (DES-0005 format)                                  |
| `export_runs` | `row_count`                                                                        | unsigned integer          | no   |                                                     | `default(0)`                                                                  |
| `export_runs` | `file_path`                                                                        | string(255)               | yes  |                                                     | Private disk                                                                  |
| `export_runs` | `requested_by`                                                                     | foreignId -> `users.id`   | no   | index (`requested_by`, `id`); FK `restrictOnDelete` |                                                                               |
| `export_runs` | `expires_at`                                                                       | datetime                  | yes  |                                                     | Files deleted after 7 days                                                    |
| `export_runs` | `finished_at`                                                                      | datetime                  | yes  |                                                     |                                                                               |
| `export_runs` | timestamps                                                                         |                           |      |                                                     |                                                                               |

**Morph aliases** (enforced map, DES-0003): `contacts.contact`,
`pipelines.deal`, `pipelines.pipeline`, `pipelines.stage`,
`pipelines.lost_reason`, `leads.source`, `leads.channel_rule`,
`leads.service_area`, `leads.assignment_rule`, `activities.activity`,
`activities.task`, `platform.import_run`, `platform.export_run`.

**FULLTEXT** indexes are created only on MySQL (`$table->fullText()` inside a
driver check); SQLite uses the `LIKE` path of the search class.

**Schema notes** (database-engineer review, for the M1 migration and query
tasks):

| Topic                    | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| FULLTEXT setup           | Create each FULLTEXT index in the migration that creates the table (adding the first one to a populated InnoDB table rebuilds it). InnoDB skips terms shorter than `innodb_ft_min_token_size` (3) and stopwords, so `FullTextSearch` sends shorter terms to an indexed prefix `LIKE 'term%'` on `display_name`/`title`. Boolean-mode operators (`+ - < > ( ) ~ * " @`) are stripped from user terms before adding the trailing `*`; an email typed into search would otherwise be a syntax error (`@`). |
| Board closed columns     | Won and lost columns filter on `stage_entered_at >= now - closed_days_shown` (equal to `closed_at` for a deal in a closed stage), so the (`stage_id`, `stage_entered_at`, `id`) index gives a range instead of reading every deal ever won. Column counts and sums group by `stage_id` within the pipeline with the same bound for closed stages.                                                                                                                                                       |
| Scope filters            | `own` uses the `owner_id` composite indexes. `team` is `owner_id = ? OR team_id IN (...)`; MySQL may combine both indexes (index merge) or scan the status index; fine at S1, checked with `EXPLAIN` in plan row 108. Soft-deleted rows (`deleted_at`) are rare (merged contacts, deleted deals), so `deleted_at IS NULL` stays a residual filter and is not added to the indexes.                                                                                                                      |
| Contact contributor (K5) | At S1 the correlated `EXISTS (deals ... contact_id = contacts.id AND deal scope)` uses `deals (contact_id, status)`. If contact lists for `own`/`team` users get slow at S2, the contributor switches to an id-set form (`contacts.id IN (SELECT contact_id FROM deals WHERE <deal scope>)`) driven by the deal scope indexes; same result.                                                                                                                                                             |
| NULL-safe sorts          | Cursor pagination cannot compare NULLs. Sorts on nullable columns (`value`, `last_activity_at`, `first_contacted_at`, `closed_at`, `tasks.due_at`) use the DES-0005 technique: an aliased empty flag plus the `COALESCE`d value, then `id`. Unsorted indexes are fine at S1-S2 volumes for these optional sorts.                                                                                                                                                                                        |
| Money                    | `deals.value` is read and written as a string, never float; sums in SQL return strings and are formatted with the install currency. Its precision (currently `decimal(15, 2)` with the `decimal:2` cast) is provisional: TASK-0008's install-wide money rule replaces it and must support currencies with 3 minor-unit digits (K19, user decision 2026-12-11).                                                                                                                                          |
| Timed queries            | Any escalation or reminder scan (DES-0008) is bounded on both sides of its time column so it reads a small range: deals by (`status`, `created_at`, `id`) for open, uncontacted deals; tasks by (`status`, `due_at`, `id`). `lead_attributions.escalated_at` is not indexed and is checked per candidate.                                                                                                                                                                                               |
| Opaque identifiers       | `public_key`, `external_id` and `origin_ref` use `utf8mb4_bin` on MySQL only (SQLite has no such collation), so comparisons are exact on both engines; under `utf8mb4_unicode_ci` mixed-case random keys could collide.                                                                                                                                                                                                                                                                                 |
| Pruning                  | `lead_submissions` uses `MassPrunable`, which deletes in chunks (`model:prune` runs daily), so one statement never removes a spam burst of millions of rows. `export_runs` file cleanup reads the small table without an index.                                                                                                                                                                                                                                                                         |
| Morph aliases            | Any model used as an activity `subject`/`context` or audit subject needs an alias in the map; if `leads.captured` entries use the submission as subject, add `leads.submission` (pruned submissions leave a dangling `subject_id`, which is acceptable because there is no FK).                                                                                                                                                                                                                         |
| Key sizes                | Widest keys: `tasks` (`origin`, `origin_ref`) 1,164 bytes, `contacts` (`display_name`, `id`) 1,028, `lead_attributions` 255-character indexes 1,028, `lead_submissions` (`source_id`, `external_id`) 772; all below 3,072.                                                                                                                                                                                                                                                                              |
| Growth                   | Per deal: about 1 attribution, 3-6 stage changes, 10-30 activities and a few tasks. At S2 (hundreds of thousands of deals) `activities` reaches millions of rows; its two timeline indexes end with (`occurred_at`, `id`) for cursor pagination, so pages stay index range scans. No partitioning (DES-0003 audit note applies).                                                                                                                                                                        |

## Application structure

### Module surfaces (additions to DES-0001)

| Module     | Actions                                                                                                                                                                                                             | Contracts / registries                                                        | Queries                                                |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------- | ------------------------------------------------------ |
| Contacts   | `FindOrCreateContact(ContactData)`, `CreateContact`, `UpdateContact`, `MergeContacts(survivor, loser, choices)`, `DeleteContact`                                                                                    | `ContactMergeParticipant`, `ContactAccessContributor` (K5), `PhoneNormalizer` | `ContactSearch`, `DuplicateCandidates`                 |
| Pipelines  | `CreateDeal`, `UpdateDeal`, `MoveDealToStage`, `MoveDealToPipeline`, `AdvanceDealToPurpose`, `ChangeDealOwner`, `MarkDealWon`, `MarkDealLost`, `ReopenDeal`, `DeleteDeal`, pipeline/stage/lost-reason admin Actions | `StagePurposeRegistry` (purposes registered by Quotes and Scheduling)         | `DealSearch`, `BoardColumns`, `DealsForContact`        |
| Leads      | `CaptureLead(LeadSubmission)`, `ReceiveFormSubmission`, `AssignLead`, `DeriveChannel`, `MatchServiceArea`, admin Actions for sources, channel rules, service areas and assignment rules                             | `AdLeadSource`, `CaptchaVerifier` (DES-0004)                                  | `ServiceAreaLookup`, `AttributionForDeal`              |
| Activities | `RecordTimelineEntry(TimelineEntry)`, `AddNote`, `UpdateNote`, `DeleteNote`, `LogCall`, `DeleteCallLog`, `CreateTask`, `UpdateTask`, `CompleteTask`, `CancelTask`, `CloseOpenTasksFor(context, reason)`             | `TimelineEntryTypeRegistry`                                                   | `Timeline`, `MyTasks`, `OverdueTasks`, `AgendaForUser` |
| Platform   | `StartImport`, `RunImport` (job), `QueueListExport`                                                                                                                                                                 | `SearchProviderRegistry` (new), `Importer`, `Exporter`                        | `FullTextSearch` (engine-aware helper)                 |

Each scoped model implements `Contracts\HasVisibility` with the
`AppliesVisibility` trait (DES-0003): `Contact` (owner_id; team_id),
`Deal` (owner_id; team_id), `Task` (owner_id and created_by; team_id).
`Contact` adds the contributor check (K5); Pipelines registers a contributor
that adds `OR EXISTS (deals visible to the user with this contact_id)`.

### Lead capture (K8, K9)

```mermaid
sequenceDiagram
  participant W as Website / embed script
  participant E as Leads capture endpoint
  participant Q as Queue (default)
  participant L as CaptureLead
  participant C as Contacts
  participant P as Pipelines
  participant A as Activities
  W->>E: POST /capture/{publicKey} (fields, UTM, click ids, captcha)
  E->>E: unknown, inactive or archived key? -> 404 (no row). Origin allowed? honeypot, rate limit, captcha (CaptchaVerifier)
  E->>E: lead_submissions row (pending | rejected_*)
  E-->>W: 202 (or redirect to success URL)
  E->>Q: ProcessLeadSubmission (afterCommit)
  Q->>L: CaptureLead(LeadSubmission)
  L->>C: FindOrCreateContact (email_normalized, then phone_e164)
  L->>P: open deal for contact in pipeline within window? attach : CreateDeal
  L->>L: lead_attributions (DeriveChannel, MatchServiceArea), custom fields, tags
  L->>P: AssignLead -> ChangeDealOwner
  L->>A: RecordTimelineEntry leads.captured / leads.resubmitted
  L-->>Q: after commit: LeadCaptured(dealId, submissionId, isNewDeal)
```

**Inactive or archived sources (K18):** the public endpoint answers an
unknown, inactive or archived form key with `404` and a JSON message
"Form not found.", creates no `lead_submissions` row and no lead (the REQ-0001
#1/#2 rule for an invalid key); the embed script for such a key renders
nothing. Ad-platform and import submissions for an inactive source are
stored as `rejected_invalid` with the reason "source inactive", so a
provider lead is never lost silently and can be seen in the inbound log.

`CaptureLead` runs in one transaction; it is idempotent by
(`source_id`, `external_id`) when an external id exists. Contact matching:
email match first, then phone; if email and phone match two different
contacts, the email match wins and a `contacts.possible_duplicate` timeline
entry is recorded. Existing contact fields are filled only where empty
(captures never overwrite edited data); since 2026-12-28 only by staff and
imports: a form or ad platform shows the details on the timeline instead
([REV-0022](../reviews/REV-0022-task-0083-security-m1.md)). Manual entry (`pipelines.deal.create`)
uses the same Action with the `manual` source; per #14 the creator becomes
owner unless "apply assignment rules" is chosen. The deal's title,
custom fields (`cf.<key>` from the field map) and tags come from the
submission.

**Assignment (#17):** ordered active rules, first match wins.
`round_robin` picks the next active (not deactivated) user after
`last_assigned_user_id` in `position` order under `lockForUpdate`; `fixed`
uses the single listed user. No match: settings
`leads.assignment.default_owner_id` and `default_team_id`; both null leaves
the deal unassigned (visible to `.team`/`.all` scopes of that team and to
`.all`). Reassignment by escalation calls the same engine excluding the
current owner.

**Channel rules (K10):** settings group `leads.channels` holds the channel
list (`key`, `label`, `group` paid/organic/direct/referral/other). Core
defaults (DES-0006 `core` pack): `paid_search` (gclid/gbraid/wbraid/msclkid
or `utm_medium` in cpc/ppc/paid_search), `paid_social` (fbclid/ttclid or
`utm_medium` in paid_social/cpm, and every `ad_platform` source),
`email`, `organic_social` (referrer social domains), `organic_search`
(referrer search domains), `referral` (other referrer), `direct` (nothing).

**Service areas (#6):** match `postcode` exactly, else `locality_normalized`;
no areas configured means nothing is flagged.

### Timeline and tasks

- `TimelineEntryTypeRegistry`: key, label, icon key, `countsAsContact`,
  display component key. Phase 1 types: `activities.note`,
  `activities.call`, `activities.task_completed`, `pipelines.stage_changed`,
  `pipelines.owner_changed`, `pipelines.won`, `pipelines.lost`,
  `pipelines.reopened`, `leads.captured`, `leads.resubmitted`,
  `contacts.merged`, `contacts.possible_duplicate`; Communications, Quotes,
  Scheduling and Billing add theirs in M2.
- **First response:** Activities dispatches `ActivityLogged` (ids, type,
  context, `counts_as_contact`) after commit; a Pipelines listener sets
  `first_contacted_at` when null (one conditional `UPDATE ... WHERE
  first_contacted_at IS NULL`) and `last_activity_at`.
- Viewing a timeline requires view access to the context record (deal) or
  the contact; entries carry no scope of their own.
- Notes and call logs (K17): the author edits their own notes and deletes
  their own notes and call logs; `activities.note.manage` allows both on
  any entry. Call logs cannot be edited (corrections as a new note).
  Deletion is a soft delete through `DeleteNote` / `DeleteCallLog`, audited
  (`RecordsAudit` on the `Activity` model for manual entries: event
  `activities.activity.deleted` with type, summary and body in the diff);
  timelines exclude deleted entries. Deleting a call log does not reset
  `first_contacted_at`. System entries cannot be deleted.
- Tasks created by automation carry (`origin`, `origin_ref`); deleting one
  is a soft delete that keeps the key, so the automation step that created
  it never re-creates it (K16, intended behaviour). Deleted tasks are not
  restorable from the UI in Phase 1; the user creates a new manual task if
  needed.
- Tasks: overdue = `status = open AND due_at < now`; "My tasks" groups
  overdue, today, upcoming in the install timezone. Completing a task
  records `activities.task_completed` on the context timeline (counts as
  contact when the task type is call, email or message).

### Duplicates and merge (#16)

`DuplicateCandidates(contact)`: same `email_normalized` or `phone_e164`
(two indexed lookups). `MergeContacts` locks both rows (`lockForUpdate`,
lower id first), applies the chosen field values to the survivor, calls
every `ContactMergeParticipant` (Pipelines re-points `deals.contact_id`;
Activities re-points `activities.contact_id` and `tasks.contact_id`; Leads
none in Phase 1; M2 modules add theirs), merges tags and custom-field values
(survivor wins on conflict), sets `merged_into_id` and soft-deletes the
loser, records `contacts.contact.merged` (audit, with both records' values)
and dispatches `ContactsMerged`. Permission `contacts.contact.merge` plus
update access to both contacts.

### Quick search (K11, K12)

Platform `SearchProviderRegistry` and `Queries\FullTextSearch`
(`whereFullText` on MySQL in boolean mode with prefix terms, `LIKE` on
SQLite). Top-bar search calls every enabled provider the user may use,
5 results each.

| Provider | Matches (each a separate indexed probe, combined with `UNION`-style id collection)                                                                                           |
| -------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Contacts | `display_name` FULLTEXT/LIKE; if the term looks like an email, `email_normalized` prefix; if it parses as a phone, `phone_e164` prefix; searchable custom text fields prefix |
| Deals    | `title` FULLTEXT/LIKE; contact matches above via `contact_id`; numeric term = deal id; searchable custom text fields prefix                                                  |

The list pages use the same providers for their search box, combined with
list filters, so results match the quick search.

### Lists, record types and exports

| Item                    | Definition                                                                                                                                                                                                                                                                                                                                                                                                     |
| ----------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Record types (DES-0005) | `contacts.contact` (custom fields, tags), `pipelines.deal` (custom fields, tags, on documents)                                                                                                                                                                                                                                                                                                                 |
| Lists                   | `contacts.contacts`, `pipelines.deals` (default view: open deals, newest first), `activities.tasks`                                                                                                                                                                                                                                                                                                            |
| Contributions           | Leads adds to `pipelines.deals`: source, channel, UTM source/medium/campaign, campaign, ad set, ad, form name, service area, out of area, escalated; Platform adds `cf.*` and `tags`                                                                                                                                                                                                                           |
| Exporters (A1)          | `pipelines.deals` and `contacts.contacts`: the current list state, through `ListQuery` (so `visibleTo` applies); up to 1,000 rows streamed directly, larger exports queued on `reports`; audited with filters and row count; requires `.export` at the user's scope                                                                                                                                            |
| Importers (#14)         | `leads.deals` (contact + deal + attribution through `CaptureLead`, source type `import`) and `contacts.contacts`; upload up to 20 MB / 50,000 rows; preview of 20 rows; mapping; queued on `imports`; chunks of 500 rows read with `LazyCollection`; each row its own transaction; `processed_rows` checkpoint makes retries resume; report CSV lists created, updated and rejected rows with reasons; audited |

Import and export runs are visible to the user who started them (and to
`platform.audit.view` holders via the audit log). Files live on the private
disk; downloads use temporary signed URLs for the requester.

### Permissions (declared by each module, DES-0003 format)

| Module     | Permissions                                                                                                                                                                                                                                                                                     |
| ---------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| contacts   | `contacts.contact.view.{own,team,all}`, `contacts.contact.create`, `contacts.contact.update.{s}`, `contacts.contact.delete.{s}`, `contacts.contact.merge`, `contacts.contact.export.{s}`                                                                                                        |
| pipelines  | `pipelines.deal.view.{s}`, `pipelines.deal.create`, `pipelines.deal.update.{s}`, `pipelines.deal.assign.{s}`, `pipelines.deal.reopen.{s}`, `pipelines.deal.delete.{s}`, `pipelines.deal.export.{s}`, `pipelines.pipeline.update` (pipelines, stages, lost reasons), `pipelines.settings.update` |
| leads      | `leads.source.update` (forms, ad-platform mapping), `leads.channel_rule.update`, `leads.service_area.update`, `leads.assignment_rule.update`, `leads.import.run`, `leads.submission.view` (inbound log), `leads.settings.update`                                                                |
| activities | `activities.task.view.{s}`, `activities.task.create`, `activities.task.update.{s}`, `activities.task.delete.{s}`, `activities.note.manage`                                                                                                                                                      |
| platform   | Import/export runs use the importer/exporter module's permissions above                                                                                                                                                                                                                         |

Moving, winning and losing a deal need `pipelines.deal.update` on it;
adding notes, calls and tasks to a deal needs view access to it plus
`activities.task.create` for tasks. Default grants follow DES-0003 roles:
`agent` `.own` + create, `manager` `.team` + assign/reopen/export,
`admin` `.all` + admin permissions, `accounts` deals and contacts view
`.all`, `field_technician` view `.own` (deals they are assigned to through
bookings are added by Scheduling in TASK-0011).

### Settings groups (DES-0002 format)

| Group                   | Fields (defaults)                                                                                |
| ----------------------- | ------------------------------------------------------------------------------------------------ |
| `pipelines.labels`      | `singular` ("Deal"), `plural` ("Deals")                                                          |
| `pipelines.board`       | `closed_days_shown` (30)                                                                         |
| `leads.capture`         | `dedupe_window_hours` (24), `manual_source_id`                                                   |
| `leads.channels`        | channel list (core defaults above)                                                               |
| `leads.assignment`      | `default_owner_id`, `default_team_id` (null)                                                     |
| `leads.escalation`      | `enabled` (true), `minutes` (15), `reassign` (false) - used by DES-0008                          |
| `activities.task_types` | list of `{key, label, counts_as_contact}` (call, email, message, site_visit, other)              |
| `activities.agenda`     | `enabled` (true), `send_at` ("07:00"), business days from `platform.regional` - used by DES-0008 |

### Pack sections (DES-0006)

| Section         | Owner     | Contents                                                                                |
| --------------- | --------- | --------------------------------------------------------------------------------------- |
| `pipelines`     | Pipelines | Pipelines with stages (`key`, `name`, `type`, `purpose`, `required_fields`)             |
| `lost_reasons`  | Pipelines | Reasons (`key`, `label`, `requires_note`); generic pack adds `spam` "Spam / not a lead" |
| `lead_sources`  | Leads     | Default sources: `manual`, `import`, `website` (form, inactive until mapped)            |
| `channel_rules` | Leads     | Core defaults above (`core` pack)                                                       |
| `settings`      | each      | `pipelines.labels` "Lead"/"Leads" in the mobile-service pack                            |

The mobile-service pack's `vehicle_registration` field gets
`config.searchable = true` (K12). These additions extend the DES-0006 pack
lists; no DES-0006 mechanism changes.

### Domain events (IDs only, after commit; DES-0001)

| Module     | Event                                                                                                                                                                                      |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Contacts   | `ContactCreated`, `ContactUpdated`, `ContactsMerged(survivorId, loserId)`                                                                                                                  |
| Pipelines  | `DealCreated`, `DealStageChanged(dealId, fromStageId, toStageId)`, `DealOwnerChanged`, `DealWon`, `DealLost`, `DealReopened`, `DealFirstContacted` (new: lets Leads cancel the escalation) |
| Leads      | `LeadCaptured(dealId, submissionId, isNewDeal)`, `LeadSubmissionRejected` (for spam metrics), `LeadImportCompleted`                                                                        |
| Activities | `ActivityLogged`, `TaskCreated`, `TaskCompleted`, `TaskAssigned` (new: assignee alert)                                                                                                     |

## Request / data flow

| Flow          | Route (module, name)                                                                                          | Notes                                                                                                                                                                             |
| ------------- | ------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Deal list     | `GET /deals` (`pipelines.deals.index`)                                                                        | Inertia page `pipelines/deals/index`; `ListQuery` (DES-0005); cursor pagination; label from `pipelines.labels`                                                                    |
| Board         | `GET /pipelines/{pipeline}/board` (`pipelines.board.show`)                                                    | Columns with count and value sum (one grouped query with `visibleTo`); cards ordered by time in stage (K20); first 25 cards per column; more via `useHttp` per column with cursor |
| Move          | `PATCH /deals/{deal}/stage`                                                                                   | Optimistic update on the board (Inertia v3), rolled back on 422 (required fields) with the missing fields dialog                                                                  |
| Deal page     | `GET /deals/{deal}`                                                                                           | Timeline and tasks as deferred props; panels from the panel registry (Leads "Attribution")                                                                                        |
| Capture       | `POST /capture/{publicKey}`, `GET /capture/{publicKey}/embed.js`                                              | Leads; outside the `web` session/CSRF stack, CORS for the source's allowed origins, `throttle` per IP and per form                                                                |
| Contacts      | `GET /contacts`, `GET /contacts/{contact}`, `POST /contacts/{contact}/merge`                                  | Contact page shows the contact timeline and its deals                                                                                                                             |
| Tasks         | `GET /tasks` (My tasks), task CRUD under `/tasks`                                                             |                                                                                                                                                                                   |
| Import/export | `/imports/...` wizard (Platform pages, importer chosen by key), `POST /deals/export`, `POST /contacts/export` |                                                                                                                                                                                   |

## Authorization & tenancy

- Single-brand install, no tenancy (ADR-0004).
- Every request: module enabled AND permission AND record in scope
  (ADR-0009). Lists, board, search and exports use `visibleTo`; single
  records use policies calling `RecordVisibility::allows`.
- Contacts are visible through own/team/all or through a visible deal (K5).
- Unassigned deals (`owner_id` null) are visible to `.team` users of their
  team and to `.all`.
- The capture endpoint is public and protected by the form key, origin
  check, honeypot, captcha and rate limits; it never returns data.
- Audit (DES-0003): contacts, deals, pipelines, stages, lost reasons,
  sources (including `is_active` changes), rules, service areas and
  manual timeline entries (note edits, note and call-log deletions, K17)
  through `RecordsAudit`; task deletion through `RecordsAudit` on `Task`; won, lost,
  reopen, merge, import and export as business events.
- Tests (ADR-0009 section 4): own/team isolation for the deal list, board,
  contact list, task list, quick search and both exports.

## Performance & scale

| Concern            | Design                                                                                                                                                                                                                                                                         |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Lists              | Composite indexes start with the scope column (`owner_id`/`team_id`) or `status`, end with the sort and `id`; cursor pagination; custom fields and tags in one query per page (DES-0005)                                                                                       |
| Board              | Per column (`stage_id`, `stage_entered_at`, `id`) index read in descending order (K20, no manual ordering); closed columns limited to `closed_days_shown`; 25 cards per column; counts/sums in one grouped query                                                               |
| Contact visibility | The contributor `EXISTS` uses `deals (contact_id, status)` plus the deal scope; only added for `own`/`team` scopes                                                                                                                                                             |
| Capture            | Endpoint does one insert and a dispatch; processing is a few indexed lookups and inserts in one transaction                                                                                                                                                                    |
| Timeline           | `(context_type, context_id, occurred_at, id)` and `(contact_id, occurred_at, id)`; deferred prop, cursor paginated 50 per page                                                                                                                                                 |
| Imports            | Chunked, resumable, one transaction per row; ~50,000 rows within minutes on S1                                                                                                                                                                                                 |
| Growth             | `lead_submissions` pruned (30/365 days); activities are the largest table (S1: 250,000); at S3 lists and exports read from the replica (ADR-0004)                                                                                                                              |
| Dashboard (#61)    | New leads today: `deals (status, created_at)` range in install-timezone day bounds; open value: sum by status; won this month: `(status, closed_at)`; first response: average over deals created in the period; conversion rate defined in the Reporting design (plan row 105) |

## Open questions

- Resolved 2026-12-11 (user decisions on the five review questions):
  activity soft delete (K17), board order (K20), lead source on/off (K18),
  deal value precision via TASK-0008 (K19), deleted automation tasks not
  re-created (K16).
- Dependency: TASK-0008 must define the install-wide money rule (including
  3 minor-unit currencies) before the `deals` migration is written (plan
  row 42).
- None blocking. D3 is decided (K1) and the user can overturn it at
  approval; if a separate lead entity is wanted later, it lives in Leads and
  converts through `CreateDeal` (DES-0001 D3), without changing the module
  map.
