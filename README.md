<p align="center"><img src="docs/img/banner-en.png" width="100%" alt="sistema-estoque: firearm custody"></p>

<p align="center"><b>Every firearm in. Every firearm out. On the record.</b></p>

<p align="center">Firearm custody for gunsmith workshops: every firearm that comes in for maintenance gets a work order.<br>It only goes back to its owner, and every movement lands in a ledger that can't be edited.</p>

<p align="center">
  <img src="https://img.shields.io/badge/Windows-11-334155?style=flat-square&labelColor=0f172a" alt="Windows 11">
  <img src="https://img.shields.io/badge/PHP-8.4-334155?style=flat-square&logo=php&logoColor=white&labelColor=0f172a" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Laravel-13-334155?style=flat-square&logo=laravel&logoColor=white&labelColor=0f172a" alt="Laravel 13">
  <img src="https://img.shields.io/badge/license-MIT-334155?style=flat-square&labelColor=0f172a" alt="MIT license">
  <img src="https://img.shields.io/badge/built%20with-Claude%20Code-C99A1E?style=flat-square&labelColor=0f172a" alt="Built with Claude Code">
</p>

<p align="center">🇺🇸 English · <a href="README.pt-BR.md">🇧🇷 Português</a></p>

<p align="center"><b><a href="#features">Features</a> &nbsp;|&nbsp; <a href="#get-started">Get started</a> &nbsp;|&nbsp; <a href="#privacy">Privacy</a> &nbsp;|&nbsp; <a href="#how-it-was-built">How it was built</a> &nbsp;|&nbsp; <a href="#license">License</a></b></p>

sistema-estoque is a web system, built with Laravel and Filament, that tracks customers' firearms at a gunsmith workshop.
It records only what comes in and goes out: no parts inventory, no prices, no quantities.

> [!NOTE]
> Vibe coded with Claude Code and built in phases: there's no installer yet. Run it from source (see [Get started](#get-started)); to install it on the workshop's PC, follow the deployment guide in [`docs/implantacao.md`](docs/implantacao.md). The interface and most project documents are in Brazilian Portuguese, since it follows Brazilian rules.

**Current stage: Phase 5 done (backups, restore test and deployment guide), plus a full QA pass; installation at the workshop next** — full notes in [CHANGELOG.md](CHANGELOG.md).

The name is Portuguese for "inventory system": each firearm is either *present* in the workshop or not.

## How it was built

sistema-estoque is a project for a gunsmith workshop, vibe coded with Claude ([Claude Code](https://claude.com/claude-code)).
I described what the workshop needed in plain language, checked every phase and approved each change; Claude wrote the code.
Along the way:

- six phases, from the data model to installation at the workshop, each on its own branch (Phases 0 to 5 are done, see [CHANGELOG.md](CHANGELOG.md));
- every change goes through `php artisan test`: 794 automated tests against a real PostgreSQL database (the immutable ledger,
  reconciliation, the permission matrix for every role, data masking…);
- every rule written down with its reason in `DECISOES.md` (decisions D1 to D26), before any code;
- integrity enforced by the database itself, with CHECK constraints, partial indexes and triggers, not only by the app.

It's open source under the MIT license and runs on free software: PHP, PostgreSQL and Apache, natively on Windows. There is
no installer yet: run it from source (see Get started).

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
- **The workshop's own look.** Name, logo and main color come from `.env`, with a neutral theme when they're empty.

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

4. Optional: fill in the `COMPANY_*` variables in `.env`, read in [`config/company.php`](config/company.php). The panel uses the name, logo and color, and the forms and reports carry the legal header and the privacy contact. The panel is always dark and its main button is always white; `COMPANY_PRIMARY_COLOR` (optional, in quotes) only tints focus rings, links, the dot on "open" badges and the band on the PDFs. Empty means neutral gray.
5. Start the server and open `http://localhost:8080/admin`:

   ```bash
   php artisan serve --port=8080
   ```

> [!TIP]
> The panel lives at `/admin`, and the root address redirects there. Sign in with the administrator the seeder created.

> [!IMPORTANT]
> `estoque_user` must **own** the database. Otherwise PostgreSQL 15 and later refuse to create tables and `migrate` fails with `permission denied for schema public`.

To check everything after a change, run `php artisan test`: 794 tests in a separate `estoque_test` database, also owned by `estoque_user`.

> [!WARNING]
> The tests need real PostgreSQL (SQLite isn't used, because the system relies on CHECK constraints, partial indexes and
> triggers), and `phpunit.xml` points them to `estoque_test`, never to `estoque`. Don't run two suites at the same time:
> each run rebuilds the tables and breaks the other one.

## Project layout

| Path | What it is |
|---|---|
| `app/Actions/Custody/` | Intake, release, reversal and reconciliation, the only way to write to the ledger |
| `app/Models/` | Owners, firearms, work orders, movements, reconciliations and users |
| `app/Observers/` | Keeps the ledger append-only |
| `app/Policies/` | One Policy per model, following the permission matrix |
| `app/Filament/Resources/` | Panel screens: owners, firearms, work orders, users and activity log |
| `app/Filament/Widgets/` | Dashboard widgets |
| `app/Filament/Pages/` | The Reports page |
| `app/Http/Controllers/` | Form printing and report downloads |
| `app/Exports/` | The ledger and the reports, as CSV, XLSX or PDF |
| `app/Support/` | Personal data masking and CPF/CNPJ helpers |
| `app/Console/Commands/` | `firearms:reconcile` |
| `config/company.php` | The workshop's details, read from `.env` |
| `database/migrations/` | Tables, CHECK constraints, partial indexes and triggers |
| `database/seeders/` | Roles, permissions and the first administrator |
| `tests/Feature/` | Automated tests (Pest), run by `php artisan test` |
| `scripts/` | Backup and restore test (Windows PowerShell 5.1) |
| `deploy/windows/` | Example Apache and `php.ini` settings |
| `docs/` | Data model, LGPD notes, deployment guide and training |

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
- [Claude Code](https://claude.com/claude-code), the AI pair programmer this system was vibe coded with

## Contributing

Bug reports and suggestions are welcome as issues; code pull requests aren't accepted for now.
Security issues: please report them privately, not as public issues.

## License

[MIT](LICENSE).

---

<p align="center"><img src="docs/img/banner-en.png" width="420" alt="sistema-estoque"></p>

<p align="center"><b><a href="#features">Features</a> · <a href="#get-started">Get started</a> · <a href="CHANGELOG.md">CHANGELOG</a> · <a href="LICENSE">MIT License</a></b></p>

<p align="center"><sub>Made with ♥ and Claude Code · <a href="#readme">↑ back to top</a></sub></p>
