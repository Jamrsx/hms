# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

(The housekeeper app is a separate React Native project in `../Mobile`, built after the web app. This record covers the web app.)

## Users

- **Front Office (FO).** Works at the reception counter on a desktop monitor, often while a guest is waiting in front of them. Manages floors, room categories and rooms; sets room occupancy (occupied, checked out); checks room status and estimated ready time at a glance so they can tell a waiting guest when the room will be ready; sends urgent room requests to housekeeping; sees room problem reports. Can assign cleaning to any housekeeper who is on shift. Creates supervisor accounts (and other Front Office accounts).
- **Housekeeping supervisor.** Moves between floors with a tablet or phone, and also uses a desktop. Manages a team of housekeepers they created; sees live who is timed in, which room each is cleaning, for how long, and their estimated finish time; assigns rooms; inspects finished rooms and approves or sends them back with a note; can time a housekeeper in or out on their behalf; sends and answers requests with Front Office.
- **Housekeeper.** Uses the mobile app only (later phase). Times in/out, receives assigned rooms, starts cleaning and sets an estimated completion time, finishes cleaning, reports room problems with photos, marks Do Not Disturb / refused service, sends requests for assistance.

## Product Purpose

Internal operations system for one hotel: keep every room's true state visible and move rooms from checkout back to ready as fast as possible, while giving supervisors a clear, accountable view of their housekeeping team. Success: Front Office knows instantly which rooms are ready and, for rooms still being cleaned, when they will be ready, so they can give a waiting guest accurate information; supervisors know at any moment who is working where; nothing slips between "dirty" and "ready"; every change is on record.

## Positioning

Front Office and housekeeping work one loop with two-way communication: a checkout immediately produces cleaning work, Front Office can push an urgent request when a guest is waiting, housekeepers give an estimated completion time Front Office can pass on to the guest, problems arrive with photo evidence, housekeeping can ask Front Office for help too, and a clean must pass supervisor inspection before the room is ready. Every status change is recorded automatically with who, which room, when, and the previous and new status.

## Operating Context

- One hotel per install. Another hotel gets its own copy. No multi-tenancy.
- Internal use only. No public registration. **No bookings, reservations, guest records or billing** (client decision): the hotel's existing process handles guests and payment. Front Office sets a room Occupied when a guest checks in and marks it checked out when they leave.
- Accounts: the first Front Office account comes from a one-time setup command. Front Office creates supervisors and other Front Office accounts; supervisors create their own housekeepers. Accounts are deactivated, never deleted. New accounts get a temporary password that must be changed at first login.
- Room life cycle: Occupied → (checked out by FO) Dirty → Assigned → Cleaning (with estimated completion time) → Inspection → (approved) Ready, or sent back to the housekeeper with a note. Side states: Out of Order (blocked), stay-over cleaning (room stays Occupied), Do Not Disturb / refused service.
- Supervisors also time in and out on the web. It never blocks their actions; it shows who is on duty and routes inspection alerts and housekeeping requests to on-duty supervisors, falling back to Front Office when none is on duty.
- Shifts: housekeepers time in and out. Only timed-in housekeepers can be assigned. Timing out returns queued rooms to unassigned and notifies the supervisor; timing out mid-clean is blocked. A supervisor can time a housekeeper in/out, and the record shows who did it and when.
- Structure: Front Office creates floors, room categories (with details such as bed type and max guests) and rooms (number, floor, category). Prices are not tracked.
- Hotel settings: hotel name, address.

## Capabilities and Constraints

First version includes:

- Room problem reports: a housekeeper photographs a damaged or missing item and submits it to the housekeeping department; Front Office sees that the room has a problem. A problem can set the room Out of Order until resolved.
- Estimated room completion time: the housekeeper sets when they expect to finish; Front Office sees it on the room so they can inform a waiting guest.
- Urgent room priority: Front Office sends an urgent request for a room when a guest is waiting; it jumps to the top of the housekeeper's queue and is flagged.
- Automatic status record: every update automatically records employee name, room number, time of update, previous status and new status.
- Two-way requests and confirmation: Front Office can send requests to housekeeping, and housekeeping can send requests (e.g. needing assistance) to Front Office; each request is confirmed by the receiver.
- Dashboard: occupancy %, ready vs. not-ready rooms, open urgent requests, open problem reports, housekeepers on shift.
- Do Not Disturb / refused service on stay-over cleaning.
- In-app notifications and live updates: boards refresh themselves when something changes.

- Location tracking (the client's "GPS monitoring"): room-based, not phone GPS. A housekeeper's location is the room they are currently cleaning, plus their last room and time. In the mobile phase, starting a clean can require scanning a QR code on the room door to prove presence. No device location permission is used.

Later: lost and found, reports and Excel export, multi-language.

Stack (existing): Laravel 13, Inertia v3, React, TypeScript, Tailwind, shadcn/Radix components, Fortify auth (2FA, passkeys), MySQL.

Language: English only.

Terminology: "Front Office" (FO), never "front desk"; "supervisor", "housekeeper"; "time in / time out"; "category"; "floor"; "urgent request"; "problem report"; "estimated completion time".

## Brand Commitments

None yet. Generic product look; the hotel's name (and later logo) is set in hotel settings and must sit comfortably in the interface.

## Evidence on Hand

No real hotel data, room lists or staff. Any demo data (rooms, names, times) is synthetic and must be labelled as such.

## Product Principles

1. The room's true state is the product: readable at a glance and never ambiguous, including when it will be ready.
2. Nothing becomes ready without passing inspection.
3. Every action is attributed and recorded automatically: who, which room, when, from what status to what status.
4. Communication runs both ways: Front Office and housekeeping can each ask, and each request is confirmed.
5. Speed at the counter: the common Front Office actions (find a ready room, check a room's ETA, mark checkout, send an urgent request) take the fewest steps.

## Accessibility & Inclusion

Used for long shifts on desk monitors and on tablets while walking, under varied hotel lighting. Room states must never rely on color alone (always paired with a label or icon). Touch targets must suit tablet use.
