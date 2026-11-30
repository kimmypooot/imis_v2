# Hub Links Sync — design

Date: 2026-11-30. Status: approved approach (A); this document awaits approval.

## Why

Every connected system keeps its own copy of each person, linked to IMIS by
`imis_user_id`, and some record "who did it" in `*_imis_id` columns beside a
name. When IMIS user ids change (the November 2026 renumbering), those links
point at other people or at no one, and SSO signs staff in as the wrong
account. Today the fix is `deploy/relink-hub-users.php`, run from a terminal
with every system's `.env` path. The user wants to do this from IMIS instead:
see which systems are out of step and fix them with a click.

All systems' databases are on the same MySQL server as IMIS, and IMIS's
database user can read and write them (user, 2026-11-30).

## Goals

- A Super Admin page that lists every system with a database set, shows
  whether its links are in step with IMIS, and fixes them.
- A dry run ("Check") that changes nothing, and a "Sync" that applies exactly
  what a check would show, keeping the old values.
- One implementation of the matching rules, used by the page and by an
  Artisan command; the standalone script is retired.

## Non-goals

- Fixing SSO configuration (`IMIS_SSO_URL`, `SSO_HUB_HOSTS`, system URLs).
  The ETTS "Single sign-on is not available" error is that kind of problem.
- Syncing anything other than IMIS links (names, roles and offices already
  refresh at each SSO sign-in).
- Systems on another server, or reached over an API (approach B).
- A one-click undo. Old values are kept and can be downloaded; restoring is
  manual.

## Anti-goals

- Linking a person to someone else. A row that can't be matched with
  confidence is never pointed at a guess.
- Storing a database password readably, or showing it back on any page.
- Letting anyone but a Super Admin read or write other systems' databases.

## Approaches considered

- **A. IMIS syncs the databases itself (chosen).** Each system gets a
  database name (and optional credentials); IMIS connects and fixes the
  links. Works on the current single server, touches no system's code.
- **B. Each system exposes a relink endpoint.** Survives systems moving to
  other servers, but needs changes and redeploys in all 16 apps.
- **C. The page runs the existing script.** Fast to wire, but needs `.env`
  paths on disk and shell execution from the web; fragile and riskier.

## Design

### Settings per system (Admin → Systems)

New nullable columns on `applications`:

- `database_name`: the system's database on IMIS's MySQL server.
- `database_username`, `database_password`: only when that system's
  database needs its own login (copied from the system's `.env`). The
  password uses the `encrypted` cast and is `$hidden`, like `feed_key`; the
  form shows "set / not set" and a field to replace or clear it.

Shown in the system modal (`SystemModal.vue`) in a "Database" section,
editable with `applications.update`, visible only to users who can sync
(below). Validation: the name is a MySQL identifier (letters, digits, `_`,
`-`, `$`), and is not IMIS's own database. Host and port are always IMIS's.

`imis:export-systems` / `imis:import-systems` carry `database_name` and
`database_username`, never the password (database names may differ between
machines, so import only fills them when the target leaves them empty).

### Permission

New `PermissionName::HubLinksSync = 'hub_links.sync'`, not granted to any
role by default; Super Administrators pass via `Gate::before`. Routes use
`permission:hub_links.sync` plus a policy check, as every route does.

### The page: Admin → Hub Links Sync (`/admin/hub-links`)

```
Hub Links Sync                                     [Check all]
Keeps each connected system's links to IMIS people in step.

System            Database         Status                 Last sync
MsDeServe         new_msdeserve    59 to change           —            [Check] [Sync]
CARES             psed_app         Up to date             30 Nov, KMB  [Check]
ETTS              etts             133 left as is (no name) …          [Check]
BMIS              bmis             Can't connect          —            [Check]
Fuel Report       (no database)    —                      —
```

- Systems without a database are listed at the bottom, greyed, with a link
  to set one.
- **Check** shows a details panel per linked column: rows linked, to change,
  unmatched, left as is; then each change (`#row  label: old → new (by
  username/email/name/map/item number)`) and each unmatched row with what
  will happen (cleared / left as is). Nothing is written.
- **Sync** is offered only after a check that found changes. It asks for
  confirmation with the counts, re-runs the check server-side and applies
  that result; if a column is blocked (below) nothing in it is changed and
  the page says why.
- "Last sync" opens the run's changes and offers a CSV download of old and
  new values.
- Uses the shared components (tables, badges, alerts, row-action buttons,
  confirm dialog); flash results show as toasts.

### Matching rules (ported from the script, unchanged)

- Columns found: `imis_user_id`, `imis_plantilla_item_id`, and any column
  ending in `_imis_id`, in every table of the system's database (respecting
  table prefixes, e.g. PROCTAD's `proctad_`).
- `imis_user_id`: the row's `username`, then `email` (only if unique in
  IMIS), then a per-office merged account (`rbuy-samar` → `rbuy`), then the
  full name (only if exactly one IMIS person matches).
