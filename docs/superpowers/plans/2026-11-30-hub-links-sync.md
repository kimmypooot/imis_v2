# Hub Links Sync Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Super Admin page and Artisan command in IMIS that check and fix every connected system's links to IMIS people (`imis_user_id`, `imis_plantilla_item_id`, `*_imis_id`) directly in its database.

**Architecture:** Each `Application` gets an optional database name (+ optional encrypted login). `HubDatabase` opens a connection to it cloned from IMIS's default connection; `HubLinkSync` ports the matching rules of `deploy/relink-hub-users.php` (check = dry run, apply = transactional update recording old values). A thin controller + one Inertia page, and `imis:sync-hub-links`, both call the service.

**Tech Stack:** Laravel 13, Inertia v3 + Vue 3 (JS), Tailwind, MySQL (tests: SQLite in memory), PHPUnit.

**Spec:** `docs/superpowers/specs/2026-11-30-hub-links-sync-design.md`

## Global Constraints

- JavaScript only; reuse `resources/js/Components/` (DataTable, Badge, Alert, Button, Modal/confirm, row-action buttons); tokens only, no fixed colors; no left color bars.
- Every route: `permission:` middleware **and** a policy check. New permission `hub_links.sync` (`PermissionName::HubLinksSync`), granted to no role (Super Admin passes via `Gate::before`).
- `database_password` uses the `encrypted` cast, is in `$hidden`, never sent to the browser; the page only gets `has_database_password: bool`.
- Database name rule: `regex:/^[A-Za-z0-9_$-]{1,64}$/`, and not equal to `config('database.connections.'.config('database.default').'.database')`.
- Default name overrides (seeded rows): `Don Mark D. Delos Reyes` → `dddelosreyes`, `Ma. Desiree D. Duzon-Lampaya` → `mtduzon`.
- Park value during apply: `new + 100000000`.
- Migrations use the project's current date prefix (`2027_05_07_0900NN_…`); What's New goes into the `3.0.0-beta.3` draft (Improvements) via a `note_…_in_v3_beta_3` migration like `2027_05_06_090001_note_dashboard_tips_in_v3_beta_3.php`.
- `resources/js/Components/Admin/SystemModal.vue` has the user's uncommitted edits (Saved button state); build on them, never revert.
- Run `vendor/bin/pint --dirty --format agent` before each commit that touches PHP.

## Review Focus

1. A system whose database is missing or unreachable — the row shows "Can't connect: <reason>" and "Check all" still checks the rest. (Task 4 test `check_all_continues_past_a_system_that_cannot_connect`.)
2. A name that matches two IMIS people, or an email two IMIS accounts share — never linked; reported unmatched. (Task 2 tests `ambiguous_name_is_never_linked`, `shared_email_is_not_used`.)
3. Data changed between Check and Sync — Sync recomputes and applies its own result, not the stale preview. (Task 2 test `apply_recomputes_instead_of_trusting_a_preview`.)
4. Database name set to IMIS's own database — rejected on save. (Task 3 test `database_name_cannot_be_imis_own_database`.)
5. Password leaking to the page or export. (Task 3 tests `database_password_is_never_sent_to_the_page`, `export_omits_database_password`.)

---

### Task 1: Schema, models, permission

**Files:**
- Create: `database/migrations/2027_05_07_090000_add_database_to_applications.php` (`database_name` string(64) nullable, `database_username` string(64) nullable, `database_password` text nullable — after `feed_key`)
- Create: `database/migrations/2027_05_07_090001_create_hub_link_sync_tables.php`:
  - `hub_link_sync_runs`: id, `application_id` FK cascade, `user_id` FK nullable nullOnDelete, `changed` uint, `cleared` uint, `blocked` uint, `outcome` string(20) (`done`|`problems`), timestamps
  - `hub_link_sync_changes`: id, `hub_link_sync_run_id` FK cascade, `table_name` string, `column_name` string, `row_id` ubigint, `old_value` ubigint nullable, `new_value` ubigint nullable, `label` string nullable
  - `hub_link_name_overrides`: id, `name` string unique, `username` string, timestamps; seeds the two defaults
