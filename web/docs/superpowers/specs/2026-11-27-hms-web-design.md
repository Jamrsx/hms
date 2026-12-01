# HMS Web App — Design

Date: 2026-11-27
Status: draft, awaiting approval
Product record: [`PRODUCT.md`](../../../PRODUCT.md) (users, terminology, principles)

## 1. Intent

An internal web app for one hotel that keeps every room's true state visible and moves rooms from checkout back to ready as fast as possible. Front Office (FO) needs to know which rooms are ready, and for rooms still being cleaned, when they will be ready, so they can tell a waiting guest. Housekeeping supervisors need to see, live, who on their team is working, where, and what they have done. Every status change is recorded automatically.

The web app serves Front Office and supervisors. Housekeepers use a React Native app (`../Mobile`) built in a later phase; until then the web app lets a supervisor perform housekeeper actions on their behalf so the whole flow can be tested.

## 2. Goals, non-goals, anti-goals

**Goals**

- Room state readable at a glance, per floor, with the housekeeper and estimated completion time on rooms being cleaned.
- Complete room cycle with supervisor inspection before a room is ready.
- Shift-gated assignment: only timed-in housekeepers can receive rooms.
- Two-way requests between FO and housekeeping, each confirmed by the receiver.
- Photo problem reports visible to FO.
- Automatic, immutable record of every status change.
- Boards refresh themselves without a manual reload.

**Non-goals (client decision)**

- No bookings, reservations, guest records, availability calendar, billing, payments or prices.
- No public registration or guest-facing pages.
- No multi-tenancy: one hotel per install.
- No phone GPS. Location is room-based.

**Later (not this version)**

- Housekeeper mobile app and its API (next phase).
- Lost and found, reports and Excel export, multi-language.

**Anti-goals (would be failure even if it works)**

- A room shown as Ready that has not passed inspection.
- A status change with no record of who made it.
- Room state conveyed by colour alone.
- FO needing more than one click from the rooms board to answer "when will room 301 be ready?".

## 3. Constraints

- Existing stack: Laravel 13 (PHP 8.3), Inertia v3, React + TypeScript, Tailwind, shadcn/Radix components, Fortify (2FA, passkeys), Wayfinder, MySQL. Follow `AGENTS.md` (Laravel Boost) conventions. No new dependencies without approval.
- Hosting: **Hostinger Cloud hosting**. No long-running processes and no custom ports. Therefore: no WebSocket server, no persistent queue worker. Queued jobs (if any) run via cron (`schedule:run`, with a scheduled `queue:work --stop-when-empty`) or synchronously.
- Devices: FO on desktop monitors; supervisors on tablets/phones and desktop. Touch targets suitable for tablet use.
- Language: English only.

## 4. Approaches considered (live updates)

| Approach                       | Trade-off                                                                                      | Verdict                                            |
| ------------------------------ | ---------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| A. Laravel Reverb (WebSockets) | Instant, reusable by mobile later; needs a long-running process and its own port               | Ruled out: not possible on Hostinger Cloud hosting |
| **B. Polling**                 | Simplest, runs on any host; updates arrive within a few seconds; more requests per open screen | **Chosen**                                         |
| C. Pusher (hosted)             | Instant, no process to run; paid at scale, room activity passes through a third party          | Ruled out: internal-only system                    |

Polling uses Inertia's built-in polling (partial reloads of only the props a board needs). Live-update code is isolated so a future move to a VPS can switch to Reverb without changing screens.

## 5. Roles and accounts

| Role         | Uses           | Creates accounts for   |
| ------------ | -------------- | ---------------------- |
| Front Office | Web            | Supervisors, other FO  |
| Supervisor   | Web            | Their own housekeepers |
| Housekeeper  | Mobile (later) | —                      |

- Role is a field on `users` (enum: `front_office`, `supervisor`, `housekeeper`). Authorization via Laravel policies/gates. No permissions package.
- Housekeepers have a `supervisor_id`. A supervisor sees and manages only their own team; FO sees everyone.
- Public registration is removed (Fortify registration feature disabled, route and page deleted).
- First FO account: one-time artisan command (e.g. `php artisan hms:install`) that asks for name, email and password.
- New accounts get a temporary password set by the creator and must change it at first login.
- Accounts are deactivated, never deleted. Deactivated users cannot log in; their history stays.
- Housekeepers cannot log in to the web app (mobile only).

