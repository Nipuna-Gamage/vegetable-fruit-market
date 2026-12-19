# Vegetable & Fruit Market Management System

A full-featured Laravel 12 + Livewire 3 + MySQL market management system for wholesale and retail vegetable & fruit operations, featuring Sinhala-first operational UI, batch-level inventory tracking, credit payables/receivables, treasury registers, reporting exports, RBAC security, and backup/restore management.

## Core Business & Accounting Rules
- **Batch-Aware Inventory**: Each Goods Receiving Note (`GRN`) creates tracked batches (`stock_receiving_items`). Cashiers explicitly select the batch and farmer during POS checkout (no blind stock auto-allocation).
- **Stock Formula**: `remaining = quantity_received - quantity_sold - quantity_damaged - quantity_returned` (`StockReceivingItem`).
- **Transaction & Lock Safety**: All stock, checkout, void, payment, expense, and treasury operations execute inside `DB::transaction()` with deterministic `lockForUpdate()` row locks to prevent overselling, overpayments, and race conditions.
- **Exact Decimal Arithmetic**: Monetary values and quantities use string-backed `bcmath` calculations via `App\Support\Decimal` instead of floating-point math.
- **Server-Side Price Protection**: POS checkout validates item prices on the server against each batch's `selling_price`; overrides require the `override pos price` permission.
- **Payment Channel Consistency**: Monetary movements use tracked channels (`cash`, `bank`, `card`, `cheque`), routed directly to Cash Book (`cash_transactions`) or Bank Register (`bank_transactions`). Credit sales (`credit`) require a registered customer and enforce customer credit limits.
- **Audit-Safe Sale Voids & Payment Reconciliation**: Sales are never hard-deleted. Voiding restores batch stock, reverses checkout `SalePayment` records, reverses any subsequent allocated `CustomerPayment` slices via `customer_payment_allocations`, posts corresponding Cash/Bank outflows, reconciles customer balances cleanly, and records audit logs.
- **Closed-Date Cash Protection & Concurrency Safety**: Once a date is closed in `daily_cash_closings`, new `cash` movements (POS checkouts, void refunds, farmer/customer payments, GRN cash purchases, cash expenses, and manual cash entries) are blocked for that closed date while historical records remain immutable. `TreasuryService::withCashDateLock()` wraps `closeDay()` and all cash-mutating workflows in a per-date MySQL/MariaDB session advisory lock (`GET_LOCK`/`RELEASE_LOCK`) alongside indexed `lockForUpdate()` queries so concurrent connections cannot slip a cash transaction into a closing date or cause lost updates.

## Implemented Modules
- **Authentication & RBAC** (`/login`, `/users`): Spatie Laravel Permission with 19 granular permissions across `admin`, `manager`, and `cashier` roles.
- **Dashboard** (`/`): Live daily sales, estimated gross profit, expenses, customer receivables (`ලැබිය යුතු ණය`), farmer payables (`ගෙවිය යුතු ණය`), and low-stock batch alerts.
- **Batch-Aware POS & Thermal Receipts** (`/pos`): Batch search/selection, walk-in or customer checkout (`cash`, `card`, `bank`, `cheque`, `credit` with optional down-payment channel), credit limit checks, and printable receipts.
- **Sales History & Voiding** (`/sales`): Date/status/payment filters, invoice details, payment/reversal history, and authorized void workflow.
- **Inventory & GRN** (`/stock/receivings`, `/stock/receivings/create`, `/stock/adjustments`, `/products`, `/categories-units`): Multi-batch GRN creation with `credit`, `partial`, or `paid` settlement modes, plus damaged/returned stock adjustments synced to farmer ledgers.
- **Farmers & Payables** (`/farmers`, `/farmers/{farmer}`, `/farmer-payments`): Farmer accounts ledger, overpayment guard, and permission-gated advance payments (`allow farmer advance`).
- **Customers / Buyers & Receivables** (`/customers`, `/customers/{customer}`): Buyer credit limits, invoice ledger tracking, targeted or FIFO credit payment collection.
- **Credit Book Hub** (`/credits`): Unified management view for **Credit Sales (Receivables)** and **Credit Purchases (Payables)** with one-click payment collection and settlement modals.
- **Expenses** (`/expenses`): Categorized operational expenses synced with Cash Book / Bank Register.
- **Treasury & Cash Control** (`/cash-book`, `/cash-closing`, `/bank-register`): Cash Book inflows/outflows and bank deposits, Daily Cash Closing with expected vs counted cash variance calculation, and Bank/Card/Cheque clearing register (`pending`, `cleared`, `bounced`).
- **Reports & Exports** (`/reports`, `/reports/export/pdf`, `/reports/export/excel`): Sales, Inventory Valuation, Farmer Settlements, Cash Book, P&L, and Audit Log tabs with PDF (`barryvdh/laravel-dompdf`) and native OOXML `.xlsx` (`App\Support\XlsxBuilder`) exports.
- **Database Backup & Restore** (`/backups`): `.sql` backup generation (`mysqldump` / PDO fallback), private storage outside `public/` (`storage/app/backups`), upload integrity verification, automatic pre-restore safety snapshot before executing restores, failure recovery guidance, and audit logging.

