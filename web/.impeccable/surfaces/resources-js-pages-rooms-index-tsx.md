---
version: 1
slug: 'resources-js-pages-rooms-index-tsx'
primary_target: 'resources/js/pages/rooms/index.tsx'
related_targets: ['resources/js/components/app-header.tsx']
---

# Rooms board (key rack) and HMS app shell

Scope: the HMS app shell (walnut top bar, role-based nav, bell, duty strip, supervisor time clock) and the rooms boards it frames. Mode: Operate. Users: Front Office at a desk monitor with a guest waiting; housekeeping supervisors on tablets and desktop. Job: read every room's true state and ETA at a glance; act in the fewest steps. Build path: code-led, inside the user-chosen Key Rack direction (spec section 9; sketch `.impeccable/mocks/decision/key-rack.html`). Light theme only for v1.

Unresolved: room detail panel layout (Task 12); team board card density (Task 14).

## Direction contract

THESIS: The rooms board is the key rack behind the counter: a wall of numbered cubbies per floor, a fob per cubby carrying the state; an empty cubby means the key is out (Occupied). It refuses the category default of a status table or coloured-tile grid. Everything else is a calm, standard operations UI.

OWN-WORLD: Walnut #2b2622 top bar and rack, warm ground #f2efe9, brass #b08d57 room plates and active-nav underline. Flat state fobs: Ready green, Dirty rust, Cleaning amber, Inspection blue, Out of order grey, Occupied as a dashed empty-cubby outline; one magenta reserved for urgent. Libre Franklin UI, Big Shoulders Text for room numbers and big figures, tabular numerals. Every fob carries its text label; distinct edge per state.

STORY: Front Office sees which rooms are ready and when the rest will be, tells the guest, and acts (checkout, urgent, assign) from the rack. Supervisors see dirty and unassigned first and assign.

FIRST VIEWPORT: Walnut bar (hotel name, nav, bell, user menu; supervisor time clock), a thin duty strip, filter row, then the rack: floor label column and fixed-size cubbies, brass plate, fob, proof line (who, how long ago, ETA).

FORM: Key Rack, option 1 of the user's ordered list (chosen by the user). seed:2b05884cfadc8485

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
