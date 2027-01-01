---
id: DES-0022
title: The job sheet of a technician and dispatch with vehicles
type: design
status: draft
owner: software-architect
area: backend
created: 2026-12-28
updated: 2026-12-28
related: [REQ-0001, DES-0010, DES-0013, DES-0014, TASK-0220, TASK-0221]
superseded_by:
tags: [scheduling, bookings, technicians, mobile, photos]
---

# DES-0022: The job sheet of a technician and dispatch with vehicles

## Context & goals

SOW #60: a field technician works from a phone with the job list, a navigation
link, a checklist, photos, a signature and "mark complete". It extends the bookings of
[DES-0010](DES-0010-scheduling-bookings.md). Offline use is not required (REQ-0001).

## Decisions

| #   | Decision                                                                                                                                         | Why                                                                            |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------ |
| J1  | The page of a booked job is also the job sheet; there is no second page for phones.                                                              | The office sees the same record, and there is one set of permissions.          |
| J2  | One checklist for all jobs, in the settings. Open jobs follow the settings; completing a job keeps its list.                                     | A change reaches jobs that are booked already, and old jobs stay as they were. |
| J3  | The settings can ask for the whole checklist, a photo or the signature. When something is missing, the note has to say why; it is never blocked. | Nobody may be at home to sign.                                                 |
| J4  | Images are drawn again on the server (JPEG, 1600 px; signatures PNG) and kept on the private disk under random names.                            | Drops the place a photo was taken and anything that is no image.               |
| J5  | Images are only served by routes that check `view` on the booking.                                                                               | They show homes, number plates and signatures.                                 |
| J6  | The sentence the customer signs is kept with the signature.                                                                                      | The setting can change later.                                                  |
| J7  | Navigation is a Google Maps directions link with the address.                                                                                    | It needs no key and opens the maps app of the phone.                           |

## Database schema

| Table                     | Column                                                                   | Notes                                                             |
| ------------------------- | ------------------------------------------------------------------------ | ----------------------------------------------------------------- |
| `booking_checklist_items` | `booking_id`, `position`, `label`, `done_at`, `done_by`                  | Only ticked items while the job is open, the whole list once done |
| `booking_photos`          | `booking_id`, `path`, `thumbnail_path`, `width`, `height`, `uploaded_by` | At most 30 per job; audited as `scheduling.booking_photo`         |
| `bookings`                | `signature_path`, `signed_by_name`, `signature_statement`, `signed_at`   | One signature; signing again replaces it until the job is done    |

Both tables are deleted with their booking. Files are in
`storage/app/private/bookings/<booking id>`.

## Application structure

- Settings group `scheduling.job_sheet` (Admin, Job sheet). The mobile-service pack
  brings four checklist items; the generic pack none.
- `JobSheetController` with the Actions `TickChecklistItem`, `AddJobPhoto`,
  `DeleteJobPhoto` and `SignJob`; `CompleteJob` checks J3 and keeps the checklist.
- The browser makes photos smaller before it sends them, one at a time.

## Dispatch

SOW #59, TASK-0221: who does which job of a day, with which vehicle and on which route.

| #   | Decision                                                                                                                                                                 | Why                                                                  |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------- |
| J8  | The board shows one day by technician. A job always has a technician; there is no list of jobs without one.                                                              | A job is booked into the free time of a technician (DES-0010).       |
| J9  | Dispatch keeps the time of a job. It checks that the technician is free and not away, but not the lead time or the business hours.                                       | It has to work on the day itself, when somebody is ill or late.      |
| J10 | The technicians are told about it, the customer is not.                                                                                                                  | Nothing changes for the customer.                                    |
| J11 | `technicians.vehicle_id` is the usual vehicle. `bookings.vehicle_id` is null for that one; it is filled in when another is chosen and when the job is done.              | A changed usual vehicle reaches the jobs to come, and old jobs stay. |
| J12 | A job that goes to another technician loses its chosen vehicle, unless one is chosen with it.                                                                            | The vehicle was chosen for the other technician.                     |
| J13 | A vehicle chosen for a job is refused while another technician has it. When usual vehicles clash, the board only warns.                                                  | A van can be lent; bookings must not fail over it.                   |
| J14 | Vehicles are taken out of use, never deleted. That takes them from their technicians and open jobs.                                                                      | Jobs that are done keep their vehicle.                               |
| J15 | The route is a Google Maps link with the open jobs in the order of their time, at most 10 stops. The office starts at the business address, a technician where they are. | It needs no key. The map inside the CRM is in DES-0041.              |

- The board on a map: [DES-0041](DES-0041-dispatch-map.md).
- `vehicles`: `name` (unique), `registration`, `is_active`; audited as `scheduling.vehicle`.
- Page "Dispatch" (`DispatchBoard`, `DispatchBooking`), page Admin, Vehicles (`SaveVehicle`), `RouteOfDay`.
- The board needs `scheduling.booking.view` and `scheduling.booking.update`; what a user
  sees on it is what the calendar shows them. Vehicles need `scheduling.technician.update`.
- Google's own app on a phone may show fewer stops than were sent: mobile browsers take 3 on the way.

## Authorization & tenancy

`scheduling.booking.view` reads; `scheduling.booking.complete` changes, while the job is
booked. The customer can sign from the day of the job on. No new permission.
Erasing a contact deletes the photos and signatures of its jobs (DES-0013).

## Performance & scale

A photo takes about 100 to 400 KB with its small version. Lists of jobs do not read them.

## Open questions

- None blocking.
