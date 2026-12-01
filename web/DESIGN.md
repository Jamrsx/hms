---
name: HMS
description: Hotel operations as the key rack behind the counter, with calm, standard screens around it.
colors:
  primary: "#2b2622"
  primary-foreground: "#f7f2ea"
  walnut: "#2b2622"
  walnut-soft: "#3a2f26"
  shell-ink: "#efe7da"
  shell-muted: "#cbbfae"
  ground: "#f2efe9"
  card: "#fffdfa"
  secondary: "#e9e2d6"
  accent: "#e9e2d6"
  muted: "#ece5d9"
  muted-foreground: "#6e6357"
  border: "#ddd4c6"
  control: "#8a7d6e"
  destructive: "#a33a24"
  brass: "#b08d57"
  brass-ink: "#6f5530"
  brass-wash: "#efe5d2"
  plate-ink: "#2b2015"
  cubby: "#2a221b"
  cubby-hover: "#33291f"
  cubby-selected: "#42362a"
  hook: "#8b7a63"
  rack-label: "#d8c7a8"
  problem-on-rack: "#e3a07f"
  ready: "#2f7d5b"
  dirty: "#b6452c"
  cleaning: "#c98a1b"
  inspection: "#3d5a99"
  occupied: "#8a7d6e"
  ooo: "#6b625a"
  urgent: "#b0186e"
typography:
  display:
    fontFamily: "'Big Shoulders Text', 'Libre Franklin', sans-serif"
    fontSize: "3rem"
    fontWeight: 800
    lineHeight: 1
    fontFeature: "'tnum' 1"
  plate-panel:
    fontFamily: "'Big Shoulders Text', 'Libre Franklin', sans-serif"
    fontSize: "1.875rem"
    fontWeight: 800
    lineHeight: 1
    fontFeature: "'tnum' 1"
  plate-hotel:
    fontFamily: "'Big Shoulders Text', 'Libre Franklin', sans-serif"
    fontSize: "1.5rem"
    fontWeight: 800
    lineHeight: 1.25
  plate:
    fontFamily: "'Big Shoulders Text', 'Libre Franklin', sans-serif"
    fontSize: "1.25rem"
    fontWeight: 800
    lineHeight: 1
    fontFeature: "'tnum' 1"
  headline:
    fontFamily: "'Libre Franklin', ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 600
    lineHeight: 1.4
  dialog-title:
    fontFamily: "'Libre Franklin', ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 600
    lineHeight: 1
  title:
    fontFamily: "'Libre Franklin', ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 600
    lineHeight: 1.5
  body:
    fontFamily: "'Libre Franklin', ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.4286
    fontFeature: "'tnum' 1"
  label:
    fontFamily: "'Libre Franklin', ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 500
    lineHeight: 1
  meta:
    fontFamily: "'Libre Franklin', ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 400
    lineHeight: 1.3333
  rack-label:
    fontFamily: "'Libre Franklin', ui-sans-serif, system-ui, sans-serif"
    fontSize: "13px"
    fontWeight: 700
    lineHeight: 1.5
    letterSpacing: "0.06em"
  proof:
    fontFamily: "'Libre Franklin', ui-sans-serif, system-ui, sans-serif"
    fontSize: "11.5px"
    fontWeight: 400
    lineHeight: 1.25
    fontFeature: "'tnum' 1"
  fob-label:
    fontFamily: "'Libre Franklin', ui-sans-serif, system-ui, sans-serif"
    fontSize: "11px"
    fontWeight: 700
    lineHeight: 1
    letterSpacing: "0.05em"
rounded:
  sm: "2px"
  plate: "3px"
  cubby: "4px"
  md: "4px"
  lg: "6px"
  surface: "10px"
  fob-bottom: "16px"