## 6. Domain model

**Floor**: name, sort order.
**Category**: name, bed type, max guests, description. (No price.)
**Room**: number (unique), floor, category, status, current housekeeper (nullable), estimated completion time (nullable), urgent flag, DND / refused-service flag for today, notes.

**Room status** (the cycle):

```
Occupied ──(FO: checked out)──▶ Dirty ──(assign)──▶ Assigned ──(start + ETA)──▶ Cleaning
   ▲                                                                              │
   │                                                                          (done)
(FO: occupied)                                                                    ▼
   │                         ◀──(send back + note)── Inspection ──(approve)──▶ Ready
 Ready ◀───────────────────────────────────────────────────────────────────────────┘
```

Side states and flags:

- **Out of Order**: blocks the room; set by FO (often from a problem report); cleared back to Dirty or Ready by FO.
- **Stay-over cleaning**: an Occupied room can get a cleaning task; the room stays Occupied, the task runs Assigned → Cleaning → Inspection → done.
- **DND / refused service**: marks a stay-over task as not done by guest choice, so it is not counted as missed.
- **Urgent**: a flag on a room in Dirty/Assigned/Cleaning, raised by FO; pins it to the top of the housekeeper's queue and the supervisor's view.

Implementation note: room status is the room's state; cleaning work is a separate **CleaningTask** (room, type: checkout/stay-over, housekeeper, assigned by, assigned at, started at, ETA, finished at, inspected by, result, send-back note). A room has at most one open task. History per housekeeper (rooms per day, average time, send-backs) comes from tasks.