- `imis_plantilla_item_id`: by `plantilla_no` against IMIS item numbers.
- `*_imis_id`: by the name stored beside it (`<stem>` or `<stem>_name`). A
  value with no name is left as it is.
- Name overrides ("Name → username") are data, not code: the two current
  ones (`Don Mark D. Delos Reyes` → `dddelosreyes`, `Ma. Desiree D.
  Duzon-Lampaya` → `mtduzon`) are seeded, and the page lets a Super Admin
  add or remove them.
- Unmatched rows are cleared when the column allows NULL; otherwise the
  column is blocked and left untouched.
- A one-row-per-person column (not `action_officers`, not `*_imis_id`) is
  blocked when two rows would end on the same IMIS id.
- Applying: per column, one transaction; values are first parked above any
  real id, then set, so unique indexes never see duplicates mid-way.

### Records kept

- `hub_link_sync_runs`: application, user, started/finished, summary counts,
  outcome.
- `hub_link_sync_changes`: run, table, column, row id, old value, new value
  (NULL = cleared).
- One audit log entry per sync (system and counts only; no personal data).
- Checks are not stored; the page keeps the latest result per system in the
  session or cache only.

### Artisan command

`php artisan imis:sync-hub-links {system?} {--apply}` runs the same service:
without `--apply` it prints the check; with it, it syncs and records a run
(user = none, "console"). `deploy/relink-hub-users.php` is deleted and the
deployment runbook points to the command.

### Code shape

- `App\Support\Hub\HubLinkSync` (check / apply), returning plain arrays the
  controller passes as props; `App\Support\Hub\HubDatabase` builds a
  connection named per system by cloning IMIS's default connection config
  with the system's database and optional credentials, and purges it after.
- Uses Laravel's schema builder (`Schema::connection(...)->getTables()`,
  `getColumns()`) rather than raw `information_schema`, so tests can use a
  second SQLite connection as the "system database" (tests run on SQLite).
- `HubLinkSyncController` stays thin; `Admin/HubLinks/Index.vue` renders.
- Sidebar: under the admin "System" group, next to Systems / System Access.

## Constraints

- Same server, IMIS's DB user has access (user). Optional per-system
  credentials cover the exception.
- RA 10173: the page shows usernames and names from other systems; it is
  Super Admin only, and the sync is audited.
- Never touch IMIS's own `users` ids; this only rewrites the systems' links.
- What's New: one line in the 3.0.0-beta.3 draft (Improvements).
- `SystemModal.vue` has uncommitted edits of the user's (Saved state on the
  button); build on top of them, don't revert them.

## Left to the builder

- Exact column names and migration layout; whether the latest check lives in
  cache or session.
- Wording of statuses and messages (plain, like the rest of IMIS).
- Timeouts: one system's failure (can't connect, missing database) shows on
  its row and never stops "Check all".
