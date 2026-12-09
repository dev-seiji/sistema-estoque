# Changelog

sistema-estoque is built in phases. Each phase lands on its own branch (`fase-N`) and is merged once its tests pass.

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
