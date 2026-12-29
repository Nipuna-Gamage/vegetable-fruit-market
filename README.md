# Vegetable & Fruit Market Management System

A production-ready **Laravel 12 + Livewire 3 + Tailwind CSS v4 + MySQL/MariaDB** management platform built for Sri Lankan wholesale and retail vegetable & fruit markets. Designed with a Sinhala-first operational UI, a unified **Unweighed Goods POS & Consignment Supplier Workflow**, supplier-product mapping, commission/rate vendor settlement, credit management, treasury registers, automated backups, and hardened commercial security.

---

## Core Capabilities

### 1. Supplier & Product Catalog Management (`/farmers`, `/farmers/{farmer}`, `/products`, `/categories-units`)
- **Suppliers / Farmers & Traders (`/farmers`)**: Register farmers and traders (`supplier_type`: `farmer` / `trader`), contact details, active/inactive status, and link each supplier to the specific products they supply (`farmer_product`).
- **Supplier Ledger & Settlements (`/farmers/{farmer}`, `/farmer-payments`)**: Track pending unsettled sales, settled ledger credits, payouts, overpayment protection, permission-gated advance payments (`allow farmer advance`), and printable **Vendor Settlement Slips**.
- **Product Catalog (`/products`, `/categories-units`)**: Manage products, SKUs, categories, measurement units (`kg`, `g`, `pcs`, `bunch`), and active suppliers per item.

### 2. Unified Smart Fast POS & Custom Thermal Receipts (`/pos`, `/sales`, `/settings/receipt`)
- **Two-Step Smart Fast POS (`/pos`)**:
  1. Search or pick product by category / recently sold items (`F2` search focus, arrow-key navigation, quick quantities, `F8` payment focus, `F12` checkout).
  2. Automatically lists only **active suppliers linked to that product**; select supplier, enter selling quantity and price, and add to cart.
- **Multiple Suppliers & Buyers**: Combine items from different farmers/suppliers on one invoice, select Walk-in or registered wholesale/retail buyers (`+ එක් කරන්න` quick-add directly inside POS).
- **Payment Channels**: `Cash`, `Card`, `Bank`, `Cheque`, and `Credit Sale` (with optional partial down-payment and credit-limit enforcement).
- **Customizable Receipts (`/settings/receipt`)**: Editable store header/footer (`receipt_settings`) with read-only software credit line and clean `80mm` thermal receipt output showing product name, quantity, unit price, and total (preserving supplier attribution internally).
- **Audit-Safe Sale Voiding (`/sales`)**: Reverses checkout `SalePayment` rows and allocated subsequent `CustomerPayment` slices, posts Cash/Bank outflows, reconciles customer ledgers, and records audit logs.

### 3. Unweighed Consignment Sales Settlement (`/stock/consignments`)
- Automatically aggregates unweighed POS sales (`settlement_status = open`) by supplier and product without requiring upfront weighed stock receiving or artificial batch quantities.
- Settle open sales using either **commission percentage (`gross_sales − commission%`)** or **per-unit buying rate (`buying_price × sold_qty`)**, with optional immediate payout (`Cash`, `Bank`, `Card`, `Cheque`), COGS backfill, farmer ledger credit posting, and printable settlement slips.

### 4. Customers & Credit Book (`/customers`, `/customers/{customer}`, `/credits`)
- **Wholesale & Retail Customers (`/customers`, `/customers/{customer}`)**: Buyer types (`wholesale` / `retail`), credit limits, invoice balances, and FIFO or targeted invoice payment allocation (`customer_payment_allocations`).
- **Unified Credit Book Hub (`/credits`)**: Manage **Customer Receivables (`ණයට දුන්`)** and **Farmer Payables (`ණයට ගත්`)** in one place.

### 5. Treasury, Cash Control & Expenses (`/cash-book`, `/cash-closing`, `/bank-register`, `/expenses`)
- **Cash Book (`/cash-book`) & Bank Register (`/bank-register`)**: Double-entry style cash and bank/card/cheque tracking across POS sales, void refunds, farmer/customer payments, expenses, deposits, and cheque clearing (`pending`, `cleared`, `bounced`).
- **Daily Cash Closing (`/cash-closing`)**: Expected vs counted cash variance tracking with per-date MySQL/MariaDB advisory locking (`GET_LOCK`/`RELEASE_LOCK`) and row locks preventing race conditions or cash transactions on closed dates.

### 6. Reports, Exports & Backups (`/reports`, `/backups`, `/users`)
- **Financial & Operational Reports (`/reports`)**: Sales & Revenue, Supplier-wise & Product-wise Sales, Unweighed Consignment Commissions, Profit & Loss (`P&L`), and Audit Trail filtering.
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

- **Latest Verified Result**: **65 passed, 0 failed, 0 skipped (578 assertions)**
  - Unified POS product -> supplier selection, shortcuts, and custom thermal receipt printing (`PosLivewireTest`, `ReceiptSettingsTest`)
  - Supplier-product linking, unweighed sales attribution, commission/rate payout settlement, and slips (`UnweighedConsignmentTest`)
  - Financial reconciliation across POS, settlements, payments, expenses, treasury registers, and reports (`FinancialReconciliationTest`)
  - Multi-process concurrent MariaDB daily cash closing lock tests (`DailyCashClosingConcurrencyTest`)
  - Isolated database backup & full-schema restore validation (`DatabaseBackupTest`)
  - Security headers, login throttling, RBAC, XLSX formula-injection defense, and SQL upload validation (`SecurityHardeningTest`)

---

## Notes & Known Limitations
- **PDF Font Support**: Report PDFs ([report-pdf.blade.php](resources/views/exports/report-pdf.blade.php)) render English tabular labels via Dompdf's bundled `DejaVu Sans` font; `.xlsx` report exports and thermal browser print views (`80mm`) preserve full Sinhala Unicode text.
- **Database Restore Scope**: `.sql` backup/restore targets MySQL/MariaDB connections; uploaded `.sql` files are validated to block cross-database, privilege, `DEFINER=`, and filesystem statements (`INTO OUTFILE`, `LOAD_FILE`).