## Requirements
- PHP 8.2+ (with `bcmath`, `pdo_mysql`, `zip`, `xml`, `xmlwriter`, `dom`, `mbstring`)
- Composer 2
- MySQL 8+ or MariaDB 10.4+
- Node.js 20+ and npm

## Local Setup & Verification
1. Configure `.env` (copy from `.env.example` if starting fresh) with your MySQL credentials (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).
2. Install PHP dependencies:
   ```bash
   composer install
   ```
3. Generate application key (if not set):
   ```bash
   php artisan key:generate
   ```
4. Run database migrations and seed default roles, permissions, and initial users:
   ```bash
   php artisan migrate
   php artisan db:seed
   ```
5. Install and build frontend assets:
   ```bash
   npm install
   npm run build
   ```
6. Start the local server:
   ```bash
   php artisan serve
   ```
7. Run the automated PHPUnit suite (configured in `phpunit.xml` against the separate test database `vegetable_fruit_market_test`):
   ```bash
   php artisan test
   ```

## Verified Quality & Security Checks
- **Automated Test Suite (`php artisan test`)**: **59 passed, 0 failed, 0 skipped (395 assertions)** covering decimal math, stock calculations, POS batch integrity & price enforcement, customer credit allocations & multi-invoice sale void reconciliation, payment method validation, closed-date cash protection, financial reports/exports, and RBAC.
- **Real Concurrent Transaction Verification (`DailyCashClosingConcurrencyTest`)**: Verified on an isolated MariaDB 10.11.16 test database (`vegetable_fruit_market_concurrency_test`) using concurrent OS child PHP processes — confirms `closeDay()` blocks concurrent post-close cash sales and captures in-flight cash transactions prior to closing.
- **Backup & Restore Verification (`DatabaseBackupTest`)**: Verified on an isolated MariaDB test database (`vegetable_fruit_market_restore_sandbox`) covering tables, data rows, secondary indexes, foreign keys, `AFTER INSERT` triggers, stored procedures, upload SQL integrity checks, automatic `pre-restore` safety snapshots, credential-sanitized failure errors, and recovery instructions.

## Known Limitations
- **PDF Sinhala Glyph Rendering**: Report PDFs ([report-pdf.blade.php](resources/views/exports/report-pdf.blade.php)) use English tabular labels rendered with Dompdf's bundled `DejaVu Sans` font (no bundled Sinhala TTF); `.xlsx` exports retain full UTF-8 including Sinhala text.
- **No `ext-gd` Requirement**: Native OOXML `.xlsx` generation (`App\Support\XlsxBuilder` using `ZipArchive` & `XMLWriter`) is used instead of `phpoffice/phpspreadsheet`.
- **Same-Date Cross-Transaction DDL on Restore**: SQL restore drops and recreates tables cleanly on target MySQL/MariaDB databases; automated testing validates full-schema restore on a separate sandbox database rather than executing `DROP TABLE` inside `RefreshDatabase`'s active transaction.
- **Demo Seeder**: `DatabaseSeeder` creates default development accounts (`admin@market.com`, `manager@market.com`, `cashier@market.com` with password `password`) and synthetic sample farmers/products — change default credentials immediately before any live deployment.