spacing:
  tight: "4px"
  gap: "8px"
  cell: "12px"
  gutter: "16px"
  form: "20px"
  section: "24px"
  gutter-wide: "28px"
  section-wide: "32px"
  control: "44px"
  topbar: "56px"
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.primary-foreground}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "8px 16px"
    height: "{spacing.control}"
  button-outline:
    backgroundColor: "{colors.card}"
    textColor: "{colors.walnut}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "8px 16px"
    height: "{spacing.control}"
  button-outline-hover:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.walnut}"
  button-destructive:
    backgroundColor: "{colors.destructive}"
    textColor: "#ffffff"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "8px 16px"
    height: "{spacing.control}"
  button-brass-on-walnut:
    backgroundColor: "{colors.brass}"
    textColor: "{colors.plate-ink}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "8px 20px"
    height: "{spacing.control}"
  chip-filter:
    backgroundColor: "{colors.card}"
    textColor: "{colors.walnut}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "0 12px"
    height: "{spacing.control}"
  chip-filter-active:
    backgroundColor: "{colors.walnut}"
    textColor: "{colors.primary-foreground}"
  input:
    backgroundColor: "{colors.card}"
    textColor: "{colors.walnut}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "8px 12px"
    height: "{spacing.control}"
  surface:
    backgroundColor: "{colors.card}"
    textColor: "{colors.walnut}"
    rounded: "{rounded.surface}"
  rack:
    backgroundColor: "{colors.walnut-soft}"
    textColor: "{colors.rack-label}"
    rounded: "{rounded.surface}"
    padding: "16px"
  cubby:
    backgroundColor: "{colors.cubby}"
    textColor: "{colors.shell-muted}"
    typography: "{typography.proof}"
    rounded: "{rounded.cubby}"
    width: "120px"
    height: "140px"
  cubby-hover:
    backgroundColor: "{colors.cubby-hover}"
  cubby-selected:
    backgroundColor: "{colors.cubby-selected}"
  room-plate:
    backgroundColor: "{colors.brass}"
    textColor: "{colors.plate-ink}"
    typography: "{typography.plate}"
    rounded: "{rounded.plate}"
    padding: "4px 10px"
  fob-ready:
    backgroundColor: "{colors.ready}"
    textColor: "#ffffff"
    typography: "{typography.fob-label}"
    padding: "0 10px"
    height: "28px"
  fob-dirty:
    backgroundColor: "{colors.dirty}"
    textColor: "#ffffff"
  fob-assigned:
    backgroundColor: "{colors.dirty}"
    textColor: "#ffffff"
  fob-cleaning:
    backgroundColor: "{colors.cleaning}"
    textColor: "{colors.walnut}"
  fob-inspection:
    backgroundColor: "{colors.inspection}"
    textColor: "#ffffff"
  fob-occupied:
    backgroundColor: "transparent"
    textColor: "{colors.muted-foreground}"
  fob-out-of-order:
    backgroundColor: "{colors.ooo}"
    textColor: "#ffffff"
  urgent-tag:
    backgroundColor: "{colors.urgent}"
    textColor: "#ffffff"
    rounded: "{rounded.sm}"
    padding: "0 6px"
    height: "20px"
  topbar:
    backgroundColor: "{colors.walnut}"
    textColor: "{colors.shell-muted}"
    height: "{spacing.topbar}"
  room-panel:
    backgroundColor: "{colors.ground}"
    textColor: "{colors.walnut}"
    width: "480px"
---

# Design System: HMS

## Overview

**Creative North Star: "The Key Rack"**

The rooms board is the key rack behind a hotel counter. Each floor is a shelf, each room a numbered cubby, and each cubby holds a brass number plate and a key fob that names the room's state. An occupied room shows only a dashed outline: its key is out. The rack is the one expressive object in the product, and it appears only on the rooms board.

Everything else is quiet operations UI: a warm light ground, ivory surfaces, thin borders and familiar controls. The plate and the fob carry the rack's language into lists, tables and the room panel; the cubby does not. Front Office reads the board at a desk with a guest waiting, and supervisors use it on a tablet or phone, so density serves scanning and every control suits a fingertip.

The colour is flat. Walnut frames the app, brass labels and marks, the state colours belong to room states, and one magenta means urgent. There is one light theme: the app clears any saved dark setting, and native controls stay light. The dark rack is part of that light theme, not a dark mode.

**Key Characteristics:**
- A dark walnut rack on a warm light ground, with one fixed cubby size everywhere the rack appears.
- Every state is written out on its fob. Colour and edge support the words.
- Two short lines under each fob say who and when, or when the room will be done. Only a name may be cut short.
- Condensed, heavy numerals for room numbers and big figures; one plain sans for everything else.
- Controls are 44px tall, with edges of at least 3:1.
- Every time shown is hotel time.

