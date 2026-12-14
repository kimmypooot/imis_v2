# IMIS UI design system

The shared look for IMIS and the systems under the hub (JPortal, GAD Corner,
IPCRS, ICT SRTS, …). IMIS is the reference: when this guide and the code
disagree, `resources/css/app.css` and the **Design system** page
(`/design-system`, local only) win.

Stack: Tailwind CSS 4 (CSS-first, no `tailwind.config.js`), Vue 3, Inertia.

## Principles

- **Flat and quiet.** Cards are white with a 1px border and no shadow. Only
  floating layers (menus, dialogs) are elevated. No gradients, and no colored
  left-edge bars: mark active or status states with a tinted background, a
  full thin border, an icon or a dot.
- **Tokens, not values.** Colors, radii, shadows, type sizes, z-index layers
  and easing come from `@theme`. No raw palette classes (`gray-500`), no hex
  in components, no arbitrary `text-[13px]`, `z-[70]` or `rounded-[…]`.
- **Color is never the only signal.** Status shows a word as well as a tone.
- **Accessible by default.** Form-control edges meet 3:1, focus is always
  visible, motion respects `prefers-reduced-motion`, touch targets are 44px
  on phones.
- **Business logic stays out of components.** UI components render props and
  emit events.

## Adopting it in another system

1. **Stack.** Tailwind 4 with `@tailwindcss/vite`; load Poppins (400–700).
2. **Copy `app.css`** from IMIS into the system's stylesheet: the `@theme`
   block, the `@utility` entries (`z-tooltip`, `z-dialog`, `z-toast`,
   `skeleton`, `table-head`, `filter-control`, `form-control`,
   `scrollbar-on-dark`), the `@layer base` rules and the reduced-motion and
   phone input-size rules at the bottom. Do not copy `boot.css` unless the
   system has the same opening screen.
3. **Copy the components** it needs from `resources/js/Components/`
   (below). They depend only on Vue, Inertia's `Link` and each other.
4. **Keep one source.** Change a token in IMIS first, then re-copy. Do not
   fork values per system.
5. **Check against `/design-system`** side by side before release.

## Tokens (in `@theme`)

| Group | Tokens | Use |
|---|---|---|
| Brand | `csc-blue`, `-dark`, `-light`, `csc-red`, `-dark` | Identity only; use the semantic names below in components |
| Roles | `primary`, `primary-hover`, `accent`, `surface`, `surface-muted`, `border`, `border-strong`, `text`, `text-muted`, `focus-ring`, `focus-ring-on-dark` | `border` for cards and dividers; `border-strong` for form-control edges |
| Feedback | `success`, `warning`, `danger`, `info`, each with `-bg` and `-border` (plus `-hover` for success and danger); `bypass` | Alerts, badges, status. `danger` is the darker CSC red for AA contrast; `accent` (brand red) is decoration only |
| Charts | `chart-1`, `chart-2`, `chart-neutral` | Fixed series order |
| Radius | `sm` 4px, `md` 6px, `lg` 8px, `xl` 12px | `sm` badges/checkboxes, `md` controls and buttons, `lg` cards, `xl` modals and auth cards |
| Shadow | `shadow-menu`, `shadow-modal` | Menus/popovers, dialogs. Nothing else is shadowed |
| Type | Tailwind `xs`–`4xl`, plus `text-2xs` (11px), `text-compact` (13px), `text-stat` (26px) | See the type scale below |
| Layers | `z-10`–`z-50` in-page; `z-tooltip` 70, `z-dialog` 90, `z-toast` 95 | Header 40, sidebar 30, menus and modals 50 |
| Motion | `ease-standard`; animations `fade-in`, `rise`, `shimmer`, `shake`, `breathe` | Always pair with `motion-reduce:` |

### Type scale

| Class | Used for |
|---|---|
| `text-xl sm:text-2xl font-semibold text-primary` | Page title (one `h1`, from `PageHeader`) |
| `text-base font-semibold text-text` | Card title (`h2`, from `Card`) |
| `text-sm font-semibold text-text` | Sub-heading (`h3`) |
| `text-xs font-semibold tracking-wide text-text-muted uppercase` | Small section label |
| `text-sm` | Body |
| `text-compact` | Dense menus and table text |
| `text-xs text-text-muted` | Captions, helper text |
| `text-2xs` | Smallest labels |
| `text-stat font-bold` | Big figures |

## Components