- Create: `database/migrations/2027_05_07_090002_add_hub_links_sync_permission.php` (pattern of `2027_05_03_090001_grant_employment_certificates_to_hr_staff.php`, no role grant; display name "Hub Links Sync")
- Create: `app/Models/HubLinkSyncRun.php`, `app/Models/HubLinkSyncChange.php`, `app/Models/HubLinkNameOverride.php`
- Modify: `app/Models/Application.php` (fillable `database_name`, `database_username`; `database_password` encrypted + hidden, set only via `setDatabasePassword(?string)`; `hubLinkSyncRuns(): HasMany`)
- Modify: `app/Enums/PermissionName.php` (`HubLinksSync = 'hub_links.sync'`), `app/Enums/AuditEvent.php` (`HubLinksSynced = 'hub_links.synced'`, `HubLinkOverrideChanged = 'hub_links.override_changed'`)
- Modify: `database/seeders/RolePermissionSeeder.php` only if it enumerates `PermissionName::cases()` without a role (check; it must create the permission on a fresh install)
- Test: `tests/Feature/Admin/HubLinksSchemaTest.php`

**Interfaces:**
- Produces: `Application::$database_name`, `$database_username`, `$database_password` (decrypted), `Application::setDatabasePassword(?string $password): void`, `Application::hubLinkSyncRuns()`, `HubLinkSyncRun::changes(): HasMany`, `HubLinkNameOverride::asMap(): array<string,string>` (name → username).

- [ ] **Step 1: Write failing tests** — `database_password_is_encrypted_at_rest` (save via `setDatabasePassword('s3cret')`; raw `DB::table('applications')->value('database_password')` ≠ `'s3cret'`; model reads `'s3cret'`; `toArray()` lacks the key); `default_name_overrides_are_seeded` (`HubLinkNameOverride::asMap()` contains both defaults); `hub_links_sync_permission_exists` (`DB::table('permissions')->where('name','hub_links.sync')->exists()`).
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Admin/HubLinksSchemaTest.php` — expect FAIL.
- [ ] **Step 3: Implement** the migrations, models and enum cases above.
- [ ] **Step 4: Run** the same test — expect PASS; also `php artisan migrate` locally.
- [ ] **Step 5: Commit** `Add database settings to systems and hub link sync records`.

### Task 2: The sync service

**Files:**
- Create: `app/Support/Hub/HubDatabase.php`
- Create: `app/Support/Hub/HubLinkSync.php`
- Create: `app/Support/Hub/HubDatabaseUnavailable.php` (RuntimeException)
- Test: `tests/Feature/Hub/HubLinkSyncTest.php`

**Interfaces:**
- Consumes: Task 1 models.
- Produces:
  - `HubDatabase::connection(Application $application): \Illuminate\Database\Connection` — clones `config('database.connections.'.config('database.default'))` into `database.connections.hub_{id}`, replaces `database`, and `username`/`password` when the system has its own; runs `select 1`; throws `HubDatabaseUnavailable` (message without credentials) on failure or when `database_name` is empty. `HubDatabase::forget(Application $application): void` purges it. Bound as a singleton so tests swap it with `$this->app->instance(HubDatabase::class, $fake)`.
  - `HubLinkSync::check(Application $application): array` returning
    `['columns' => list<array{table:string, column:string, linked:int, changes:list<array{row_id:int, label:string, old:int, new:int, how:string}>, unmatched:list<array{row_id:int, label:string, old:int, why:string, action:'cleared'|'left'}>, unnamed:int, blocked:?string}>, 'to_change' => int]`
  - `HubLinkSync::apply(Application $application, ?User $actor): HubLinkSyncRun` — runs `check()` itself, skips blocked columns, applies each column in its own transaction (park → set → clear), records a run + one `HubLinkSyncChange` per change/clear, writes the audit entry `AuditEvent::HubLinksSynced` with counts only, then `forget()`.

Matching rules are exactly the spec's "Matching rules" section and `deploy/relink-hub-users.php` (read it; port `findPerson`, the name variants, the merged-account rule, the email-uniqueness filter, the `<stem>`/`<stem>_name` lookup, nullable → cleared else blocked, duplicate-target block except `action_officers` and `*_imis_id`). Discover tables/columns with `Schema::connection($name)->getTables()` / `getColumns($table)` (`name`, `nullable`), not `information_schema`. IMIS people come from `User` (`username`, `email`, `name`, `first_name`, `middle_name`, `last_name`), items from `PlantillaItem::item_number`, overrides from `HubLinkNameOverride::asMap()`.

Test setup: `config(['database.connections.hub_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']])`; fake `HubDatabase` returning `DB::connection('hub_test')`; build a `users` table (id, username, email, name, imis_user_id nullable unique) and an `appointments` table (id, received_by, received_by_imis_id nullable) there.

- [ ] **Step 1: Write failing tests:**
  - `check_finds_stale_links_by_username` — IMIS user `kmbanoyo` id X; hub row `imis_user_id = X+3`; `check()` → one change `old X+3 → new X`, `how 'username'`; nothing written.
  - `secondary_imis_id_columns_match_by_name_beside_them` — `received_by='Kim Benedick M. Banoyo'`, stale id → change by `'name'`; a row with `received_by NULL` counts in `unnamed` and is not changed.
  - `ambiguous_name_is_never_linked` — two IMIS users with the same full name, hub row with only that name → `unmatched`, `why 'name matches several people'`.
  - `shared_email_is_not_used` — two IMIS users share an email; hub row has only that email → unmatched.
  - `name_override_maps_to_username` — hub name `Ma. Desiree D. Duzon-Lampaya` → `mtduzon`'s id, `how 'map'`.
  - `apply_updates_and_records_old_values` — after `apply()`: hub row has the new id; one run with `changed 1`; change row has old/new; audit log has `hub_links.synced`; second `check()` → `to_change 0`.
  - `apply_recomputes_instead_of_trusting_a_preview` — run `check()`, then change the hub row's username to another IMIS user, then `apply()` → links to the second user.
  - `unique_column_with_two_rows_on_one_person_is_blocked` — two hub users both resolving to one IMIS id → that column `blocked` non-null, nothing changed.
  - `unmatched_rows_are_cleared_when_nullable` — `imis_user_id` row with unknown username/name → after apply it is NULL and the change row has `new_value NULL`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Hub/HubLinkSyncTest.php` — expect FAIL.
