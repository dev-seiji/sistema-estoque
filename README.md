<p align="center"><img src="docs/img/banner-en.png" width="100%" alt="sistema-estoque: firearm custody"></p>

<p align="center"><b>Every firearm in. Every firearm out. On the record.</b></p>

<p align="center">Firearm custody for gunsmith workshops: every firearm that comes in for maintenance gets a work order.<br>It only goes back to its owner, and every movement lands in a ledger that can't be edited.</p>

<p align="center">
  <img src="https://img.shields.io/badge/Windows-11-334155?style=flat-square&labelColor=0f172a" alt="Windows 11">
  <img src="https://img.shields.io/badge/license-MIT-334155?style=flat-square&labelColor=0f172a" alt="MIT license">
  <img src="https://img.shields.io/badge/built%20with-Claude%20Code-C99A1E?style=flat-square&labelColor=0f172a" alt="Built with Claude Code">
  <img src="https://img.shields.io/badge/project-portfolio-334155?style=flat-square&labelColor=0f172a" alt="Portfolio project">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.4-334155?style=flat-square&labelColor=0f172a&logo=php&logoColor=white" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Laravel-13-334155?style=flat-square&labelColor=0f172a&logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Filament-5-334155?style=flat-square&labelColor=0f172a" alt="Filament 5">
  <img src="https://img.shields.io/badge/PostgreSQL-16-334155?style=flat-square&labelColor=0f172a&logo=postgresql&logoColor=white" alt="PostgreSQL 16">
  <img src="https://img.shields.io/badge/Pest-4-334155?style=flat-square&labelColor=0f172a" alt="Pest 4">
</p>

<p align="center"><img src="docs/img/flag-us.png" height="14" alt=""> English · <a href="README.pt-BR.md"><img src="docs/img/flag-br.png" height="14" alt=""> Português</a></p>

<p align="center"><b><a href="#why-it-was-built-this-way">Why it was built this way</a> &nbsp;|&nbsp; <a href="#screenshots">Screenshots</a> &nbsp;|&nbsp; <a href="#features">Features</a> &nbsp;|&nbsp; <a href="#get-started">Get started</a> &nbsp;|&nbsp; <a href="#use-it-in-your-workshop">Use it in your workshop</a> &nbsp;|&nbsp; <a href="#privacy">Privacy</a> &nbsp;|&nbsp; <a href="#license">License</a></b></p>

sistema-estoque is a web system, built with Laravel and Filament, that tracks customers' firearms at a gunsmith workshop.
It records only what comes in and goes out: no parts inventory, no prices, no quantities.

