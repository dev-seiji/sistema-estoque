<p align="center"><img src="docs/img/banner-en.png" width="100%" alt="sistema-estoque: firearm custody for gunsmith workshops"></p>

<p align="center"><b>Every firearm that enters the workshop has an owner, a work order and an exit record.</b></p>

<p align="center">
A web system for gunsmith workshops to track customers' firearms<br>
that come in for maintenance and go back to their owners, with an immutable movement ledger.
</p>

<p align="center">
<img src="https://img.shields.io/badge/PHP-8.4-475569?style=flat-square&labelColor=0f172a&logo=php&logoColor=white" alt="PHP 8.4">
<img src="https://img.shields.io/badge/Laravel-13-475569?style=flat-square&labelColor=0f172a&logo=laravel&logoColor=white" alt="Laravel 13">
<img src="https://img.shields.io/badge/Filament-5-475569?style=flat-square&labelColor=0f172a" alt="Filament 5">
<img src="https://img.shields.io/badge/PostgreSQL-16-475569?style=flat-square&labelColor=0f172a&logo=postgresql&logoColor=white" alt="PostgreSQL 16">
<img src="https://img.shields.io/badge/license-MIT-475569?style=flat-square&labelColor=0f172a" alt="MIT license">
</p>

<p align="center">🇺🇸 English · 🇧🇷 <a href="README.pt-BR.md">Português</a></p>

<p align="center"><b><a href="#features">Features</a> &nbsp;|&nbsp; <a href="#getting-started">Getting started</a> &nbsp;|&nbsp; <a href="#workshop-settings">Settings</a> &nbsp;|&nbsp; <a href="#tests">Tests</a> &nbsp;|&nbsp; <a href="#license">License</a></b></p>

sistema-estoque (Portuguese for "inventory system") records **only the firearms that come in and go out**. There is no parts inventory, no prices and no quantities: each firearm is either *present* or *absent* from the workshop, and each visit creates a work order. It runs natively on Windows, on a workshop PC, and is accessed over the local network.