- [ ] **Step 3: Implement** `HubDatabase`, `HubDatabaseUnavailable`, `HubLinkSync`.
- [ ] **Step 4: Run** — expect PASS.
- [ ] **Step 5: Commit** `Check and fix hub systems' IMIS links from IMIS`.

### Task 3: Database settings on the Systems form, export/import

**Files:**
- Modify: `app/Http/Requests/Application/UpdateApplicationRequest.php`, `StoreApplicationRequest.php` (rules for `database_name`, `database_username` nullable string max 64, `database_password` nullable string max 255, `database_password_clear` boolean; the database fields are `prohibited` unless the user `can('hub_links.sync')` — Global Constraints' name rule)
- Modify: `app/Http/Controllers/Admin/ApplicationController.php` (save the fields; password via `setDatabasePassword` only when filled or cleared; index props add `database_name`, `database_username`, `has_database_password`, and `can_manage_database`)
- Modify: `resources/js/Components/Admin/SystemModal.vue` (a "Database" section shown when `can('hub_links.sync')`: name, username, password field with "set / not set" hint and a Clear switch)
- Modify: `app/Console/Commands/ExportSystemSetup.php` / `app/Support/SystemAccess/SystemSetup.php` (`SYSTEM_FIELDS` gains `database_name`, `database_username`; import fills them only when the target's are empty)
- Test: `tests/Feature/Admin/ApplicationsTest.php` (add), `tests/Feature/...` existing export/import test (add)

**Interfaces:**
- Consumes: Task 1 `Application` fields.

- [ ] **Step 1: Write failing tests** — `super_admin_saves_database_settings` (PUT with name `etts`, username, password → stored, password decrypts); `database_name_cannot_be_imis_own_database` (422 on `database_name`); `database_password_is_never_sent_to_the_page` (index props contain `has_database_password: true` and no `database_password` anywhere in the JSON); `database_fields_need_hub_links_sync` (user with only `applications.update` sending `database_name` → 422/403, field unchanged); `export_omits_database_password` (export file has `database_name`, lacks `database_password`).
- [ ] **Step 2: Run** the two test files — expect FAIL.
- [ ] **Step 3: Implement** the changes above.
- [ ] **Step 4: Run** — expect PASS; `npm run build` succeeds.
- [ ] **Step 5: Commit** `Let Super Admins set each system's database`.

### Task 4: Hub Links Sync page

**Files:**
- Create: `app/Policies/HubLinkSyncPolicy.php` (`viewAny`, `sync`, `manageOverrides` → `hasPermission('hub_links.sync')`; register like the others)
- Create: `app/Http/Controllers/Admin/HubLinkSyncController.php` — `index()`, `check(Application)`, `checkAll()`, `sync(Application)`, `run(HubLinkSyncRun)` (CSV download), `storeOverride()`, `destroyOverride(HubLinkNameOverride)`
- Modify: `routes/web.php` near the `admin/applications` block, all under `permission:hub_links.sync`:
  `GET admin/hub-links` `admin.hub-links.index`; `POST admin/hub-links/check` `admin.hub-links.check-all`; `POST admin/hub-links/{application}/check` `admin.hub-links.check`; `POST admin/hub-links/{application}/sync` `admin.hub-links.sync`; `GET admin/hub-links/runs/{run}` `admin.hub-links.run`; `POST admin/hub-links/overrides` / `DELETE admin/hub-links/overrides/{override}`
- Create: `resources/js/Pages/Admin/HubLinks/Index.vue`
- Modify: `resources/js/Utils/navigation.js` (User Management group, after System Access: `{ label: 'Hub Links Sync', href: '/admin/hub-links', icon: 'key', permission: 'hub_links.sync' }`), `resources/js/Pages/Admin/Index.vue` (same tile)
- Test: `tests/Feature/Admin/HubLinkSyncPageTest.php`

**Interfaces:**
- Consumes: `HubLinkSync::check/apply`, `HubDatabase` (Task 2), Task 1 models.
- Produces: props `systems: list<{id, name, database_name, status: 'unchecked'|'up_to_date'|'to_change'|'unavailable', to_change:int, error:?string, last_run:?{id, at, by, changed, cleared}, report:?<check() array>}>`, `overrides: list<{id, name, username}>`. The latest check per system is kept in cache under `hub-links.check.{application_id}.{user_id}` for 30 minutes.

`check`/`checkAll`/`sync` redirect back to index with a flash toast; `checkAll` catches `HubDatabaseUnavailable` per system. Systems without `database_name` come last with status null and a link to Manage Systems. Sync button only when `status === 'to_change'`, confirm dialog with the counts. Report details in an expandable row per column (changes and unmatched lists, blocked reason as a warning Alert).

- [ ] **Step 1: Write failing tests** — `page_is_super_admin_only` (user without the permission → 403 on index, check, sync); `index_lists_systems_with_and_without_database`; `check_stores_report_without_writing` (fake `HubDatabase` as Task 2; hub row unchanged; index shows `status 'to_change'`); `sync_applies_and_lists_last_run`; `check_all_continues_past_a_system_that_cannot_connect` (one system's fake throws `HubDatabaseUnavailable` → that row `unavailable` with error, the other `to_change`); `run_downloads_csv_of_old_and_new_values`; `overrides_can_be_added_and_removed` (audited `hub_links.override_changed`).
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Admin/HubLinkSyncPageTest.php` — expect FAIL.
- [ ] **Step 3: Implement** policy, controller, routes, page, navigation.
- [ ] **Step 4: Run** — expect PASS; `npm run build`; open `/admin/hub-links` locally and Check all against the real local databases after setting each system's database name (all 16 should show "Up to date").
- [ ] **Step 5: Commit** `Add the Hub Links Sync page`.

### Task 5: Command, retire the script, notes

**Files:**
- Create: `app/Console/Commands/SyncHubLinks.php` — `imis:sync-hub-links {system? : id or name} {--apply}`; prints per column `table.column  N linked, N to change, N unmatched[, N without a name (left as is)]` plus each change, like the script; returns 0, or 2 when any column is blocked or a system can't connect.
- Delete: `deploy/relink-hub-users.php`; Modify: `.gitignore` (drop the `relink-backup-*.csv` lines), `deploy/dump-hub-databases.sh` header comment (point to the page / command)
- Modify: `docs/architecture.md` (short "Hub Links Sync" section under the hub systems), `docs/production-deployment.md` (after importing hub databases: set each system's database name, then Check all / `imis:sync-hub-links --apply`)
- Create: `database/migrations/2027_05_07_090003_note_hub_links_sync_in_v3_beta_3.php` — one `improvement` item: "Super Administrators can check and fix each connected system's links to IMIS accounts from Hub Links Sync, after accounts are renumbered or a system's database is moved."
- Test: `tests/Feature/Console/SyncHubLinksCommandTest.php`

- [ ] **Step 1: Write failing tests** — `dry_run_reports_without_changing` (output contains `to change`; row unchanged); `apply_fixes_and_records_a_run_without_a_user` (run `user_id` NULL).
- [ ] **Step 2: Run** — expect FAIL.
- [ ] **Step 3: Implement** the command, delete the script, update docs and the note migration.
- [ ] **Step 4: Run** the full suite `php artisan test --compact` — expect PASS; `php artisan migrate`; `php artisan imis:sync-hub-links` locally prints 0 to change for every system with a database set.
- [ ] **Step 5: Commit** `Add imis:sync-hub-links and retire the relink script`.
