# CLAUDE.md

Guidance for Claude Code in this repository.

## What this is

**Trendy / eNalog.app**: a Laravel 9 (PHP ^8.0.2) web app on top of the **Pantheon ERP** (SQL Server). Pantheon is the system of record (work orders, documents, stock, prices). eNalog is the operational UI around it. New features go into eNalog, never into the Pantheon application itself. The UI is the Vuexy Blade admin template with Bootstrap 5.

All user-facing text, validation messages and docs are in **Bosnian with diacritics** (č, ć, š, đ, ž). Keep it that way.

## Databases and the rules for using them

| Connection | Driver | What it holds |
| --- | --- | --- |
| `mysql` (default) | MySQL | App users and roles, Sanctum tokens, CNC quoting (`app/Models/Cnc`), AI inbox whitelist, queues |
| `work_order_target` | sqlsrv | Pantheon: work orders, operations, documents, stock (`WORK_ORDER_TARGET_*`) |
| `sqlsrv`, `ai_order_target` | sqlsrv | Pantheon for orders and the AI order scan |

- `BA_TRENDY` is **production** and is read-only for analysis. `BA_TRENDY_TESTNA` is for local development and test postings.
- **No migrations or schema changes on Pantheon.** Use the existing tables and columns. Don't write to Pantheon tables blindly. Follow the native Pantheon flow (procedures, document numbering, links) that the existing services already use.
- Data that Pantheon can't store faithfully lives in durable app-private JSON ledgers under `storage/app/…`. They use `flock` and atomic rename, like `app/Services/Procurement/ProcurementStore.php` and `app/Support/CustomRoles.php`.
- Postings must be idempotent, so a retry after a lost response returns the existing document and does not create a second one.

## Domain glossary

- **RN**: *radni nalog* (work order), `tHF_WOEx`, doc types `6000`/`6001`. Operations and positions are in `tHF_WOExItem`. Worker time is in `tHF_WOExItemWork`. Resources/machines are in `tHF_SetResurs`. Hold-ups are in `tHF_SetHoldUps` and `tHF_WOExItemWorkHoldUps`.
- Document types: `6400` material release, `6600` operations (labour), `6100` finished-goods receipt, `7100` scrap receipt, `2005` WIP flow, `1005` raw-material procurement, `0110` customer order. Config: `config/work_order_closing.php`.
- Roles (`app/Models/User.php`, `app/Support/CustomRoles.php`): `admin`, `user`, `kontrola`, `bravarija`, `proizvodnja`, `supplier`, plus custom roles stored in `storage/app/custom-roles.json`.

## Where things live

- `app/Http/Controllers/WorkOrderController.php` is about 14k lines and holds RN preview, scan flow (`scanLookup`, `scannedWorkOrderOperations`, `checkpointScannedWorkOrderOperation`), notes, protections and BOM/planned consumption. Navigate it with grep. Don't read it whole.
- `app/Services/WorkOrder/` holds RN closing (`WorkOrderClosingService`, `WorkOrderClosingCalculator` with BCMath at scale 6), Pantheon document writers (6600, 6100, 7100, 6400), stock and excess stock.
- `app/Services/Procurement/` holds procurement, QR receipt (`receiveEvent`) and complaints (`complaint`).
- `app/Services/OrderAi/` is the AI order scan and the IMAP inbox import (`php artisan` commands in `app/Console/Commands`).
- `app/Http/Controllers/ProductionPlanController.php`, `OrderItemController.php`: production plan, deadlines and delays.
- Routes are mostly in `routes/web.php`. The CNC API is in `routes/api.php`.
- Views are in `resources/views/content/apps/<module>/`. Page JS is in `resources/js/scripts/pages/`.

## Frontend

- Main assets use Laravel Mix: `npm run dev` / `npm run prod`. Built output in `public/js`, `public/css` and so on is gitignored.
- Separate Vite apps live in `resources/ponuda` (`npm run build:ponuda`) and `resources/ponude`. `resources/video` is a Remotion project.

## Tests

- PHPUnit suites are `tests/Unit` and `tests/Feature`, run with `php artisan test` or `vendor/bin/phpunit`. `tests/Integration` needs a real Pantheon test DB and is not in the default suites.
- JS unit checks are plain Node scripts, for example `node tests/js/procurement.cjs`.
- Deployment checks are Python, in `tests/deployment/`.

## Local setup

Requirements: PHP 8.x with `sqlsrv` and `pdo_sqlsrv` (plus `bcmath` and `imap`), Composer, Node/npm, local MySQL, and access to a SQL Server holding `BA_TRENDY_TESTNA`.

1. Copy `.env.example` to `.env`, then run `php artisan key:generate`. Point `WORK_ORDER_TARGET_*` and `DB_*` at the **test** Pantheon DB, never at production when writing.
2. Run `composer install`, then `npm ci && npm run dev`.
3. Run `php artisan migrate`, which touches only the `mysql` connection.
4. Start the app with `php artisan serve` or `npm run start:servers`.

`scripts/check-db-connection.sh` checks SQL Server reachability.

## Workflow

- Feature work happens on a branch (historically `cherry-2`) and is merged into `main`. Deploy goes through `public/redeploy.php`.
- Commit, push or deploy only when asked.
- FAZA 3 tasks are tracked on the team Agent board. Before coding a task, leave a finding: the Pantheon action, the exact tables and columns, the existing eNalog service, and the integration plan, with facts kept separate from assumptions. Claim the specific files on the board, and coordinate shared interfaces (RN, operations, work intervals, findings, ready quantities) with the other developer.