**Shift**: user (housekeeper or supervisor), timed in at, timed out at, timed in by, timed out by (who did it, if a supervisor did it on a housekeeper's behalf). Supervisors time themselves in and out on the web.

**Status record** (immutable, append-only): room, employee (who made the change), previous status, new status, time, context (e.g. "sent back: bathroom missed"). Written automatically on every room status change by the domain layer, never by controllers individually. Also records assignment, urgent, ETA and shift events.

**Problem report**: room, reported by, description, photos (1+ images on the server's public disk), status (open / resolved), resolved by, resolved at, linked Out of Order (optional).

**Request** (two-way): from user, to role (FO or housekeeping/supervisor) and optionally a specific user, room (optional), message, status (open → confirmed → done), confirmed by/at, done by/at.

**Notification**: Laravel database notifications (bell). Triggers: urgent request, new request, request confirmed, new problem report, room ready for inspection, room sent back, queue returned on time-out.

**Hotel settings**: hotel name, address.

## 7. Business rules

1. Only timed-in housekeepers can be assigned. Assign UI lists only them.
2. Supervisors assign to their own team; FO can assign to any timed-in housekeeper.
3. Starting a clean requires an ETA (time of day or minutes).
4. Finishing a clean always goes to Inspection. A supervisor or Front Office can approve or send back (user decision: FO covers when no supervisor is on duty, e.g. overnight). The status record shows who approved. FO approval is always allowed and always attributed.
5. Send-back requires a note and returns the room to the same housekeeper as Cleaning-pending (Assigned).
6. Timing out returns queued (not started) rooms to unassigned and notifies the supervisor. Timing out while a room is Cleaning is blocked.
7. A supervisor can time a housekeeper in/out; the shift records who did it.
8. Every room status change writes a status record in the same transaction.
9. Out of Order rooms cannot be assigned or marked Occupied.
10. Supervisors time in and out (user decision). Timing in **never blocks** anything: a supervisor who is not timed in can still assign, inspect and act; the action is recorded normally and the UI shows a "You're not timed in" reminder.
11. Routing by duty: "ready for inspection" alerts and housekeeping-bound requests go to timed-in supervisors first; if no supervisor is timed in, they go to Front Office. If a housekeeper's own supervisor is not timed in, any timed-in supervisor (and FO) sees and can act on that housekeeper's rooms and requests.

## 8. Screens

Shared shell (from the Key Rack direction): dark top bar with hotel name, navigation, notification bell, user menu. On tablet the navigation folds into a menu.

**Shared**

- **Room detail panel** (side panel on any rooms board): state, housekeeper and ETA, urgent flag, open problem with photos, open requests for the room, full status record. Role-specific action buttons.
- **Requests inbox**: sent and received, filter by status; send new; confirm; mark done.
- **Notification bell** with unread count.

**Front Office**

1. Dashboard: occupancy %, ready / not-ready counts, open urgent requests, open problem reports, housekeepers on shift, supervisors on duty (with since-time; "none on duty — FO covers inspections" when empty).
2. Rooms (key rack): all floors, filter by floor/category/state. Actions: mark Occupied, mark Checked out, send urgent request, set/clear Out of Order, assign.
3. Problem reports: list with photos; resolve; set room Out of Order.
4. Housekeeping: everyone on shift across teams with current room (location), ETA, queue; assign from here. Also the inspections queue (FO can approve / send back).
5. Status record: searchable log (room, employee, date range).
6. Setup: floors, categories, rooms; staff accounts (FO, supervisors); hotel settings.

**Supervisor**

1. Team board (home): own Time in / Time out control at the top (and a "You're not timed in" reminder when off duty); card per housekeeper — timed in/out, current room with live timer and ETA, last room and time, queue, done today. Time in/out on behalf.
2. Rooms (key rack, cleaning focus): dirty/unassigned emphasised; assign one, or multi-select (e.g. all dirty on a floor) and assign to one housekeeper.
3. Inspections: queue of rooms awaiting inspection; approve or send back with note.
4. Problem reports: same list (all rooms; rooms are not owned by a team), filter "reported by my team".
5. My housekeepers: create, deactivate, reset password; per-person history (rooms per day, average cleaning time, send-backs).
6. Attendance: shift records for their housekeepers and their own, flagged when entered by a supervisor on someone's behalf. FO sees all supervisors' attendance.

**Temporary (until mobile)**: in the room panel, supervisors get Start (with ETA) / Done / Report problem (with photo upload) / Mark DND on behalf of the assigned housekeeper. Each is recorded as done by the supervisor on behalf of the housekeeper.

**Polling cadence (builder may tune)**: rooms board, team board, inspections and bell every ~5–10 s, partial reloads only.

## 9. Visual direction — Key Rack (chosen by the user)

The rooms board is the key rack behind a reception counter: a wall of numbered cubbies per floor, brass room-number plates, and a key fob in each cubby showing the room's state. An empty cubby (key out) means Occupied. This signature move lives on the rooms boards; every other screen is a standard, clean operations UI with the same palette and type. Navigation, forms, tables and controls are standard components (existing shadcn/Radix), never costume.

- Palette (from the sketch, to be refined at build): walnut dark `#2b2622` shell/top bar and rack; warm light ground `#f2efe9`; brass `#b08d57` accent and room plates; state colours — Ready green `#2f7d5b`, Dirty rust `#b6452c`, Cleaning amber `#c98a1b`, Inspection blue `#3d5a99`, Out of Order grey `#6b625a`; one reserved colour for Urgent only.
- Type: Libre Franklin for UI; Big Shoulders Text (condensed, bold) for room numbers and big figures, tabular numerals.
- Every state shows a text label on the fob (never colour alone) and its proof: who and how long ago / ETA.
- A cubby keeps one fixed size on every board.
- Flat colour; no gradients or glass standing in for state.
- Reference sketch: `.impeccable/mocks/decision/key-rack.html`. Build path: code-led. At build, the direction is recorded as a direction contract in a surface brief, and DESIGN.md is written from the finished build (Impeccable workflow).

## 10. Decided by Claude (user may override)

- Role as an enum column + policies, no permissions package.
- CleaningTask as a separate model from room status.
- Status record written in the domain layer inside the same DB transaction.
- Photos on the server's public disk (Hostinger: `storage:link` or equivalent).
- Database notifications for the bell.
- Room/shift/request logic in shared service classes (`app/Actions` style, matching the existing `app/Actions/Fortify` convention), so the later mobile API reuses it.
- Temporary password + forced change at first login.
- Housekeepers blocked from web login.
- Rooms are not owned by a team: every supervisor sees all rooms; "my team" is a filter. The inspections queue defaults to rooms cleaned by their own team, with "all" available.
- Only FO marks a room Occupied or Checked out. FO and supervisors can set Out of Order; only FO clears it.

## 11. Left to the builder / open

- Exact polling intervals and which props each poll reloads.
- Image limits (count, size, compression) for problem photos.
- Whether requests target a role or a specific person by default (default: role, optional person).
- Empty states, loading, errors on every screen.
- Test strategy (Pest/PHPUnit feature tests per rule in §7).
