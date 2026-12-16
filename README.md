<div align="center">

# CSC RO VIII IMIS

**The next-generation Integrated Management Information System of the Civil Service Commission, Regional Office VIII**

One portal for the office's systems, services, people and reporting.

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Vue](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)
![Inertia](https://img.shields.io/badge/Inertia.js-3-9553E9?logo=inertia&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)

</div>

---

## Overview

CSC RO VIII IMIS replaces the legacy PHP IMIS. It is the staff-facing hub for
the regional office: a directory of internal systems and services with
single sign-on, a full Human Resources suite, an executive dashboard for top
management, and the administration tools to run it all.

Features carried over from the legacy system keep its behavior. Where the
legacy system had no counterpart (payroll, SALN, NOSA & NOSI, the executive
dashboard, the Calendar of Activities), the feature is new.

IMIS 3 is in development until its public launch as **3.0.0** in January 2027
(the legacy IMIS ended at 2.7.0). Until then there is one pre-release a month,
each with What's New notes: 3.0.0-beta.1 (October 2026), 3.0.0-beta.2
(November 2026) and 3.0.0-beta.3 (December 2026), the last beta.

## Features

### Portal and directory
- **Command-center dashboard**: an "At a glance" stat strip, "Needs your
  attention", a "Get set up" checklist, the Systems Directory with division
  drill-down, and a side column with Coming up (mini calendar and the next
  7 days), announcements and system status
- **Quick-access dock** on the welcome banner (File Leave, My DTR, My
  Payslip, My PDS, the calendar)
- **Applications, services and organizational units** directories with global
  search and a **Ctrl+K** page jumper; inactive or restricted records return a
  plain 404
- **Single sign-on** into connected systems, including legacy PHP subsystems
  (see [`docs/architecture.md`](docs/architecture.md#legacy-bridge--single-sign-on--implemented)),
  and **single sign-out** for the Laravel hub systems
  ([`docs/sso-logout.md`](docs/sso-logout.md))
- **Per-system roles**, separate from IMIS platform roles
- **Calendar of Activities** (`/activities`): each office posts its own
  activities, one-off or repeating; PALD curates them, clashes are flagged,
  and the monthly sheet prints or downloads as Excel
- **User Guide** linked from each page, What's New notes, committees and
  announcements
- **Notifications**: in-app bell, queued email and optional Web Push

### Hub systems
JPortal, GAD Corner, IPCRS, ICT SRTS, HUMANS, TRAINS, PROCTAD, ETTS, CARES,
Recruitment and ERIS are registered under the hub. The Laravel systems sign
in through IMIS and keep each person's IMIS user id. Bearer-token APIs under
`/api/v1/*` serve directories and employee feeds to Recruitment, JPortal,
ICT SRTS, ETTS, IPCRS, BMIS ([`docs/bmis-feed.md`](docs/bmis-feed.md)),
PROCTAD, CARES and TRAINS. Integration tokens are managed in Admin, and tokens
expiring within 14 days are flagged.

### Human Resources
Replaces the legacy PRISM, ldms and LMS subsystems.

| Area | What it covers |
|------|----------------|
| Employee record | Core employee profile, reassignment history between offices, non-plantilla personnel, Age & Service roster |
| Personal Data Sheet | CS Form 212 (Revised 2026), edited part by part; passport-size photo; signed by hand, with the e-signature or by PNPKI; HR verification; printed on the official form or downloaded as CSC's Excel form |
| 201 File | Document storage per employee; signed PDS, SALN and NOSA/NOSI copies are filed here |
| Learning & Development | Training log, HRD review queue, dashboard and reports |
| Plantilla | Positions, appointments, salary schedules, staffing, title-mismatch checks, "Record past period" backfill |
| Service Record | Built from plantilla periods, standard CSC columns |
| Leave | Leave types, holidays, credit ledger, accrual, leave card, filing on CS Form 6, supervisor → HR → Head approval with OIC designations and delegation while out of office, approval trail, Wellness Leave (CSC MC No. 01, s. 2026), monetization, flexible work, reports, calendar |
| Daily Time Record | DTR self-entry and verification, biometric log upload with preview, monitoring by office, HRD punch editing, Excel export, tardiness reminders |
| Payroll | Pay components and profiles, loans, monthly payrolls (prepared by HRD, withholding tax by Accounting, released once at month end), payroll workbook check and import, General Payroll, remittances, reconciliation, payslip requests |
| SALN | 2025 SALN Form (CSC Res. No. 2500632): encode, print on the official form, HRD receives the hard copy, SALN Committee review, oath before the Regional Director, signed scan to the 201 File |
| NOSA & NOSI | Generated from the plantilla and salary schedules, printed on the RO VIII templates with the signature space blank, filed to the 201 File |

Staff can also download a copy of their own data and request corrections to
their record, which HR reviews.

HR data is personal data under RA 10173: access is permission-gated, and every
access by someone other than the employee is audited.

### Executive Dashboard
Scheduled snapshots of every module, summary feeds from connected systems
(contract in [`docs/executive-feed.md`](docs/executive-feed.md)), targets,
alerts and a weekly summary. JPortal, GAD Corner, TRAINS and PROCTAD serve a
feed so far.

### Administration
- Users, roles and permissions, with permission preview; bulk
  activate/deactivate
- Account lifecycle and bulk user import
- Manage Systems with Active/Inactive tabs; retired or never-used systems can
  be deleted
- Audit and activity logs, plus a "who accessed my record" page for staff
- System settings: security policy, automatic backups, log retention,
  scheduled-task controls, notification settings, email templates, branding
- System health checks and maintenance mode
- Privacy notice at `/privacy`
- Feedback from staff

### Experience
- Light and dark themes (Appearance in the user menu); printing stays light
- Installable as an app on phones and desktops
- Fingerprint / face sign-in with passkeys (WebAuthn), with the password as
  the fallback
- Forms warn before leaving with unsaved changes, move to the first error and
  word validation messages in plain language
- Built on the shared UI kit `@cscro8/ui` (`../csc-ui`) and the design system
  in [`docs/ui-design-system.md`](docs/ui-design-system.md), live at
  `/design-system` locally

## Tech Stack

| Layer        | Technology                                          |
|--------------|-----------------------------------------------------|
| Backend      | Laravel 13, PHP 8.4                                 |
| Frontend     | Vue 3 (Composition API), Inertia.js 3               |
| Styling      | Tailwind CSS v4                                     |
| UI kit       | `@cscro8/ui` (local package at `../csc-ui`)         |
| Database     | MySQL / MariaDB                                     |
| Build tool   | Vite                                                |
| Sign-in      | Sessions, plus passkeys (`laravel/passkeys`)        |
| Spreadsheets | PhpSpreadsheet (PDS, CS Form 6, calendar, payroll)  |
| Tests        | PHPUnit                                             |

JavaScript only. The project does not use TypeScript.

## Getting Started

### Requirements

- PHP 8.3+ (8.4 recommended)
- Composer 2.x
- Node.js 20+ and npm
- MySQL 8+ or MariaDB 10.4+
- Git
- The shared UI kit checked out next to this repository at `../csc-ui`
  (`npm install` links it from there)

### Installation

```bash
git clone <repository-url> new-imis
cd new-imis
composer install
npm install
cp .env.example .env
php artisan key:generate
```

> [!WARNING]
> `APP_KEY` encrypts sensitive HR data (PDS identity numbers, items 34–40,
> signed PDS submissions and SALNs). Back it up, and never change or lose it
> in an environment that holds real data.

### Database

1. Create the database:
   ```sql
   CREATE DATABASE csc_ro8_imis CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Set `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in `.env`.
3. Migrate and seed the reference data (the `super-admin` role and permission
   set, default settings and the 15 CSC RO VIII offices). No demo records or
   test accounts are seeded.
   ```bash
   php artisan migrate
   php artisan db:seed
   ```
4. Optionally import the legacy IMIS data (accounts with their existing
   passwords, systems and roles, access, committees, announcements, release
   notes and sign-in history). One person's per-office legacy accounts are
   merged into one account. Read it from a dump, from an existing schema, or
   from the live legacy database set by `LEGACY_DB_*`:
   ```bash
   php artisan imis:import-legacy path/to/db_imis.sql
   php artisan imis:import-legacy --database=legacy_schema
   php artisan imis:import-legacy --live
   ```
   Legacy data holds real staff records. Never commit a dump or copy one into
   this repository.

   Other imports: `imis:import-plantilla`, `imis:import-legacy-ld`,
   `imis:import-legacy-leave`, `imis:import-leave-cards` and
   `imis:import-payroll-workbook` (run each with `--help`). A first
   production install follows
   [`docs/production-deployment.md`](docs/production-deployment.md).

There is no public registration. For a local account:

```bash
php artisan tinker --execute="App\Models\User::factory()->create(['username' => 'you']);"
```

The factory's default password is `password`. Sign-in is by **username**.

### Run

```bash
composer run dev      # Laravel server + queue listener + Vite
php artisan serve     # Laravel server only
npm run dev           # Vite dev server only
```

To open the dev site from a phone on the LAN, set `VITE_DEV_HOST=auto` in
`.env`.

### Build

```bash
npm run build         # production frontend build
php artisan optimize  # cache config, routes and views
```

### Test

```bash
php artisan test
```

The application itself runs on MySQL/MariaDB. Only the test suite uses a
throwaway in-memory SQLite database (see `phpunit.xml`), so tests never touch
your real data.

## Operations

- **Scheduler**: production needs the usual cron entry. It also runs the
  queue worker (notifications are queued), expires idle sign-ins, runs
  backups, accrues leave, sends reminders and collects dashboard snapshots.
  Each task can be paused in System Settings:
  ```
  * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
  ```
- **Health check**: Admin → System Health, or `php artisan imis:health`
  (add `--strict` to fail on warnings). Run it after every deploy.
- **Mail**: locally `MAIL_MAILER=log` writes emails, including password-reset
  links, to `storage/logs/laravel.log`.
- **Sessions**: sign-ins end after `SESSION_LIFETIME` minutes idle (default
  120) or `SESSION_ABSOLUTE_LIFETIME` in total (default 480). "Remember me"
  sign-ins are exempt.
- **HTTPS**: set `SESSION_SECURE_COOKIE=true` once served over HTTPS. Behind
  an HTTPS proxy, set `TRUSTED_PROXIES`.
- **Push notifications**: generate VAPID keys once per server with
  `php artisan webpush:vapid` and keep them, since new keys cut off every
  device already subscribed. Push needs HTTPS and must be allowed in System
  Settings.
- **Hub sign-in and feeds**: `SSO_HUB_HOSTS` and `LEGACY_SSO_HOSTS` list the
  hosts allowed to receive sign-in tokens. Each feed API has its own
  `*_API_TOKEN` in `.env`; an empty token turns that feed off.

## Security

- Session-based authentication by username. 5 failed sign-ins per username
  and IP lock that pair out for 15 minutes, with an account-wide limit on
  top. Passkeys are optional, and IMIS never sees a fingerprint.
- Authorization is roles → permissions on Laravel Gates and Policies. Every
  route has `permission:` middleware **and** a policy check; frontend
  `can()` helpers only hide UI.
- The `super-admin` role bypasses permission checks and cannot be
  self-assigned.
- External URLs are validated as `http(s)` only, and directory cards never
  redirect to a stored URL.
- Error pages never expose stack traces, SQL, paths or environment values.
- Sensitive HR fields (PDS identity numbers, items 34–40, signed PDS
  submissions, SALNs) are encrypted at rest with `APP_KEY`.
- Security headers, trusted hosts, and capped XLSX parsing with no network
  access for uploads and imports.

## Project Structure

```
app/
  Enums/            Status, Visibility, PermissionName, ...
  Http/             Controllers (thin), Middleware, Form Requests, Resources
  Models/           Eloquent models and shared concerns
  Policies/         One policy per resource
  Support/          Domain logic (HR, activities, executive, integrations, ...)
  Console/Commands/ imis:* commands (imports, health, backup, accrual, ...)
resources/
  css/app.css       Tailwind entry and design tokens (@theme)
  js/
    Pages/          Inertia pages
    Components/     UI, Forms, Navigation, Feedback, Portal, ...
    Layouts/        AuthLayout, AppShell, PortalLayout, AdminLayout, AccountLayout
routes/             web, auth, portal, admin, api (hub feeds), console (schedule)
database/           migrations and seeders
docs/               architecture, HR checkpoint, deployment, feeds, SSO, UI
tests/              Feature and Unit tests
```

## Conventions

- **Backend**: Laravel conventions, thin controllers; business logic lives in
  the backend, not in Vue.
- **Frontend**: Vue 3 `<script setup>`, plain JavaScript, small components.
  Build new UI from the shared kit and `resources/js/Components/` before
  writing one-off markup.
- **Design tokens**: brand colors and typography live in
  `resources/css/app.css` under `@theme`. Don't hard-code brand values in
  components; use tokens (including the `-fg` text tokens) so the dark theme
  follows. A new color token needs a dark value too.
- **UI**: flash messages show as toasts, once each; row actions use the icon
  row-action buttons; no colored left-edge bars on toasts, cards or tiles.
- **Permissions**: add new ones to `App\Enums\PermissionName`.
- **Dependencies**: kept minimal. Prefer what Laravel, Vue and Tailwind
  already provide.
- **Versions**: add new work to the current month's What's New draft; don't
  create a new version per feature.

## Documentation

| Document | Contents |
|----------|----------|
| [`docs/architecture.md`](docs/architecture.md) | One section per phase: what is implemented, design decisions, route tables |
| [`docs/hr-checkpoint.md`](docs/hr-checkpoint.md) | HR module progress and next steps |
| [`docs/production-deployment.md`](docs/production-deployment.md) | First production install, step by step |
| [`docs/executive-feed.md`](docs/executive-feed.md) | Contract for systems that feed the Executive Dashboard |
| [`docs/bmis-feed.md`](docs/bmis-feed.md) | The employees feed IMIS serves to BMIS |
| [`docs/sso-logout.md`](docs/sso-logout.md) | Single sign-out for connected systems |
| [`docs/ui-design-system.md`](docs/ui-design-system.md) | Shared UI design system for IMIS and the hub systems |

## Status

Done: phases 1–19 (portal, administration, authorization), HR-1 to HR-8
(Human Resources and payroll), DTR, SALN, NOSA & NOSI, Admin-1 to Admin-3,
Exec-1 to Exec-3, passkeys, the dark theme and the Calendar of Activities.

Still open:
- Running the legacy leave import on real data (the `lms_*` tables exist only
  on the live server).
- Exec-4: Executive Dashboard feeds from the legacy PHP systems and CTS.
- Agreeing which figures and targets top management tracks on the Executive
  Dashboard (the built-in ones are starters).
- The first production install (nothing is deployed yet).

## Brand

| | |
|---|---|
| CSC Blue | `#2A338F` |
| CSC Red | `#EC1C2D` |
| Typeface | Poppins |