> [!NOTE]
> Built in phases with Claude Code: there is no installer yet. Run it from source (see [Get started](#get-started)); to install it on a workshop PC, configure your workshop in [Use it in your workshop](#use-it-in-your-workshop) and follow [`docs/implantacao.md`](docs/implantacao.md). The interface and most project documents are in Brazilian Portuguese, since it follows Brazilian rules.

**Current stage: ready for deployment or local evaluation** — unbranded product covering Phases 0 to 5, a full QA pass, the matte black look, local demo data and a per-workshop setup guide. Full notes in [CHANGELOG.md](CHANGELOG.md).

The name is Portuguese for "inventory system": each firearm is either *present* in the workshop or not.

## Why it was built this way

sistema-estoque is open source under the MIT license and runs natively on Windows with free software: **PHP 8.4, PostgreSQL 16 and Apache** (no Docker or WSL required). Every change is verified by **849 automated tests** against a real PostgreSQL database (`estoque_test`), and every business and technical rule is recorded with its rationale in [`DECISOES.md`](DECISOES.md) (**D1 to D39**).

Four architectural choices shape the whole system:

1. **Immutable ledger and reversal-only corrections (D8, D20).** `firearm_movements` is strictly append-only, with PostgreSQL triggers blocking `UPDATE`, `DELETE` and `TRUNCATE`. Mistakes are fixed only by recording a new reversal movement on the firearm's latest movement, preserving `delivery_snapshot` and automatically flagging a pending correction for DPA-BASE.
2. **Privacy / LGPD by design (D15, D20).** CPF, CNPJ, phone, CRAF, transit document and serial number are masked for the read-only role (`viewer`). Read-only users can only search masked fields by exact full value (preventing character-by-character reconstruction) and cannot search CPF/CNPJ at all (D30), never receive the full movement ledger, and personal data is kept out of `activity_log`.
3. **Database-enforced integrity and real PostgreSQL tests (D10, D25).** The 849 tests run against `estoque_test` (never SQLite) so `CHECK` constraints, unique partial indexes (`uq_service_orders_one_open_per_firearm`), concurrency locks and triggers are tested for real, complemented by browser tests (Pest Browser + Playwright).
4. **One unbranded product with no frontend build at the workshop (D14, D18, D24, D27, D28).** A single repository serves both this portfolio and real workshops (`git clone` / `git pull --ff-only` + `composer install --no-dev`), shipping static CSS in `public/css/painel.css` (no Vite or npm on the workshop PC) with all workshop identity loaded from `.env` and `public/images/` outside Git.

## Screenshots

All screenshots below use fictitious data seeded for **"Oficina Exemplo"** (via `DemoSeeder`).

**Sign-in screen** — matte black look with passwordless access request.

![Sign-in screen](docs/img/tela-login.png)

**Dashboard** — firearms currently in the workshop, pending DPA-BASE entries, daily reconciliation and backup status in green.

![Dashboard](docs/img/tela-painel.png)

**Movement (`/admin/movimentacao`)** — 30-day comparative cards and intakes/releases chart.

![Movement page](docs/img/tela-movimentacao.png)

**Work order: DPA-BASE and Ledger** — immutable history showing an intake, a release and a release reversal.

![Work order DPA-BASE and Ledger sections](docs/img/tela-os-livro.png)

**Reports (`/admin/relatorios`)** — firearms present in the workshop, ledger by period, and owner and serial number histories.

![Reports page](docs/img/tela-relatorios.png)

**Intake and Release Ledger (PDF)** — configurable legal header, page numbering and initials field.

![Intake and Release Ledger PDF](docs/img/livro-pdf.png)

## Features

### Custody

- **Intake, release and reversal with a work order.** Every time a firearm passes through the workshop, a work order is opened with its own sequential number, and the firearm can only be released to its registered owner. Checking in a firearm twice, or releasing one that isn't present, is refused.
- **An immutable movement ledger.** Every intake and release becomes a record that can't be edited or deleted. Mistakes are fixed with a **reversal**, which adds a new record instead of rewriting the old one.
- **Daily reconciliation.** The `firearms:reconcile` command, scheduled every day at noon, checks that each firearm's status matches the ledger and the open work orders. `--dry-run` only checks, without writing anything.

### Forms and reports

- **Receipt and delivery forms.** Each work order prints its receipt form on intake and its delivery form on release, on screen or as a PDF, with the workshop's legal header.
- **The ledger, by period.** The intake and release ledger for any period, as CSV or XLSX, or as a PDF of up to 31 days.
- **Reports for inspections.** Firearms currently in the workshop, an owner's history and a serial number's history, as CSV, XLSX or PDF, from a single Reports page.

### Records

- **Owners and firearms.** CPF/CNPJ validation (Brazilian personal and company tax IDs), and archiving instead of deletion. Administrators can restore archived records.
- **DPA-BASE tracking.** Each work order shows whether its intake and release were already entered in DPA-BASE, the Federal Police registry, and flags pending corrections.

### The panel

- **A Filament admin panel.** Widgets for firearms currently in the workshop, entries pending in DPA-BASE, reconciliation alerts and, for administrators, the backup status.
- **Three access roles.** Administrator, operator and read-only, with every panel action checked by a Policy.
- **An activity log.** Who did what and when, viewable by administrators.
- **A movement page.** Intakes and releases over 7 days, 30 days or 12 months, with 30-day cards.
- **Access requests.** "Don't have a login?" on the sign-in screen creates a disabled account with no role; an administrator turns it on and sets the password in Users. There is no email password reset: the administrator changes passwords.
- **The workshop's own look.** Name, logo and accent color come from `.env`, with a neutral theme when they're empty.

### Backups

- **Encrypted daily backups.** `scripts/backup-db.ps1`, run by the Windows Task Scheduler, packs the database dump, `.env` and `storage/app`, encrypts them with GPG and keeps 7 business days, 4 weeks, 3 months and one copy per year. A copy can go to a synced folder such as OneDrive.
- **A restore test.** `scripts/restore-test.ps1` restores a backup into a throwaway database and checks it, so a backup is only trusted once it has been restored.
- **A warning in the panel.** Administrators see a red card when the last backup failed, is late or the log is missing.

### Roles side by side

| | Administrator | Operator | Read-only |
|---|---|---|---|
| **View owners, firearms, work orders and the ledger** | Yes | Yes | Yes |
| **Register owners and firearms, open and release work orders** | Yes | Yes | No |
| **Mark DPA-BASE entries** | Yes | Yes | No |
| **Print forms and the ledger** | Yes | Yes | No |
| **Download reports** | Yes | Yes | Some, CSV or XLSX only |
| **Edit or reverse a work order** | Yes | No | No |
| **Archive, restore and erase contact data** | Yes | No | No |
| **Manage users and view the activity log** | Yes | No | No |
| **Personal data** | Visible | Visible | Masked |

**Which one?** The person at the counter: Operator. Whoever answers for the workshop: Administrator. Anyone who only needs to look, such as an accountant: Read-only.

## Privacy

- Built with the LGPD (Brazil's data protection law) in mind: CPF, CNPJ and other personal data are masked for the read-only role and for anyone without a role, and are kept out of the activity log.
- Administrators can erase an owner's contact data on request, once the owner has no open work order.
- Printing or downloading the ledger is recorded in the activity log, with the period only, and read-only users never get the ledger.
- Everything stays on the workshop's PC, in PostgreSQL, reached over the local network. The database password and the application key live in `.env`, never in Git.

## Get started

### Requirements

- PHP 8.4 with the `pdo_pgsql`, `intl`, `mbstring`, `fileinfo` and `zip` extensions (plus any others Composer asks for)
- Composer and PostgreSQL 16

### Install and run

1. Create the `estoque_user` role and the `estoque` database in PostgreSQL, owned by `estoque_user`.
2. Install the project and set `DB_PASSWORD` in `.env` to that role's password:

   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

3. Create the tables, the access roles and the first administrator (the seeder asks for a name, an email and a password of at least 12 characters, and writes none of it to a file):

   ```bash
   php artisan migrate
   php artisan db:seed
   ```

4. Optional: customize the workshop's name, legal header, logo and accent color in `.env` — see [Use it in your workshop](#use-it-in-your-workshop).
5. Start the server and open `http://localhost:8080/admin`:

   ```bash
   php artisan serve --port=8080
   ```

> [!TIP]
> The panel lives at `/admin`, and the root address redirects there. Sign in with the administrator the seeder created.

> [!IMPORTANT]
> `estoque_user` must **own** the database. Otherwise PostgreSQL 15 and later refuse to create tables and `migrate` fails with `permission denied for schema public`.

### Local demo data (`DemoSeeder`)

To evaluate the system locally with realistic fictitious data (owners, firearms, open/delivered/reversed work orders, DPA-BASE items and 30-day movement history), run `DemoSeeder` on an **empty** database instead of `php artisan db:seed`:

```bash
php artisan migrate
php artisan db:seed --class=DemoSeeder
```

Safety guards built into `DemoSeeder`:

- **Always aborts in production** (`APP_ENV=production`), even if `--force` is passed.
- **Refuses to run if the database already has records**, so it cannot pollute existing data.
- **Never called by `DatabaseSeeder`** — it only runs when invoked explicitly.
- **Fixed PHP data** (no Faker or factories), so it works even after `composer install --no-dev`.
- **Interactive password prompt** in the terminal (minimum 12 characters) applied to the three demo accounts: `admin@oficina-exemplo.test`, `operador@oficina-exemplo.test` and `consulta@oficina-exemplo.test`. Each account sets up two-factor authentication (an authenticator app such as Google or Microsoft Authenticator) on its first sign-in (D31).
- **Ends with reconciliation** (`ReconcileFirearmsAction`), so the dashboard starts with a green reconciliation card.

### Tests

To check everything after a change, run `php artisan test`: **849 tests** in a separate `estoque_test` database, also owned by `estoque_user`. To run the browser tests (Pest Browser + Playwright, development only), run `php artisan test tests/Browser`.

> [!WARNING]
> The tests need real PostgreSQL (SQLite isn't used, because the system relies on CHECK constraints, partial indexes and
> triggers), and `phpunit.xml` points them to `estoque_test`, never to `estoque`. Don't run two suites at the same time:
> each run rebuilds the tables and breaks the other one.

## Use it in your workshop

Each workshop configures its own identity and legal details strictly through `.env` (read in [`config/company.php`](config/company.php)) and an optional local logo file — no source code changes required.

### `COMPANY_*` variables

| Variable | Where it appears | Neutral default when empty |
|---|---|---|
| `COMPANY_NAME` | Panel sidebar, sign-in screen, browser tab title, error pages, forms, ledger and PDF reports | `APP_NAME` (`Sistema Estoque`) |
| `COMPANY_CNPJ` | Legal header on forms, ledger and PDF reports | `(não configurado)` |
| `COMPANY_ADDRESS` | Legal header on forms, ledger and PDF reports | `(endereço não configurado)` |
| `COMPANY_PHONE` | Legal header on forms, ledger and PDF reports | Omitted |
| `COMPANY_GUNSMITH_NAME` | Legal header ("Armeiro responsável") on forms, ledger and PDF reports | `(não configurado)` |
| `COMPANY_GUNSMITH_PF_LICENSE` | Legal header ("Credenciamento PF") on forms, ledger and PDF reports | `(não configurado)` |
| `COMPANY_PRIVACY_CONTACT` | LGPD privacy contact line on receipt and delivery forms | `(canal não configurado)` |
| `COMPANY_SUPPORT_WHATSAPP` | Admin WhatsApp link on the "Request access" notice (digits only, with country and area code, e.g. `5511999999999`) | Link omitted |
| `COMPANY_LOGO_PATH` | Sidebar (next to name), sign-in screen, tab favicon, forms and PDFs (path relative to `public/`, e.g. `images/logo.png`) | Workshop name only, no broken image |
| `COMPANY_LOADING_PATH` | Optional post-login splash animation (path relative to `public/`, e.g. `images/abertura.mp4` or `.webp`, D29) | CSS animation using `COMPANY_LOGO_PATH` or workshop name |
| `COMPANY_PRIMARY_COLOR` | Focus rings, links, the dot on "open" work order badges and the PDF header band (hex in quotes, e.g. `"#1e293b"`) | Neutral gray (`#334155` on PDFs) |

### Workshop logo (`public/images/`)

Save your logo locally inside `public/images/` (for example, `public/images/logo.png`) and point `.env` to `COMPANY_LOGO_PATH=images/logo.png`. The `/public/images/*` pattern is listed in `.gitignore`, so your local logo never creates Git conflicts or breaks `git pull --ff-only` during updates. If the file does not exist or the path is invalid (such as URLs, absolute paths or `..`), the panel and PDFs gracefully show only the workshop name without a broken image (D28).

### `.env` quoting rules

- **Values with spaces** must be wrapped in **double quotes**: `COMPANY_NAME="Minha Oficina"`.
- **`COMPANY_PRIMARY_COLOR`** must be **in quotes**: `COMPANY_PRIMARY_COLOR="#1e293b"` — otherwise `#` is parsed as a comment.
- **Windows paths containing `\`** (such as `BACKUP_LOG_PATH`) must go **unquoted** or in **single quotes** (`'C:\ProgramData\SistemaEstoque\logs\backup.log'`) — **never double quotes**, because `\` is treated as an escape character inside double quotes.

### Always-dark panel (D24)

The panel is always matte black, with no light/dark theme toggle, and its primary action button is always white so no accent color can hide it against the dark background. `COMPANY_PRIMARY_COLOR` only tints focus rings, links, the "open" work order badge indicator and the header band on PDFs (leaving it empty keeps neutral gray).

### Production and config cache (D14)

Application code reads `config('company.*')`, never `env()` directly. Whenever you edit `.env` in production, run:

```bash
php artisan optimize
```

Never run `php artisan optimize` in local development (caching config locally hides `.env` edits until cleared).

For the full installation guide on a workshop PC (Windows, Apache, PostgreSQL, scheduled reconciliation and encrypted GPG backups), follow [`docs/implantacao.md`](docs/implantacao.md).

## Project layout

| Path | What it is |
|---|---|
| `app/Actions/Custody/` | Intake, release, reversal and reconciliation, the only way to write to the ledger |
| `app/Models/` | Owners, firearms, work orders, movements, reconciliations and users |
| `app/Observers/` | Keeps the ledger append-only |
| `app/Policies/` | One Policy per model, following the permission matrix |
| `app/Filament/Resources/` | Panel screens: owners, firearms, work orders, users and activity log |
| `app/Filament/Widgets/` | Dashboard widgets |
| `app/Filament/Pages/` | The Reports and Movement pages |
| `app/Http/Controllers/` | Form printing and report downloads |
| `app/Exports/` | The ledger and the reports, as CSV, XLSX or PDF |
| `app/Support/` | Personal data masking, CPF/CNPJ helpers and `CompanyLogo` path validation |
| `app/Console/Commands/` | `firearms:reconcile` |
| `config/company.php` | The workshop's details, read from `.env` |
| `database/migrations/` | Tables, CHECK constraints, partial indexes and triggers |
| `database/seeders/` | Roles, permissions, the first administrator and `DemoSeeder` for local evaluation |
| `tests/Feature/` | Automated tests (Pest), run by `php artisan test` |
| `tests/Browser/` | Browser tests (Pest Browser + Playwright), run by `php artisan test tests/Browser` |
| `scripts/` | Backup and restore test (Windows PowerShell 5.1) |
| `deploy/windows/` | Example Apache and `php.ini` settings |
| `docs/` | Data model, LGPD notes, privacy poster, deployment guide and training |

## Palette

The README banner and badges use slate grays with a brass highlight, the color of a cartridge case. The panel itself is matte black (D24).

| Role | Where | Hex |
|---|---|---|
| Panel | Background, cards and main button (`public/css/painel.css`) | `#0A0A0A`, `#171717`, `#FAFAFA` |
| Slate | Badges | `#334155` |
| Navy | Banner background, badge labels | `#0F172A` |
| Brass, details | Banner subtitle and icon arrows, Claude Code badge | `#C99A1E` |
| Text on dark | Banner name | `#FFFFFF` |

## Acknowledgments

- [Laravel](https://laravel.com) and [Filament](https://filamentphp.com), for the framework and the admin panel
- [Spatie](https://spatie.be), for laravel-permission and laravel-activitylog
- [Dompdf](https://github.com/dompdf/dompdf) and [OpenSpout](https://github.com/openspout/openspout), for the PDFs and spreadsheets
- [Pest](https://pestphp.com), for the tests
- [Claude Code](https://claude.com/claude-code), the AI pair programmer this system was built with

## Contributing

Bug reports and suggestions are welcome as issues; code pull requests aren't accepted for now.
Security issues: please report them privately, not as public issues.

## License

[MIT](LICENSE).

---

<p align="center"><img src="docs/img/banner-en.png" width="420" alt="sistema-estoque"></p>

<p align="center"><b><a href="#screenshots">Screenshots</a> · <a href="#features">Features</a> · <a href="#get-started">Get started</a> · <a href="#use-it-in-your-workshop">Use it in your workshop</a> · <a href="CHANGELOG.md">CHANGELOG</a> · <a href="LICENSE">MIT License</a></b></p>

<p align="center"><sub>Made with ♥ and Claude Code · <a href="#readme">↑ back to top</a></sub></p>