## Colors

Warm wood, brass and ivory, with earthy state colours and one cool-leaning magenta kept for emergencies. The source of every value is `resources/css/app.css`.

### Primary
- **Counter Walnut** (#2b2622): The top bar, navigation drawer, selection bar, primary buttons and active filters. It is also the main text colour and, at low opacity, the overlay colour.
- **Ivory Ink** (#f7f2ea): Text on walnut buttons and active filters.
- **Lamp Ivory** (#efe7da): Main text on walnut, and the first line in a cubby. It is also the focus outline on brass-filled controls that sit on walnut.
- **Aged Ivory** (#cbbfae): Secondary text on walnut, inactive navigation, the second line in a cubby, and the Occupied label on the rack.

### Secondary
- **Plate Brass** (#b08d57): Room and hotel plates, the active-navigation underline, the initials disc, selection rings, text-link underlines, and the one filled action on the walnut selection bar. It is also the focus colour on walnut surfaces.
- **Plate Engraving** (#2b2015): The text on a brass plate (5.2:1) and on brass buttons. Brass never takes white text.
- **Brass Ink** (#6f5530): The focus colour on light surfaces, table header text, and the off-duty clock icon. It reaches 6.1:1 on the ground.
- **Brass Wash** (#efe5d2): Table headers, the duty strip while a supervisor is off duty, the chosen housekeeper in the assign dialog, and that dialog's notice when nobody is available.

### Tertiary

These colours belong to room states. Some also appear in support of the same meaning: rust on problem icons, green on "on duty" and successful sign-in messages, and the Occupied taupe on the occupancy bar.

- **Ready Green** (#2f7d5b): Ready. White label.
- **Dirty Rust** (#b6452c): Dirty and Assigned, which are told apart by their labels and edges. White label. Also the problem icon on light surfaces.
- **Cleaning Amber** (#c98a1b): Cleaning. Always a walnut label (5.1:1), never white.
- **Inspection Blue** (#3d5a99): Inspection. White label.
- **Key-Out Taupe** (#8a7d6e): The dashed Occupied outline and the occupancy bar. It is never a solid Occupied fob.
- **Out-of-Order Grey** (#6b625a): Out of order, always with diagonal hatching. White label.
- **Urgent Magenta** (#b0186e): Urgent only, in the cubby's band and ring, the urgent tag, the urgent count or word, and the button that sends an urgent request. White on it is 6.6:1.

### Neutral
- **Warm Ground** (#f2efe9): The page, dialogs and the room panel.
- **Ivory Surface** (#fffdfa): Forms, tables, lists, fields, outline buttons and menus; also the sign-in card, and the duty strip while a supervisor is on duty.
- **Linen Hover** (#e9e2d6): Hover on outline and ghost buttons, filters and list rows, and the file-picker button. The secondary and accent colours share this value.
- **Linen Track** (#ece5d9): The occupancy bar's track, the active Settings link and hover on the Setup tabs.
- **Quiet Ink** (#6e6357): Secondary text. At least 4.6:1 on every light surface it sits on.
- **Hairline** (#ddd4c6): Surface borders and dividers. It separates content and never outlines a control that people use.
- **Control Edge** (#8a7d6e): The border of fields, filters and outline buttons: 3.5:1 on the ground and 4:1 on ivory. It has the same value as Key-Out Taupe but a separate token, because its job is different.
- **Brick** (#a33a24): Invalid borders, error text and destructive actions. Out of order is a room state, so its fob stays grey; the action that sets it is brick.

### Rack browns
- **Rack Walnut** (#3a2f26): The rack around the cubbies, and hover on ghost buttons in the selection bar. The top bar uses the darker Counter Walnut.
- **Cubby** (#2a221b): The inside of a cubby.
- **Cubby Hover** (#33291f): A cubby under the pointer.
- **Cubby Selected** (#42362a): A chosen cubby, always with a brass ring and a ticked box.
- **Hook** (#8b7a63): The thin hook joining the plate to the fob.
- **Shelf Label** (#d8c7a8): Floor names on the rack.
- **Lifted Rust** (#e3a07f): The open-problem icon on the rack (7.2:1 on a cubby).

### Named Rules

**The Urgent Magenta Rule.** Magenta means urgent and nothing else. The word "urgent" always goes with it. The ring alone is too faint on the rack (2.4:1), so it never appears without the labelled band.

**The Label First Rule.** Never rely on colour alone. A room state always has its written label; a small colour dot, as in filters and the status record, always sits beside the state's name. On a fob, the edge adds another cue. Test it by removing all colour: every state must still be clear.

**The Two Focus Colours Rule.** Focus is Brass Ink on light surfaces and Plate Brass on walnut. Put the shared `hms-on-walnut` utility on each new walnut area so the colour switches inside it. Neither colour works on the other surface: brass is only 2.7:1 on the ground, and Brass Ink is only 2.2:1 on walnut. A brass-filled control on walnut uses Lamp Ivory.

## Typography

**Display Font:** Big Shoulders Text (falls back to Libre Franklin, then sans-serif)
**Body Font:** Libre Franklin (falls back to the system sans)

**Character:** Big Shoulders Text is condensed and heavy, like numbers stamped into a brass plate. Libre Franklin is plain and steady, so the numbers stay the loudest thing on screen.

Both are self-hosted Latin variable fonts in `resources/fonts/`: `libre-franklin-latin.woff2` (weights 400–700) and `big-shoulders-text-latin.woff2` (700–800). `resources/css/app.css` declares them, and `resources/views/app.blade.php` preloads them. They use `font-display: swap` and never come from an outside font service. The page turns on tabular numerals so figures line up.

### Hierarchy
- **Display** (800, 3rem, 1): The dashboard's big figures.
- **Panel Plate** (800, 1.875rem, 1): The room number at the top of the room panel.
- **Hotel Plate** (800, 1.5rem, 1.25): The hotel name on sign-in screens. Long names wrap inside the plate.
- **Room Plate** (800, 1.25rem, 1): Room numbers in cubbies, lists and tables.
- **Headline** (600, 1.25rem, 1.4): Page titles.
- **Dialog Title** (600, 1.125rem, 1): Dialog headings.
- **Title** (600, 1rem, 1.5): Headings on a page. A count may follow in regular-weight Quiet Ink. Room panel sections use body size at 600.
- **Body** (400, 0.875rem, 1.43): Most interface text. Key facts use 600. The messages in request and problem lists are 1rem.
- **Label** (500, 0.875rem, 1): Form labels. Buttons and filters use the same size and weight at body line height.
- **Meta** (400, 0.75rem, 1.33): Times and who did what, usually in Quiet Ink.
- **Shelf Label** (700, 13px, 0.06em, uppercase): Floor names on the rack. These are the floor headings themselves, not small captions above another heading.
- **Cubby Line** (400, 11.5px, 1.25): The two lines under a fob. The first is 600.
- **Fob Label** (700, 11px, 0.05em, uppercase): State names on fobs. The cubby's urgent band is also 11px (0.08em); the smaller urgent tag is 10px (0.06em).

Text typed into fields is 1rem below 768px and 0.875rem from there up; sign-in fields stay at 1rem. Native selects, date and time fields, and text areas use body size at every width.

### Named Rules

**The Plate Type Rule.** Big Shoulders Text is only for room plates, big dashboard figures and the hotel name on its sign-in plate. Headings, buttons, labels and text use Libre Franklin.

**The Uppercase Rule.** Small tracked capitals are part of the rack's signage: fobs, urgent marks and floor names. Page headings, section headings, form labels and table headers use sentence case.

### Wording

The two lines in a cubby come from the shared `proofLines` function in `resources/js/components/hms/room-cubby.tsx`. The dashboard's urgent list uses them too, so both always say the same thing. "Who and when" below means the first name of the person who made the last change and how long ago, such as "Carla · 12 min ago".

| Room | First line | Second line |
| --- | --- | --- |
| Cleaning | "Ready ~3:50 PM", or "Cleaning" with no ETA | Housekeeper, or who and when |
| Cleaning, late | "Late ~3:23 PM" | "Joy · 9 min late", or only "9 min late" |
| Assigned | "For Joy", or "Assigned" | Who and when |
| Dirty | "Unassigned" | Who and when |
| Inspection | "Mina · done", or "Done" | How long ago |
| Occupied, no stay-over clean | "Key out" | Who and when |
| Occupied, stay-over with an ETA | "Done ~3:57 PM" | "Stay-over · Rico" |
| Occupied, stay-over with no ETA | "Stay-over · Rico" | Who and when |
| Occupied, stay-over late | "Stay-over late" | "Rico · due ~3:18 PM", or only "due ~3:18 PM" |
| Ready or Out of order | Room category | Who and when |

- **No history:** When a room has no recorded change, "who and when" becomes "No changes yet". On an Inspection room, it replaces how long ago.
- **Stay-overs:** The guest is still in the room, so a stay-over clean is "done", never "ready". When late, "Stay-over late" makes clear that the clean is late, not the checkout.
- **Late:** An ETA is late once its rounded minutes fall below zero. At zero, a full ETA says "due now".
- **Full ETAs:** Other screens and the room panel show "~2:40 PM · 25 min", "~2:40 PM · due now" or "~2:40 PM · 5 min late". Longer gaps use hours, such as "1 h 5 min". Keep the whole ETA on one line where a housekeeper's current room is shown.
- **Ages:** "just now", "12 min ago", "3 h ago", then "yesterday" (24–48 hours), then a date such as "Nov 26". "Yesterday" is based on elapsed hours, not the calendar day.
- **Shortening:** Cubby lines use first names and stay on one row. Only the name part may end in "…"; the category on a Ready or Out of order room counts as a name here. Words, times, ages and lateness always show in full.
- **Screen readers:** The cubby's spoken label gives the room number and state, then any urgent request or open problem, then the two lines without shortening. A late stay-over is spoken in full: "Stay-over clean, Rico, due ~3:18 PM, 16 min late".

**The Hotel Clock Rule.** Show times in the hotel's time zone, not the device's. The zone comes from the server's app setting (`APP_TIMEZONE`, default Asia/Manila) through the shared `hotel.timezone` value. Use the formatters in `resources/js/lib/hms.ts`:

- A time is "2:14 PM".
- A short stamp shows only the time for the same hotel day, and "Nov 26, 2:14 PM" for any other day.
- Logs, requests and problem reports show "Nov 26, 2026, 2:14 PM".
- A typed ETA is read as hotel time and means tomorrow if that time has already passed today.
- A date without a time never shifts between zones.

## Layout

Work screens share one centred column, up to 1600px wide. It has 16px side gutters, or 28px from 768px up, with 20px above and 40px below. The rooms board leaves 112px below it so the fixed selection bar does not cover the last row. The page title and its one-line summary come first, then any filters or form, then the list or table. Work pages use the shared `Page` component or follow its spacing. Gaps are mostly 8, 12 and 16px, with 24–32px between sections and 20px inside forms. Dense rows stay readable through alignment and dividers, not extra boxes.

Buttons, filters, fields and navigation links are at least 44px tall, and icon buttons are 44px square. A small checkbox or radio sits in a 44px label row. Fobs and plates are signs, not controls, so they can be smaller.

**The rack.** From 1024px, each floor is a row: a 96px label, a 12px gap, then cubbies 8px apart that wrap when they run out of room. The rack is only as wide as its widest floor, up to the page width. Below 1024px, the rack fills the column. Each floor name sits above a centred grid of 120px columns, and partly filled rows start at the left edge of that grid. Floors are 16px apart, top floor first. The rack has 12px padding, or 16px from 640px up.

**Other screens.** Forms use one column, or two from 768px up. The dashboard's three figures also stand side by side from 768px, and its two lists from 1024px. Rows on the Team and Housekeeping boards go from one column to two at 640px, then to four at 1024px. Inspection rows stay on one line from 1024px, and their buttons wrap below that. Settings puts its links beside the content from 1024px and limits forms to 576px.

**Tablet.** Below 1280px, the main navigation becomes a menu button and a 288px walnut drawer. The duty strip stays directly under the top bar. From 640px, the state filters and dropdowns wrap together.

**Phone.** Below 640px, state filters scroll sideways to the screen edge. Each is wide enough that the third is visibly cut off, so people know there is more. Below 768px, the user menu shows only the initials. A typical phone fits two cubbies per row at the same size. Dialog buttons stack with the main action on top, and the room panel fills the width. Tables scroll inside their own area, never the whole page.

### Named Rules

**The Fixed Cubby Rule.** Every cubby is 120×140px (7.5×8.75rem) on every screen size. Change the number of columns, never the size, and make the words fit.

**The Fingertip Rule.** Make every control at least 44px tall. If the visible part is smaller, make its clickable area 44px.

## Elevation & Depth

The system is mostly flat. Depth comes from colour layers: ivory on the light ground, and dark cubbies set into the walnut rack. Surfaces that stay on the page have no drop shadow. Only controls and layers that float above the page do.

### Shadow Vocabulary
- **Cubby recess** (`box-shadow: inset 0 2px 0 rgb(0 0 0 / 0.35)`): A hard line along the top that makes a cubby look set back.
- **Urgent ring** (`box-shadow: inset 0 2px 0 rgb(0 0 0 / 0.35), inset 0 0 0 2px var(--hms-urgent)`): An urgent cubby, always with its labelled band.
- **Selected ring** (`box-shadow: inset 0 0 0 2px var(--hms-brass)`): A selected cubby.
- **Selected and urgent ring** (`box-shadow: inset 0 0 0 2px var(--hms-brass), inset 0 0 0 5px var(--hms-urgent)`): Brass outside and magenta inside, so both can be seen.
- **Control lift** (`box-shadow: 0 1px 2px 0 rgb(0 0 0 / 0.05)`): Fields and filled or outline buttons. Filters have none.
- **Menu lift** (`box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1)`): Dropdown menus.
- **Overlay lift** (`box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1)`): Dialogs, the room panel and the navigation drawer.

Overlays are flat walnut tints with no blur. A side panel uses 25%, so the board still reads behind it; a dialog uses 40%, because it needs a decision first. Cubby colours change over 150ms. Dialogs fade and scale from 95% over 200ms. Side panels slide in over 500ms and out over 300ms. Nothing else on the rack moves, and no state depends on motion.

### Named Rules

**The Flat State Rule.** State fills are flat colour. Out of order's hard-edged diagonal hatch is the one pattern. Never use a gradient, glow or glass effect to show a state.

## Shapes

Shapes are small and firm, like hardware. Plates have 3px corners. Cubbies and controls have 4px corners, dialogs and the sign-in card 6px, and the rack and page surfaces 10px. Urgent tags have 2px corners.

The fob is the distinctive shape: nearly square at the top (4px) and deeply rounded at the bottom (16px), so it looks as if it hangs from a hook. Its edge adds a second cue to the state label:

- **Solid, no outer edge:** Ready and Dirty.
- **Dotted:** Assigned and Cleaning. A 2px dotted outline in the state colour, 2px outside the fob. Someone has the work.
- **Double:** Inspection. A 3px double outline, 1px outside the fob.
- **Dashed:** Occupied. A 2px dashed border around an empty fob.
- **Hatched:** Out of order. Diagonal stripes in 18% black across the fill.

Some states share an edge, so the edge alone does not identify a state. The label does.

Dashed borders mean something is missing: an occupied room's key, or the contents of an empty list. Normal surfaces and controls use solid borders.

## Components

### Buttons

Plain and solid, with actions named in words.

- **Shape:** Gently squared corners (4px), 44px tall. Standard buttons have 16px side padding, or 12px with an icon. Long actions in the room panel can wrap and grow taller.
- **Primary:** Walnut with Ivory Ink. Hover lowers the fill to 90%. In a room's actions, the likely next step is usually the primary button and comes first; only where no routine step applies does another kind of action lead.
- **Outline:** Ivory with a Control Edge border, turning Linen on hover. Used for secondary actions.
- **Ghost:** No fill until hover. Used for "Clear filters" and icon buttons. On the top bar, hover is a light 10% tint.
- **Destructive:** A brick fill confirms setting a room Out of order. In the room panel, the first step is a ghost button with brick text.
- **Urgent:** "Urgent request: guest waiting" is an outline button with magenta text and border. It fills with magenta on hover and spans the panel's two action columns from 640px up. "Clear urgent request" is an ordinary outline button.
- **On walnut:** "Assign selected" is brass with Plate Engraving text. Hover lowers it to 90%, and its focus outline is Lamp Ivory.
- **Focus / Disabled:** A 2px focus outline sits 2px outside the button. Disabled buttons are 50% opacity; when it isn't obvious why, short text explains, such as "Finish room 201 first."

### Chips

State filters are 44px tall with 4px corners, a colour dot, the state name and a count. Occupied has a dashed ring instead of a dot. An active filter is walnut with Ivory Ink and is also marked as pressed for screen readers. Front Office sees Ready first; supervisors see Dirty first. The ETA choices in dialogs (minute options) look the same without the dot.

### Cards / Containers

- **Corner style:** 10px.
- **Background and border:** Ivory with a thin Hairline border and no shadow.
- **Inside:** Forms have 20px padding. List rows have 16px side padding, are usually at least 56px tall, and are separated by Hairlines.
- **Use:** One surface holds a whole form, table or list. Team members, requests and reports are rows on one surface, not separate cards. Off-shift team rows get a light ground tint as well as their "Off shift" text.

Reuse `surfaceClass` and `formCardClass` from `resources/js/lib/styles.ts` for new page sections.

### Inputs / Fields

- **Style:** Ivory, at least 44px tall, with a Control Edge border, 4px corners and 12px side padding. Every field has a label. Filters show their labels, except the board's floor and category filters: their labels are only for screen readers, and their first options say "All floors" and "All categories".
- **Native fields:** Selects, date and time fields, text areas and file pickers use the shared field styles. The file picker has a Linen button inside it.
- **Checkboxes and radios:** Work screens use 18px native controls drawn in walnut, with a clear tick or dot, through the shared `hms-choice` utility. "Remember me" on sign-in is a 20px box with a 44px clickable area.
- **Focus:** Text inputs on work screens get a focus-coloured border and a 3px ring. Native fields, and everything on sign-in screens, use the 2px outline with a 2px gap.
- **Errors:** Invalid fields get a brick border. Sign-in errors appear below the field in medium-weight brick and are linked to it for screen readers. Page-level errors are a brick message on a faint brick tint (5% fill, 40% border), announced as an alert. Say what to do next.
- **Saving:** Disable the submit button while it sends. Keep dialog errors inside the dialog.

### Navigation

The 56px walnut bar holds the hotel name, the links for the person's role, notifications with an unread count, and the user menu. Links are Aged Ivory; the current one is white, semibold and underlined with 2px of brass. Its focus outline stays inside the bar. Front Office has a Setup menu for floors and rooms, staff, attendance and the hotel.

Below 1280px, the same links move to the walnut drawer. They are 44px tall, and the current one is white and semibold on a 10% light tint. Breadcrumbs appear only when there is more than one level. Setup tabs use a walnut fill for the current page.

**Duty strip.** Supervisors see this thin strip under the bar. It shows their duty state in words with a clock icon, and the Time in or Time out button. It is ivory with a green clock on duty, and Brass Wash with a Brass Ink clock off duty. Front Office does not see it.

**Sign-in.** A small version of the world: a brass plate with the key-fob mark and hotel name on a walnut header, above a plain ivory form. From 640px, it is a centred card up to 448px wide; below that, it fills the screen. The hotel name always comes from the hotel settings.

### Room plate

A brass plate with the room number in Big Shoulders Text, 3px corners and 4×10px padding. In lists and tables it is at least 56px wide, so numbers line up. The panel's plate is larger (1.875rem, 6×12px padding).

### Status fob

The same shape is used everywhere. On the rack it is 36px tall and at least 72px wide. In lists, tables and the panel it is 28px tall and at least 64px wide. Both sizes have 10px side padding and always show the label: Ready, Dirty, Assigned, Cleaning, Inspection, Occupied or Out of order. Occupied has no fill; its label is Aged Ivory on the rack and Quiet Ink on light surfaces. Elsewhere, an urgent room gets a separate 20px magenta "Urgent" tag next to its fob; on the rack, the band says it instead.

Use `ROOM_STATUS_META` in `resources/js/lib/hms.ts` for each state's label, colour and edge.

### Cubby

The whole 120×140px cubby is one button. From top to bottom it has a 20px top space, the brass plate, an 8px hook, the fob, then the two lines (2px apart) fixed 8px from the bottom.

- **Urgent:** A 16px magenta band reads "Urgent" across the top, with a 2px magenta ring.
- **Problem:** A 16px warning icon in Lifted Rust sits at the top left and is named in the cubby's spoken label.
- **Hover / focus:** Hover changes the fill. Focus is a 2px brass outline, 2px outside the cubby.
- **Open:** A tap opens the room panel without leaving the board. The room is kept in the page address, so links can open it directly.
- **Selecting (supervisors):** Dirty, Assigned and Occupied rooms become checkboxes, with an 18px box at the top right. Selected cubbies get the selected fill, a brass ring and a tick. Other cubbies are disabled and dimmed, but their urgent band and ring keep full strength. Each floor can select all its dirty rooms, and a walnut bar fixed to the bottom shows the selection and "Assign selected".

### Room panel

A side panel opens from the right on the light ground. It is 480px wide from 640px up and full width below that. The large plate and fob come first, with the category and floor below, then the facts, the actions this person can take, and any work done for a housekeeper. Open problems with photos and open requests appear only when there are any; the status record comes last. Hairlines separate sections, with 20px padding. Facts have a 120px label column. Actions are in one column, then two from 640px up. While loading, the panel shows a short message and placeholder shapes. It also says when a room no longer exists or there is nothing to do.

### Dialogs

Use dialogs for decisions that need input: choosing a housekeeper, adding a note, setting an ETA, reporting a problem or editing a record. They are centred on the light ground, with 6px corners, 24px padding and at least 16px of screen showing on each side. Dialogs are up to 512px wide, or 448px for room actions, and scroll inside when taller than the screen. The close button is 44px square. The rooms board stops refreshing while a dialog is open, and room actions use the state the person saw when they opened it.

### Tables

Tables sit on one ivory surface with a Brass Wash header in semibold Brass Ink, Hairline rows and tabular figures. Cells have 12px side padding, with 10px above and below in the header and 8px in the body. Row actions go on the right. Plates and fobs may appear in cells.

Use the shared `DataTable`. It is at least 640px wide and scrolls sideways in a named area that also works from the keyboard. Put page links below long lists. When a table is empty, keep its header and put a short message in one row.

### Empty states, loading and live updates

- **Whole page or board empty:** An ivory surface with a dashed border, centred text, and 40–48px above and below it.
- **Section empty:** The same surface with left-aligned Quiet Ink text and 24px above and below it.
- **List already on a surface:** A short Quiet Ink message in one row, with no extra border.
- **Wording:** Say what is missing, and what to do next when there is something to do. A filtered list says nothing matches, rather than that nothing exists. Keep empty states free of illustrations.
- **Live updates:** The rooms, dashboard and team boards refresh about every 7 seconds and the notifications every 10. Relative times update every 30 seconds. Updates never show a loading screen over the rack.

## Do's and Don'ts

### Do:
- **Do** show a state's written label every time, with its own colour and edge on the fob.
- **Do** take state labels, colours and edges from the shared status list, and the two cubby lines from the shared line function.
- **Do** keep every cubby 120×140px and change the number of columns to fit the screen.
- **Do** make every control at least 44px tall, and give fields, filters and outline buttons the Control Edge border.
- **Do** use Brass Ink for focus on light surfaces and Plate Brass on walnut, and mark every new walnut area so focus switches.
- **Do** let only names shorten in cubby lines; keep times, ages and lateness whole.
- **Do** say "done" for a stay-over clean and "Stay-over late" when it runs late.
- **Do** show every time in hotel time with the shared formatters.
- **Do** put related rows on one ivory surface with dividers, and let wide tables scroll inside their own area.
- **Do** keep the board visible behind the room panel and use dialogs for decisions that need input.

### Don't:
- **Don't** rely on colour, an edge or an icon alone to show a room's state or an urgent request.
- **Don't** use magenta for anything except urgent, or show it without the word.
- **Don't** put white text on Cleaning Amber or Plate Brass.
- **Don't** fill the Occupied fob. Its dashed outline means the key is out.
- **Don't** use Hairline as the only edge of a field or button; it is for dividers and surfaces.
- **Don't** resize cubbies, or use cubbies and the rack outside the rooms board. Plates and fobs can appear elsewhere.
- **Don't** use gradients, glows or glass to show a state. Only Out of order has its hatch.
- **Don't** put page surfaces inside other page surfaces.
- **Don't** use Big Shoulders Text for headings, buttons, labels or body text.
- **Don't** add a dark theme or use dark-theme styles. Walnut areas are part of the light theme.
- **Don't** show times in the device's time zone, or treat a typed ETA as device time.