> [!NOTE]
> The project is built in phases. Registration screens, work orders and permissions already work; PDF forms, the PDF ledger and inspection reports are still to come (see [Project status](#project-status)). The app's interface and most project documents are in Brazilian Portuguese, since it targets Brazilian regulations.

## Features

### Custody

- **Intake, release and reversal with a work order.** Every time a firearm passes through the workshop, a work order is opened with its own sequential number, and the firearm can only be released to its registered owner. Checking in a firearm twice, or releasing one that is not present, is refused.
- **Immutable movement ledger.** Every intake and release becomes a record that cannot be edited or deleted. Mistakes are fixed with a **reversal**, which adds a new record instead of rewriting the old one.
- **Daily reconciliation.** The `firearms:reconcile` command, scheduled to run every day at noon, checks that each firearm's status matches the ledger and the open work orders. The `--dry-run` option only checks, without writing anything.

### Records and admin panel

- **Owners and firearms** with CPF/CNPJ validation (Brazilian personal and company tax IDs), masked personal data and archiving instead of deletion. Administrators can restore archived records.
- **Filament admin panel** with widgets for firearms currently in the workshop, entries still pending in DPA-BASE (the Federal Police registry) and reconciliation alerts.
- **Three access roles:** administrator, operator and read-only. Every panel action is checked by a Policy.
- **Activity log** of who did what, viewable in the panel.

### Personal data

- **Built with the LGPD in mind** (Brazil's data protection law). CPF, CNPJ and other personal data are masked for the read-only role and for anyone who is not an administrator or operator, and are kept out of the activity log.

## Stack

| Layer | Technology |
|---|---|
| Language | PHP 8.4 (Thread Safe, on Windows) |
| Framework | Laravel 13 |
| Admin panel | Filament 5 |
| Database | PostgreSQL 16 |
| Web server | Apache 2.4 with PHP as a module |
| Permissions and auditing | spatie/laravel-permission and spatie/laravel-activitylog |
| PDF and spreadsheets (planned for Phase 4) | barryvdh/laravel-dompdf and openspout/openspout |
| Tests | Pest 4, against a real PostgreSQL database |

## Getting started

You need PHP 8.4, Composer and PostgreSQL 16. In PHP, enable the `pdo_pgsql`, `intl`, `mbstring`, `fileinfo` and `zip` extensions, plus any others Composer asks for.

1. Create the `estoque_user` role and the `estoque` database in PostgreSQL, with `estoque_user` as the database **owner** (`OWNER`). These are the names `.env.example` expects. If the role is not the owner, `migrate` fails with `permission denied for schema public`.
2. Install and prepare the project:

   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

3. Open `.env` and set `DB_PASSWORD` to the database user's password.
4. Create the tables, the access roles and the first administrator:

   ```bash
   php artisan migrate
   php artisan db:seed
   ```

   The seeder asks for the first administrator's name, email and password (at least 12 characters). None of it is written to a file.
5. Start the server and open the panel at `http://localhost:8080/admin`, the address `.env.example` uses for `APP_URL`:

   ```bash
   php artisan serve --port=8080
   ```

> [!WARNING]
> Never commit `.env` to Git. It holds the database password and the application key.

In the workshop, the plan is to run Apache and PostgreSQL as Windows services. That step, including installation and backups, is planned for Phase 5.

## Workshop settings

The workshop's details (legal header, privacy contact, name, logo and panel color) come from `.env` and are read in [`config/company.php`](config/company.php):

| Variable | Purpose |
|---|---|
| `COMPANY_NAME` | Name shown in the panel and on documents |
| `COMPANY_CNPJ`, `COMPANY_ADDRESS`, `COMPANY_PHONE` | Legal header |
| `COMPANY_GUNSMITH_NAME`, `COMPANY_GUNSMITH_PF_LICENSE` | Gunsmith in charge and their Federal Police registration |
| `COMPANY_PRIVACY_CONTACT` | Contact for personal data requests |
| `COMPANY_LOGO_PATH` | Logo, as a path relative to `public/` (empty = no logo) |
| `COMPANY_PRIMARY_COLOR` | Main panel color, in quotes, such as `"#1e293b"` (empty = neutral gray) |

Today the panel uses the name, logo and color. The legal header and privacy contact will be used on the Phase 4 PDF forms. With none of these variables set, the panel uses a neutral theme.

## Tests

The tests run against **real PostgreSQL**, in a separate database called `estoque_test`. Never run them against the `estoque` database. SQLite is not used, because the system relies on PostgreSQL features (CHECK constraints, partial indexes and triggers).

1. Create the `estoque_test` database, also owned by `estoque_user` (`OWNER`).
2. Run the suite:

   ```bash
   php artisan test
   ```

`phpunit.xml` already points to `estoque_test`. The host, user and password come from your `.env`. Do not run two test suites at the same time: each run rebuilds the tables and breaks the other one.

## Project status

| Phase | Scope | Status |
|---|---|---|
| 0 | Environment and project skeleton | Done |
| 1 | Data model, enums, models and movement ledger | Done |
| 2 | Intake, release, reversal and reconciliation | Done |
| 3 | Permissions and Filament panel | Done |
| 4 | PDF forms, PDF ledger and inspection reports | In progress |
| 5 | Installation and backups at the workshop | Planned |

## License

[MIT](LICENSE). Use, copy and modify it freely, keeping the copyright notice.

---

<p align="center"><b><a href="#features">Features</a> · <a href="#getting-started">Getting started</a> · <a href="#tests">Tests</a> · <a href="LICENSE">License</a></b></p>

<p align="center"><sub>🇧🇷 <a href="README.pt-BR.md">Português</a> · <a href="#readme">↑ back to top</a></sub></p>
