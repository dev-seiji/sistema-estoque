# Changelog

sistema-estoque is built in phases. Each phase lands on its own branch (`fase-N`) and is merged once its tests pass.

## QA pass: /up disabled and deployment guide aligned (2026-12-17)

- Security: removed the unauthenticated `/up` health check route from `bootstrap/app.php` (F104) with regression coverage in `SuperficieTest`. Decision D35 updated.
- Docs: aligned `docs/implantacao.md` with mandatory 2FA onboarding (steps 7.2 and 14.1) and formatted `COMPANY_CNPJ`; updated `.gitignore` for OpenSSL certificate request/serial files (`*.csr`, `*.srl`) and README tables/test counts.
- 849 automated tests passing on PostgreSQL (`estoque_test`), plus the browser test suite (`tests/Browser`).

## Document routes require 2FA (2026-12-16)

- Security: the terms and report downloads (outside the panel) now send anyone who has not set up two-step verification to the set-up screen, like the panel does; before, a signed-in user without 2FA could open them by URL. Decision D39.
- Docs: training no longer says the viewer can search by CPF; the restore-test password counts and the login test URL are fixed; the LGPD notes list the two 2FA fields kept out of the log; the audit log shows "Verificação em dois passos desligada" in Portuguese.
- 848 automated tests passing on PostgreSQL (`estoque_test`), plus the browser test suite (`tests/Browser`).

## Review fixes (2026-12-16)

