# Vegetable & Fruit Market Management System

A production-ready **Laravel 12 + Livewire 3 + Tailwind CSS v4 + MySQL/MariaDB** management platform built for Sri Lankan wholesale and retail vegetable & fruit markets. Designed with a Sinhala-first operational UI, strict batch-level stock control, open-weight consignment vendor settlements, credit management, treasury registers, automated backups, and hardened commercial security.

---

## Core Capabilities

### 1. Inventory, Batch GRN & Open-Weight Consignments
- **Standard Weighed GRN (`/stock/receivings/create`)**: Multi-batch stock receiving per farmer/product with explicit buying/selling prices and `credit`, `partial`, or `paid` purchase settlement modes (`total_cost`, `paid_amount`, `balance_amount`).
- **Open-Weight / Unweighed Consignments (`/stock/receivings/create?mode=unweighed`, `/stock/consignments`)**:
  - Record incoming stock by vendor and product without weighing upfront.
  - Items remain available in POS (`open` status), linking every sale directly to the vendor's batch with flexible POS pricing.
  - Close & settle batches after selling using either **per-unit buying rate (`buying_price × sold_qty`)** or **market commission % (`gross_sales − commission%`)**, with optional immediate vendor payout, automatic COGS backfill, and printable **Vendor Settlement Slips**.
- **Stock Adjustments (`/stock/adjustments`)**: Record damaged spoilage or farmer returns synced to batch balances and farmer ledgers (`remaining = received − sold − damaged − returned`).
- **Product Catalog (`/products`, `/categories-units`)**: Products, SKUs, categories, measurement units (`kg`, `g`, `pcs`, `bunch`), and live stock/consignment indicators.

### 2. Batch-Aware POS & Custom Thermal Receipts (`/pos`, `/sales`, `/settings/receipt`)
- Fast product/SKU dropdown search (`F12` checkout shortcut) with explicit batch & farmer selection.
- Walk-in, wholesale, and retail buyer checkout with `+ එක් කරන්න` quick buyer registration directly from POS.
- Payment channels: `Cash`, `Card`, `Bank`, `Cheque`, and `Credit Sale` (with optional partial down-payment and credit-limit enforcement).
- Server-side price validation against batch selling price (overrides restricted to `override pos price`, except open unweighed consignments which support live POS pricing).
- Customizable store header/footer details via `/settings/receipt` (stored in `receipt_settings` with read-only software credit line) and printable thermal receipts (`80mm`).
- Audit-safe sale voiding (`/sales`): restores stock batches, reverses checkout `SalePayment` entries and allocated subsequent `CustomerPayment` slices, posts treasury outflows, and logs every action.

### 3. Farmers, Customers & Credit Book (`/farmers`, `/customers`, `/credits`)
- **Farmers & Vendor Ledgers (`/farmers`, `/farmers/{farmer}`, `/farmer-payments`)**: Track supply credits, payouts, overpayment protection, permission-gated advance payments (`allow farmer advance`), and consignment slip reprints.
- **Wholesale & Retail Customers (`/customers`, `/customers/{customer}`)**: Buyer types (`wholesale` / `retail`), credit limits, invoice balances, and FIFO or targeted invoice payment allocation (`customer_payment_allocations`).
- **Unified Credit Book Hub (`/credits`)**: Manage **Customer Receivables (`ණයට දුන්`)** and **Farmer Payables (`ණයට ගත්`)** in one view.

### 4. Treasury, Cash Control & Expenses (`/cash-book`, `/cash-closing`, `/bank-register`, `/expenses`)
- **Cash Book (`/cash-book`) & Bank Register (`/bank-register`)**: Automated double-entry style cash and bank/card/cheque tracking across POS sales, void refunds, farmer/customer payments, GRN purchases, deposits, and cheque clearing (`pending`, `cleared`, `bounced`).
- **Daily Cash Closing (`/cash-closing`)**: Expected vs counted cash variance tracking with per-date MySQL/MariaDB advisory locking (`GET_LOCK`/`RELEASE_LOCK`) and row locks preventing race conditions or backdated entries on closed dates.

