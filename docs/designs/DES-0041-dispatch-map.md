---
id: DES-0041
title: The dispatch board on a map
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-31
updated: 2026-12-31
related: [REQ-0001, DES-0001, DES-0004, DES-0013, DES-0022, TASK-0410]
superseded_by:
tags: [scheduling, dispatch, map, google]
---

# DES-0041: The dispatch board on a map

## Context & goals

SOW #59 asks for a route map with the dispatch of jobs. [DES-0022](DES-0022-technician-job-sheet.md)
built the board with links to Google Maps (J15). This adds the map inside the CRM. The user
asked for it on 2026-12-31, built with simulated answers; it stays off until an account is
connected.

## Decisions

| #   | Decision                                                                                                                                          | Why                                                                                                                     |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| M1  | Google Maps, with the client's own Google Cloud project, behind the contract `MapProvider` of Scheduling.                                         | The route links use Google already. Another service is another adapter.                                                 |
| M2  | Two keys. The one for the website is public and shown again; the one for the server is a secret and finds the addresses.                          | Google restricts a key either to a website or to an IP address. The check of the connection refuses the same key twice. |
| M3  | The positions of addresses are kept 29 days, by a hash of the address.                                                                            | Google allows 30 days. The table holds no address and no link to a customer.                                            |
| M4  | Only the address and the country go to Google, and only when somebody opens the map of that day.                                                  | No customer data without need, and no cost for jobs nobody looks at.                                                    |
| M5  | At most 10 unknown addresses are looked up in one request; the page asks again while some are left. The first failure stops it.                   | Somebody is waiting.                                                                                                    |
| M6  | The map is a page of its own that the browser loads in full.                                                                                      | Only this page may load scripts of Google (Content-Security-Policy). A page opened by Inertia keeps the old policy.     |
| M7  | Lines join the jobs of a technician in the order of the day, from the business on. They are not roads; the page says so and keeps the route link. | Roads and travel times need the Routes API, which costs for every view.                                                 |
| M8  | Everything on the map is also in the list next to it, with the reason when a job is missing or only roughly placed.                               | Works with a keyboard and a screen reader, and nobody overlooks a job.                                                  |

## Database schema

| Table               | Column                  | Type         | Null | Notes                                      |
| ------------------- | ----------------------- | ------------ | ---- | ------------------------------------------ |
| `address_locations` | `address_hash`          | char(64)     | no   | unique; SHA-256 of country and address     |
| `address_locations` | `latitude`, `longitude` | decimal(9,6) | yes  | null when Google does not know the address |
| `address_locations` | `is_exact`              | boolean      | no   | false for a street, a town or a near match |
| `address_locations` | `located_at`            | datetime     | no   | index; pruned daily                        |

## Application structure

- Scheduling: `MapProvider`, `MapProviders`, `LocateAddresses`, `DispatchMap`, route
  `scheduling.dispatch.map`, page `scheduling/dispatch-map`.
- Integrations: `Adapters/GoogleMaps`, provider `google_maps`. Integrations now has a guarded
  dependency on Scheduling ([DES-0001](DES-0001-module-map-phase-1.md)).
- `AddSecurityHeaders::allowSources()` adds the addresses an outside service needs to the
  policy of one page. Google asks for `unsafe-eval`, so it is on that page only, and scripts
  come only from `maps.googleapis.com` and `maps.gstatic.com`. The wider policy lasts until the
  next full page load.

## Authorization & tenancy

As the dispatch board: `scheduling.booking.view` and `scheduling.booking.update`. Only jobs the
user sees are looked up. No new permission. Claude reads the board, not the map.

## Performance & scale

One query for the known positions of a day. The hourly check of the connection asks for one
fixed address, about 720 a month, which count as requests at Google.

## Open questions

- To be checked with a real Google account: the map, the keys and the policy of the page.
- Installs billed in the European Economic Area have other terms at Google; read them first.