- Security: the Profile screen now enforces the same 12-character minimum password and lowercased, trimmed e-mail as the user registry (it used Filament's defaults: 8 characters and case-sensitive e-mail). Decision D38.
- Backup: fixed the `tar` argument order that made every backup fail after the Livewire upload exclusion, the OneDrive mirror no longer rejects OneDrive's own "Files On-Demand" folders (it now checks for junctions and symbolic links only), and `restore-test.ps1` creates the test database with the `-DonoBanco` owner. Decision D38.
- 844 automated tests passing on PostgreSQL (`estoque_test`), plus the browser test suite (`tests/Browser`).

## Larger sign-in logo and refused requests kept (2026-12-16)

- The logo on the sign-in screen is larger (9rem), keeping its proportions, also on phone widths.
- Refused access requests are kept forever, like the rest of the system, instead of for 180 days; nothing is deleted. Decision D37.
- 841 automated tests passing on PostgreSQL (`estoque_test`), plus the browser test suite (`tests/Browser`).

## Access, attack surface and HTTPS fixes (2026-12-16)

- Security: the service orders "Operador" filter lists only users who created an order, so admins without orders and pending access requests no longer show. Decision D33.
- Privacy: the access request notice says unapproved requests are archived and shows the privacy contact only when it is set. Refused requests are kept (see D37). E-mails entered by the admin are lowercased and trimmed before the unique check. Decision D34.
- Security: removed the unused signed `/storage/{path}` routes, Livewire component JS/CSS module routes now return 404, and `public/index.php` refuses web requests when `APP_RUNNING_IN_CONSOLE` is set. Decision D35.
- Deployment: local-network HTTPS with a workshop-owned CA (port 8443, with 8080 redirecting), an IP SAN server certificate and renewal steps in the deployment guide. Decision D36.
- 841 automated tests passing on PostgreSQL (`estoque_test`), plus the browser test suite (`tests/Browser`).

## Opening screen and security fixes (2026-12-16)

- After signing in, the logo shows animated on the black background and fades out on its own, once per sign-in. The animation can be swapped for a video (`.mp4`/`.webm`) or an animated image with `COMPANY_LOADING_PATH` in `.env`, validated like the logo. Decision D29.
- Security: Livewire temporary file uploads are refused panel-wide (no screen uses them) and left out of the backup; viewers can no longer search owners by CPF/CNPJ, which closed a way to rebuild a masked CPF. Decision D30.
- Hardened panel login: "remember me" limited to 8 hours, minimum password length raised to 12, mandatory app-based two-factor authentication (TOTP with recovery codes) with an admin action to reset it, and `SESSION_EXPIRE_ON_CLOSE=true` recommended. Decision D31.
- Hardened backup/restore scripts and the deployment guide: `pg_restore` runs as the database owner, the backup tar is validated before extraction, the OneDrive mirror refuses links, `bootstrap\cache` is read-only for the service account, gpg is not run by the admin in the service keyring, and Apache sends `X-Frame-Options`, `X-Content-Type-Options` and `Referrer-Policy`. Decision D32.
- 835 automated tests passing on PostgreSQL (`estoque_test`), plus the browser test suite (`tests/Browser`).

## Brandless product, demo data and portfolio docs (2026-12-16)

- Single brandless repository for both portfolio and workshop deployments, with internal process and review docs removed and `composer.json` metadata updated (`dev-seiji/sistema-estoque`, PHP `^8.4`, unused skeleton scripts removed). Decision D27.
- Centralized `CompanyLogo` validation rejecting missing files, directories, external URLs and path traversal across the panel logo, favicon, terms and PDFs, falling back to neutral text when empty or invalid; `/public/images/*` is now ignored in `.gitignore`. Decision D28.
- Safe `DemoSeeder` using fixed PHP data with valid test CPFs and CNPJs (no Faker or factories, compatible with `composer install --no-dev`), recording through custody actions and finishing with `ReconcileFirearmsAction`. It refuses to run in production (even with `--force`) or against a non-empty database, and reads its password from `config('demo.password')` or an interactive `secret()` prompt. Decision D27.
- Isolated demonstration screenshots (6 screens including the Dompdf ledger PDF, metadata stripped) in `docs/img/`, plus "Why it was built this way" and "Use it in your workshop" guides in both READMEs.
- 816 automated tests passing on PostgreSQL (`estoque_test`), plus the browser test suite (`tests/Browser`).

## Matte black look (2026-12-10)

- The workshop logo, retouched for the black background, shows next to the name in the menu, large on the sign-in screen and as the tab icon. The file lives outside Git, like `.env`. Decision D26.
- The panel is always dark, with no theme switch, neutral grays and white primary buttons. The styles live in a plain `public/css/painel.css`, with no Vite or npm build. Decision D24.
- Status badges are a gray pill with a colored dot: open in white, delivered in gray, reversed in red, pending DPA-BASE entries in yellow. The movement chart follows the same colors.
- "Laravel" no longer shows anywhere: the default `APP_NAME` is now "Sistema Estoque", and the workshop name comes from `COMPANY_NAME`.
- Browser tests (Pest Browser + Playwright, development only) open the main logged-in screens and save screenshots; run them with `php artisan test tests/Browser`. Decision D25.
- On a service order, secondary actions are gray and "Reverse" is outlined in red, so "Register exit" stands out.
- Error pages (404, 403, 500 and others) are in Portuguese, in the same dark look, with the workshop name and a button back to the panel.

## Access requests and movement chart (2026-12-10)

- "Don't have a login? Sign up here" on the login screen asks only for name and email. The new account starts disabled, without a role and without a known password; an administrator turns it on in Users and sets the password. Decision D22. There is no password reset by email (D23): the administrator changes passwords in Users.
- New "Movimentação" page: intakes and releases over 7 days, 30 days or 12 months, plus 30-day cards compared with the previous 30 days. Reversals and the moves they undo are left out.

## QA pass (2026-12-09)

- A full review of custody, permissions, screens, documents and operations: 15 issues fixed, decisions in D20.
- Highlights: serial numbers need at least one letter or digit, archived records no longer block a new intake, the ledger can't be emptied with `TRUNCATE`, and read-only users search only by the full value of masked fields.

## Phase 5: backups and deployment (2026-12-09)

- Encrypted daily backup script with GFS retention (7 business days, 4 weeks, 3 months, yearly) and an automated retention test.
- Restore test script that restores a backup into a throwaway database.
- Backup status card in the panel, for administrators only.
- Deployment guide for the workshop's PC, training script, privacy poster and the client's Apache and `php.ini` templates.

## Phase 4: forms, ledger and reports (2026-12-09)

- Receipt and delivery forms for each work order, on screen or as a PDF, with the workshop's legal header.
- The intake and release ledger by period, as CSV or XLSX, or as a PDF of up to 31 days; printing it is logged.
- Reports for inspections: firearms in the workshop, owner history and serial number history, from a Reports page.
- Read-only users get only an explicit list of reports, masked and in CSV or XLSX; deactivated users lose access to forms and reports at once.

## Phase 3: permissions and admin panel (2026-12-09)

- Policies for every model, following one permission matrix for the three roles (administrator, operator, read-only).
- Filament screens for owners, firearms, work orders, users and the activity log.
- Work order actions: release, reversal and DPA-BASE entry tracking.
- Dashboard widgets: firearms in the workshop, pending DPA-BASE entries and reconciliation alerts.
- Personal data masking for the read-only role, archive and restore, login auditing and a neutral theme configured from `.env`.

## Phase 2: custody actions and reconciliation (2026-12-07)

- Intake, release and reversal actions, with the owner check on release.
- `firearms:reconcile` command, scheduled daily, comparing each firearm's status with the ledger and open work orders.

## Phase 1: data model (2026-12-07)

- Migrations with CHECK constraints, partial indexes and triggers that keep the movement ledger immutable.
- Enums, models, the movement observer and seeders, including the interactive first-administrator seeder.

## Phase 0: project skeleton (2026-12-07)

- Laravel 13 with Filament 5, PostgreSQL 16 and the base packages, running natively on Windows.