All live in `resources/js/Components/`. Use these instead of raw markup.

- **UI:** `Button` (variants primary, secondary, outline, danger, success,
  ghost, link; sizes sm/md/lg), `ActionButton` (icon + tooltip), `Badge`
  (`pill` for counts), `StatusBadge`, `Card`, `PageHeader`, `Tabs`, `Table`,
  `DataTable`, `Pagination`, `EmptyState`, `Skeleton`, `Spinner`, `Icon`,
  `UserAvatar`, `StatTile` (counts up, bar fills on arrival), `Dropdown`,
  `Tooltip`, `ProgressBar` (determinate or indeterminate), `LoadingState`
  (in-panel spinner + line), `ErrorPage` (403/404/419/429/500/503).
- **Empty states:** never a bare "No … yet" line; use `EmptyState` in one
  of three forms. The default draws a blank record card with the `icon` in
  a badge at its corner, for an empty page, card or table (its default slot
  holds extras under the description, such as the leave card's
  brought-forward chips; `#action` holds a button). `compact` is the icon
  in a circle, for small cards, side panels and over an empty chart.
  `inline` is a small blank card beside the text, left-aligned, for a
  one-line note inside a section or a list (`<li>`/`<td>` keep their
  element and hold it). Values inside a table cell ("No access", "No
  change") and warnings stay plain text.
- **Forms:** `TextInput`, `PasswordInput`, `Select`, `Textarea`, `Checkbox`,
  `CheckboxGroup`, `Radio`, `Switch`, `FileInput`, `FormGroup`, `InputError`.
  For several files at once, IMIS's own `Components/Forms/MultiFileInput`
  (the same drop zone, then a removable list of the chosen files).
  A hint under a field is `<HelperText for="field-id">` (or the
  `helperText` prop on `TextInput`, `PasswordInput` and `FormGroup`), never a
  hand-written `<p>`: with `for`, `TextInput`, `Select` and `Textarea` link it
  (and an `InputError for="field-id"`) through `aria-describedby`, so screen
  readers read it, including hints shown only sometimes (`v-if`).
  After any submit the server rejects, the shell moves the cursor to the
  first field marked `:invalid` (or the field beside the first
  `InputError`), inside an open dialog if there is one
  (`focusFirstErrorAfterInvalidSubmits`), so mark invalid fields. Long forms
  also put `<ErrorSummary :errors="form.errors" />` at the top.
  For a compact field in a filter bar use `class="filter-control"`; for a
  one-off raw field use `class="form-control block w-full px-3 py-2"`.
- **Effects (in `app.css`):** `stagger` (children rise in turn, once per
  page), `card-interactive`, `ripple` (Button), the red page-load bar,
  `animate-pop`/`animate-ping-soft`. `Button` takes `icon`/`iconRight`;
  `Badge` takes `pulse`; `Card` takes `interactive`. All are flat: no
  gradients; every motion has a reduced-motion fallback.
- **Feedback:** `Modal` (solid brand-navy header by default; green for "Add", red for
  destructive), `ConfirmDialog`, `Alert`, and the toast/confirm
  host (`DialogHost`, `useDialog`; `focusCancel` makes the safe choice the
  default). Long forms call `useUnsavedChanges(form)` so leaving with unsaved
  changes asks "Leave without saving?" first. In a toast or flash message,
  wrap each dynamic part (name, reference, count, date) in `**…**` to show it
  bold: `"Access to **{$application->name}** was saved."`.
- **Guidance:** `PageHeader` shows "How does this work?" when the User Guide
  has an article for the page (the shared `help` prop, worked out by
  `UserGuide::articleFor` from each article's `link` and optional `pages`
  patterns in `config/user-guide.php`). Add or point an article there rather
  than writing help into a page; `:help="false"` hides the link.
- **Go to…:** Ctrl/⌘+K opens the kit's `CommandPalette` (the shell's
  `#command-palette` slot); "/" still focuses the header search. IMIS fills
  it from `Utils/navigation.js` (every sidebar area plus `accountNavItems`,
  by the sidebar's own permission and area rules). A new page appears there
  once it has a nav entry; give it `keywords` for words people may type
  that aren't in its name (e.g. "salary" for My Payslips).
- **Where a request is:** `ApprovalTrail` draws the steps a request takes
  (done, current with who has it, returned, stopped, still to come) from a
  `{ summary, steps }` the server builds with `App\Support\ApprovalTrail`.
  Leave applications, the PDS status card and SALN pages use it; a new
  approval flow should too, rather than its own list of badges.
- **Shell:** `AppShell` with `AdminLayout`, `PortalLayout`, `AccountLayout`
  and `AuthLayout`; `SidebarNav`, `UserMenu`, `HelpMenu`, `NotificationMenu`.

Choosing between similar pieces: `Badge` is a tag (rounded-md); `StatusBadge`
is a status with a dot; `Switch` applies immediately, `Checkbox` is saved
with a form; `Table` is for small static tables, `DataTable` for searchable,
sortable, paged lists. Tables that mirror a paper form keep their own
form-like header.

Lists of people put the person in one column with `PersonCell`: photo
(or initials), name (a link when there's a page for them) and one muted
line such as "Position · Office"; badges like "Separated" go in its slot.
Rows send the photo as `photo_url` (the user's `profile_photo_url`).
Tables don't scroll sideways: when there are too many figures, stack the
related ones in one cell with `CellFacts` (each label on its own small
line above its value), as on Age & Service, and drop the "#" column
(`:numbered="false"`). Long values such as office names take
`CellFacts wrap`. Keep every folded field in the export: give it its own
column with `hidden: true` (searched and exported, not drawn) and mark the
folded display column `export: false`.

A short list (a handful of rows) takes `:page-size-select="false"` to drop
the "Show N entries" picker. To pick one view of a list ("Pending",
"Approved"…), put `FilterButtons` in the Card's actions instead of
hand-built toggle buttons; Tabs are for panels that swap whole content.
Above a list on its own, use `variant="pills"` (chips with a count); for a
two- or three-way switch of views, `variant="segmented"`. Summary tiles
that also filter the list below them are `FilterTiles`.
Number fields use `TextInput` with `step` (e.g. `step="0.01"` for pesos),
`min` and `max`; without `step` the browser rejects decimals.

## Reusing this in other hub systems

Copy, in this order, so the look stays identical: the `@theme` block, `@utility`
blocks and keyframes in `resources/css/app.css`; `Components/UI/` (Button,
Spinner, ProgressBar, LoadingState, Skeleton, Collapse, Badge, Card, tables,
ErrorPage); `Components/Feedback/` (Modal, Alert, DialogHost);
`Composables/useCountUp.js`. Error pages render `ErrorPage` from a thin page per
status (see `Pages/Errors`). Keep it flat: no gradients, no container shadows.

## Rules for new code

- Reach for a component first; if none fits, build from tokens, and if it
  will be used twice, add it to `Components/UI` and to the Design system page.
- Labels on every field; errors next to the field; destructive actions go
  through `ConfirmDialog`.
- Cards and stat tiles sit 12px apart: `gap-3` in a grid, `space-y-3` in a
  stack, `mt-3` / `mb-3` when a card or a banner above cards needs a margin.
  Spacing inside a card (fields, lists, padding) is the card's own business.
- Colors come from the tokens (and their `-fg` text tokens), never Tailwind's
  fixed palette (`text-gray-500`, `bg-blue-600`) or hex values; no colored
  left-edge accent bars.
- The office is "the Human Resource Division" in anything staff read.
- `npm run lint` (ESLint) and `npm test` (Vitest, `tests/js/`) check these
  and run in CI with the PHP suite; `tests/js/ui-conventions.test.js` lists
  the few deliberate exceptions.
- Every transition has `motion-reduce:transition-none`.
- Print pages (`*Print.vue`) are exempt: they mirror official paper forms and
  keep their own pt and hex values.
- There is a dark theme: `data-theme="dark"` on `<html>`, set by `useTheme`
  (and the inline script in `app.blade.php`, so the first paint is right) and
  switched from "Appearance" in the user menu (light, dark or follow the
  system). Only the tokens change (`:root[data-theme='dark']` in
  `@cscro8/ui/tokens.css`), so components follow on their own: use tokens,
  including the `-fg` text tokens, never fixed colors, and give any new color
  token a dark value too. Printing always stays light.

## Known gaps

- Compact inline tables (plantilla history, payroll profile, PDS lists) still
  use their own header style instead of `table-head`.
- `NotificationMenu` has its own open/close logic (it loads on open and has
  a phone-width panel) rather than using `Dropdown`.
- Executive `MetricTile` and `SystemTile` are executive-specific and are not
  merged into `StatTile`.