### 5. Reports, Exports & Backups (`/reports`, `/backups`, `/users`)
- **Financial & Operational Reports (`/reports`)**: Sales & Revenue, Inventory Valuation, Farmer Settlements, Profit & Loss (`P&L`), and Audit Trail filtering.
- **PDF & Native Excel Exports**: Landscape PDF exports (`barryvdh/laravel-dompdf`) and native `.xlsx` workbooks (`App\Support\XlsxBuilder`) with spreadsheet formula-injection neutralization.
- **Database Backup & Restore (`/backups`)**: Private `.sql` snapshots stored outside `public/` (`storage/app/backups`), upload SQL integrity validation, automatic `pre-restore` safety backups, credential-redacted error reporting, and audit logs.
- **User & Role Management (`/users`)**: Spatie RBAC across `admin`, `manager`, and `cashier` (20 permissions).

---

## Security Hardening
- **No Hardcoded Credentials**: Login pages and seeders contain zero hardcoded weak passwords. Initial admin setup generates a random temporary password if `INITIAL_ADMIN_PASSWORD` is omitted, or uses `php artisan market:create-admin`.
- **Login Rate Limiting**: Throttles brute-force attempts after 5 failures per email/IP (`auth.lockout` audit event) and regenerates session + CSRF tokens upon authentication.
- **Security Headers (`SecurityHeaders` Middleware)**: Sets `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `Content-Security-Policy: frame-ancestors 'self';`, and conditional `Strict-Transport-Security`.
- **Financial & Arithmetic Integrity**: `bcmath` decimal math (`App\Support\Decimal`), pessimistic row locking (`lockForUpdate()`), self/last-admin demotion guards, and minimum 8-character passwords.

---

## System Requirements
- **PHP**: 8.2+ (`bcmath`, `pdo_mysql`, `zip`, `xml`, `xmlwriter`, `dom`, `mbstring`)
- **Composer**: 2.x
- **Database**: MySQL 8.0+ or MariaDB 10.4+
- **Node.js & npm**: Node 20+ (for building Tailwind CSS / Vite assets)

---

## Installation & Production Setup

1. **Extract & Enter Project Directory**
   ```bash
   cd vegetable-fruit-market
   ```

2. **Install Backend Dependencies**
   - For production deployments:
     ```bash
     composer install --no-dev --optimize-autoloader
     ```
   - For development / running automated tests:
     ```bash
     composer install
     ```

3. **Configure Environment (`.env`)**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Update `.env` with your database credentials (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), timezone (`APP_TIMEZONE=Asia/Colombo`), and production flags:
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://your-domain.com
   SEED_DEMO_DATA=false
   # Set to true when serving over HTTPS:
   SESSION_SECURE_COOKIE=true
   ```

4. **Run Migrations & Core Reference Seeder**
   ```bash
   php artisan migrate --force
   php artisan db:seed --force
   ```

5. **Create Your Administrator Account**
   ```bash
   php artisan market:create-admin
   ```
   *(Supports `--name=`, `--email=`, `--password=` options; minimum 10 characters or auto-generated strong password.)*

6. **Build Frontend Assets**
   ```bash
   npm ci
   npm run build
   ```

7. **Optimize Caches (Production)**
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

8. **Local Development Server**
   ```bash
   php artisan serve
   ```

---

## Automated Verification & Test Suite

The automated PHPUnit test suite targets the isolated test database configured in `phpunit.xml` (`vegetable_fruit_market_test`) and never modifies your production database:

```bash
php artisan test
```

- **Latest Verified Result**: **77 passed, 0 failed, 0 skipped (592 assertions)**
  - Financial reconciliation across POS, GRN, payments, expenses, treasury registers, and reports
  - Open-weight consignment intake, POS billing, commission/rate payout settlement, and printable slips
  - Multi-process concurrent MariaDB daily cash closing lock tests (`DailyCashClosingConcurrencyTest`)
  - Isolated database backup & full-schema restore validation (`DatabaseBackupTest`)
  - Security headers, login throttling, RBAC, XLSX formula-injection defense, and SQL upload validation (`SecurityHardeningTest`)

---

## Notes & Known Limitations
- **PDF Font Support**: Report PDFs ([report-pdf.blade.php](resources/views/exports/report-pdf.blade.php)) render English tabular labels via Dompdf's bundled `DejaVu Sans` font; `.xlsx` report exports and thermal browser print views (`80mm`) preserve full Sinhala Unicode text.
- **Database Restore Scope**: `.sql` backup/restore targets MySQL/MariaDB connections; uploaded `.sql` files are validated to block cross-database, privilege, `DEFINER=`, and filesystem statements (`INTO OUTFILE`, `LOAD_FILE`).
