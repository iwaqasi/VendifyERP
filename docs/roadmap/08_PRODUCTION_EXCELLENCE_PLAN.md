# VendifyERP & POS — Production Excellence Implementation Plan (v2.2.0)

> **For agentic workers:** Use `superpowers-executing-plans` or `superpowers-subagent-driven-development` to execute this plan task-by-task. Every task requires passing automated verification (`verification-before-completion`) before marking complete. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn VendifyERP & VendifyPOS into a genuinely **9.5/10, money-safe, multi-tenant commercial product** where every tenant (Retail, Repair, Salon, Restaurant, Clinic, Wholesale) shares one unified POS engine, every financial transaction is idempotent and mathematically exact, and an automated Playwright browser suite proves zero 404s, zero 500s, and zero UI hangs before any release ships.

**Architecture:** Keep the proven **Laravel 11.57 + PostgreSQL 18 + Passport** multi-tenant ERP core (do NOT rewrite from scratch). Harden financial writes with idempotency keys and server-side invariants, collapse the **7,022 lines of 6 diverging Flutter POS screens** into **one unified `PosWorkspace` + pluggable vertical panels**, and gate every release with real Chromium Playwright E2E tests plus Trail of Bits security audits.

**Tech Stack:** Laravel 11.57.2, PHP 8.4 / 8.3, PostgreSQL 17/18, Laravel Passport, Flutter 3.x (Riverpod + SQLite FFI + ESC/POS), Playwright, GitHub Actions CI/CD → SiteGround.

**Spec / Prior Roadmap:** Builds on [04_IMPLEMENTATION_PLAN.md](04_IMPLEMENTATION_PLAN.md) and [07_V2_1_0_BACKLOG.md](07_V2_1_0_BACKLOG.md).

---

## Global Constraints

- **Financial Precision:** All monetary calculations must preserve 3-decimal KWD precision (`0.001`) end-to-end across Dart (`PosCartCalculations`), JSON payloads, PHP (`SellController`, `SaleReturnService`), and PostgreSQL `NUMERIC(22,4)` columns.
- **PostgreSQL Portability:** Zero MySQL-only SQL in `DB::raw(...)` — always single-quoted string literals (`''`), lowercase aliases, explicit `GROUP BY`, ANSI `CASE WHEN` instead of `IF()`.
- **Multi-Tenant Isolation:** Every API query and write must strictly scope by authenticated user's `business_id` (and authorized `location_id`). Never trust client-supplied `business_id`.
- **Single-Source POS UI:** Never duplicate top bars, cart math, checkout, printing, or settings across verticals — all 6 industries must share one unified `PosTopBar` and `PosWorkspace`.
- **Private Repo Constraint:** Do **not** alter or remove `certificate_password` in `vendify_pos/pubspec.yaml`. Never commit `.env`, DB passwords, or SSH keys.
- **Evidence Before Assertions:** No task or score is marked complete without real command output (PHPUnit, Flutter analyze/test, Playwright E2E, security scan).

---

## Review Focus (5 High-Risk Money & Production Failure Modes)

These five real-world failure modes are pinned with explicit automated tests in the tasks below:

1. **Duplicate Charge / Double Stock Deduction on Retry:** Offline POS sync or cashier double-tap submits the same sale twice → must be deduplicated via `client_reference_id` idempotency key and return the original invoice without deducting stock twice.
2. **Over-Refund / Negative Financial Manipulation:** Malicious or buggy client sends `quantity <= 0`, `unit_price < 0`, or returns more units than originally sold → server must reject with HTTP `422` inside a DB transaction.
3. **Cross-Tenant Data Leak (IDOR):** Authenticated user from Business A requests an invoice, customer, product stock, or shift belonging to Business B → server must return `403`/`404`, never leak data.
4. **Silent Asset/SQL Breakage in Admin ERP:** Deploy deletes gitignored assets (`public/css/`) or hits a PostgreSQL syntax error on a tenant with service staff/repairs enabled → Playwright E2E must fail loudly on any HTTP >= 400 response, 404 CSS/JS, or JS console error.
5. **Vertical POS Feature Drift:** A feature or bug fix (Invoices, Settings, Print, Barcode, Customer Add) works in Salon/Retail but is missing or broken in Repair/Restaurant/Clinic/Wholesale → unified `PosWorkspace` makes drift structurally impossible.

---

## File Structure & Responsibility Map

| Subsystem | Files to Create / Modify | Responsibility |
|---|---|---|
| **Financial Idempotency & Invariants** | `database/migrations/2026_12_16_000001_add_client_reference_id_to_transactions.php` (Create)<br>`app/Http/Requests/Api/V1/CreateSaleRequest.php` (Modify)<br>`app/Http/Controllers/Api/V1/SellController.php` (Modify)<br>`app/Services/Pos/SaleReturnService.php` (Modify)<br>`tests/Feature/Api/V1/FinancialIntegrityTest.php` (Create) | Idempotent sale creation (`business_id + client_reference_id`), strict non-negative & over-refund guards, 3-decimal KWD parity |
| **PostgreSQL & Security Audit** | `app/Utils/*.php`, `app/Http/Controllers/*.php`, `Modules/**/*.php` (Audit & Fix)<br>`docs/roadmap/09_SECURITY_AUDIT_REPORT.md` (Create) | Trail of Bits `insecure-defaults`, `sharp-edges`, `variant-analysis` sweep across all financial & auth endpoints |
| **Unified Multi-Tenant POS** | `vendify_pos/lib/screens/pos/widgets/pos_top_bar.dart` (Create)<br>`vendify_pos/lib/screens/pos/widgets/pos_workspace.dart` (Create)<br>`vendify_pos/lib/screens/pos/layouts/*.dart` (Refactor all 6 verticals to use `PosTopBar` + shared handlers)<br>`vendify_pos/lib/services/pos_service.dart` (Modify — send `client_reference_id` UUID per checkout)<br>`vendify_pos/test/pos_top_bar_test.dart` (Create) | Eliminate 6-way UI drift: every vertical gets Invoices, Register, Inventory, Print/Thermal, Sync, Settings/OTA, Barcode, Customer Add, Locale, Logout |
| **Playwright E2E Verification Gate** | `tests/e2e/vendify_e2e.spec.mjs` (Create)<br>`scripts/run-e2e.ps1` (Create) | Real Chromium verification of Admin ERP (`/home`, `/sells`, `/products`, `/reports`) + Web POS (`/vendify-pos/`) checkout → receipt → invoice history across tenants |

---

## Tasks

### Task 1: Money-Grade Financial Idempotency & Over-Refund Protection (TDD)

**Skills Applied:** `test-driven-development`, `sharp-edges`, `verification-before-completion`

**Files:**
- Create: `database/migrations/2026_12_16_000001_add_client_reference_id_to_transactions.php`
- Modify: `app/Http/Requests/Api/V1/CreateSaleRequest.php`
- Modify: `app/Http/Controllers/Api/V1/SellController.php`
- Modify: `app/Services/Pos/SaleReturnService.php`
- Modify: `vendify_pos/lib/services/pos_service.dart`
- Test: `tests/Feature/Api/V1/FinancialIntegrityTest.php`

**Interfaces:**
- Consumes: `POST /api/v1/sales`, `POST /api/v1/sales/{id}/return`
- Produces: Optional `client_reference_id` (UUID string, max 64 chars) on `POST /api/v1/sales` with unique composite index `(business_id, client_reference_id)` in `transactions`. Replaying the same `client_reference_id` returns HTTP `200` with `idempotent_replay: true` and the original transaction without re-deducting stock or duplicating payment rows.

- [ ] **Step 1: Write failing PHPUnit tests in `tests/Feature/Api/V1/FinancialIntegrityTest.php`**
  - Test 1: Submitting `POST /api/v1/sales` twice with the same `client_reference_id` creates only **1** `transactions` row, **1** `transaction_payments` row, and deducts `qty_available` only **once**.
  - Test 2: Submitting negative `quantity` or negative `unit_price` returns HTTP `422`.
  - Test 3: Submitting a return (`SaleReturnService`) with `quantity > sold_quantity` (or cumulative returns exceeding sold quantity) is rejected with HTTP `422` and does NOT inflate stock.
  - Test 4: 3-decimal KWD subtotal + tax + discount arithmetic matches to `0.001` precision.
- [ ] **Step 2: Run test to verify it fails**
  - Run: `php artisan test --filter=FinancialIntegrityTest`
  - Expected: FAIL (missing `client_reference_id` column / replay creates duplicate transaction / over-refund not blocked).
- [ ] **Step 3: Create migration adding nullable `client_reference_id` + unique index `(business_id, client_reference_id)`**
  - Works on both MySQL 8 and PostgreSQL 17/18 (multiple `NULL`s allowed in unique index on both engines).
- [ ] **Step 4: Implement idempotency lookup in `SellController::store()` inside `DB::transaction()` + over-refund guard in `SaleReturnService`**
- [ ] **Step 5: Generate & attach `client_reference_id` per checkout attempt in `vendify_pos/lib/services/pos_service.dart`**
- [ ] **Step 6: Run full PHPUnit suite on PostgreSQL 17 & commit**
  - Run: `php artisan test`
  - Expected: 100% PASS (42+ tests).

---

### Task 2: Trail of Bits Security & PostgreSQL Variant Sweep

**Skills Applied:** `insecure-defaults`, `sharp-edges`, `variant-analysis`, `fp-check`, `supply-chain-risk-auditor`

**Files:**
- Audit & Fix: `app/Http/Controllers/Api/V1/*.php`, `app/Utils/*.php`, `config/*.php`, `Modules/**/*.php`
- Create: `docs/roadmap/09_SECURITY_AUDIT_REPORT.md`

**Interfaces:**
- Produces: Zero high/critical fail-open defaults, zero remaining double-quoted SQL string literals or unquoted uppercase table aliases in `DB::raw(...)`, and a verified audit report with TRUE POSITIVE / FALSE POSITIVE verdicts (`fp-check`).

- [ ] **Step 1: Run `insecure-defaults` audit across `config/` and `app/Http/`**
  - Verify fail-secure behavior on `APP_KEY`, Passport keys, CORS origins, `APP_DEBUG`, and payment webhook signature verification.
- [ ] **Step 2: Run `variant-analysis` SQL sweep across `app/` and `Modules/`**
  - Catch any remaining `DB::raw(...)` with double-quoted string literals (`""`), unported `IF(...)`, or PostgreSQL `GROUP BY` / uppercase alias hazards.
- [ ] **Step 3: Run `supply-chain-risk-auditor` check (`composer audit` + `flutter pub outdated` security check)**
- [ ] **Step 4: Fix all confirmed TRUE POSITIVE findings, document report in `docs/roadmap/09_SECURITY_AUDIT_REPORT.md`, run `php artisan test`, and commit**

---

### Task 3: Unify All 6 POS Verticals with Shared `PosTopBar` & Core Feature Parity

**Skills Applied:** `frontend-design`, `ui-ux-pro-max`, `test-driven-development`

**Files:**
- Create: `vendify_pos/lib/screens/pos/widgets/pos_top_bar.dart`
- Modify: `vendify_pos/lib/screens/pos/layouts/retail_pos_screen.dart`
- Modify: `vendify_pos/lib/screens/pos/layouts/repair_pos_screen.dart`
- Modify: `vendify_pos/lib/screens/pos/layouts/saloon_pos_screen.dart`
- Modify: `vendify_pos/lib/screens/pos/layouts/restaurant_pos_screen.dart`
- Modify: `vendify_pos/lib/screens/pos/layouts/clinic_pos_screen.dart`
- Modify: `vendify_pos/lib/screens/pos/layouts/wholesale_pos_screen.dart`
- Test: `vendify_pos/test/pos_top_bar_test.dart`

**Interfaces:**
- Produces: `PosTopBar({required String verticalLabel, required IconData verticalIcon, required Color accentColor, Widget? primaryAction, required VoidCallback onInvoices, required VoidCallback onRegister, required VoidCallback onInventory, required VoidCallback onPrintSettings, required VoidCallback onSyncCenter, required VoidCallback onSettings, required VoidCallback onLogout})`
- Guarantees that **every single one of the 6 verticals** has:
  1. **Invoices** (`InvoiceHistoryScreen` — view, reprint, return)
  2. **Daily Register / X-Out** (`DailyRegisterScreen`)
  3. **Inventory** (`InventoryDialog`)
  4. **Print & ESC/POS Thermal Settings** (`PrintSettingsDialog`)
  5. **Sync Status & Sync Center** (`SyncStatusBadge` + `SyncCenterDialog`)
  6. **Settings & OTA Updates** (`SettingsScreen` — refreshes POS on return)
  7. **Locale Toggle (`AR / EN`)** & **Logout**
  8. **Working `onBarcodeSearch` & `onAddNewCustomer`** (zero empty `() {}` stubs remaining in any vertical!)

- [ ] **Step 1: Write failing widget test `vendify_pos/test/pos_top_bar_test.dart`**
  - Verify `PosTopBar` renders vertical badge, Invoices button, Settings icon, Print icon, Register icon, Inventory icon, Sync badge, Locale toggle, Logout, and fires every callback.
- [ ] **Step 2: Implement `vendify_pos/lib/screens/pos/widgets/pos_top_bar.dart`**
- [ ] **Step 3: Wire `PosTopBar` + working `onBarcodeSearch` + `onAddNewCustomer` into all 6 vertical POS layouts (`retail`, `repair`, `saloon`, `restaurant`, `clinic`, `wholesale`)**
- [ ] **Step 4: Also investigate & fix Repair Shop `All (0)` catalog loading edge case (e.g., when a tenant's default `location_id` isn't yet saved in `SharedPreferences` or products are assigned to another location)**
- [ ] **Step 5: Run `flutter analyze --no-fatal-infos --no-fatal-warnings` and `flutter test` & commit**
  - Expected: `0 issues`, `26+ / 26+ tests passed`.

---

### Task 4: Automated Playwright E2E Browser QA Suite (Real User Verification)

**Skills Applied:** `playwright-skill`, `webapp-testing`, `verification-before-completion`

**Files:**
- Create: `tests/e2e/vendify_e2e.spec.mjs`
- Create: `scripts/run-e2e.ps1`

**Interfaces:**
- Runs real headless Chromium against `BASE_URL` (default `http://ultimatepos7.0.test`, or `https://erp.arksoftsolutions.com` for read-only production smoke).
- Fails immediately on:
  - Any HTTP status `>= 400` on page navigation, XHR/DataTables AJAX, or static assets (`*.css`, `*.js`, fonts)
  - Any uncaught browser `pageerror` or DataTables alert dialog
  - Any missing critical UI element on `/home`, `/sells`, `/products`, `/pos/create`, `/vendify-pos/`

- [ ] **Step 1: Create `tests/e2e/vendify_e2e.spec.mjs` covering:**
  1. ERP Admin Login → `/home` (assert 0 404 CSS/JS, 0 500 AJAX, dashboard cards visible)
  2. ERP `/sells` (assert 200 OK, DataTable loads cleanly, view invoice modal opens without null-contact error)
  3. ERP `/products` & `/reports/product-sell-report` (assert 200 OK, 0 PostgreSQL errors)
  4. Flutter Web POS `/vendify-pos/` (assert version banner matches `package`/`version.json`, login works, Invoices & Settings buttons visible, complete test sale on local DB, receipt renders with **Done / New Sale** button and exits cleanly without hanging)
- [ ] **Step 2: Run Playwright E2E locally against `http://ultimatepos7.0.test` and fix EVERY single issue it uncovers**
- [ ] **Step 3: Run read-only Playwright smoke check against `https://erp.arksoftsolutions.com`**
- [ ] **Step 4: Commit E2E suite & helper script**

---

### Task 5: Production Release `v2.2.0`, CI/CD Verification & Honest Scorecard

**Skills Applied:** `verification-before-completion`, `differential-review`

**Files:**
- Modify: Version files via `php scripts/bump-version.php minor` → `v2.2.0 (Build 7)`
- Create: `docs/roadmap/10_V2_2_0_RELEASE_VERIFICATION.md`

- [ ] **Step 1: Run `differential-review` over all `v2.2.0` changes before pushing**
- [ ] **Step 2: Bump version to `v2.2.0 (Build 7)`, commit, tag `v2.2.0`, and push to `origin main`**
- [ ] **Step 3: Watch GitHub Actions run until ALL 5 jobs (MySQL 8, PostgreSQL 17, Flutter POS, Flutter CMS, SiteGround Deploy + Health Check) pass green**
- [ ] **Step 4: Run live read-only Playwright smoke check against `https://erp.arksoftsolutions.com` and verify `/api/v1/health` + `/vendify-pos/`**
- [ ] **Step 5: Record exact evidence-backed test counts, audit results, and final scorecard in `docs/roadmap/10_V2_2_0_RELEASE_VERIFICATION.md`**

---

## Execution Order & Success Criteria

| Milestone | Gate to Pass | Target Score Impact |
|---|---|---|
| **Task 1** (Financial Idempotency & Invariants) | `FinancialIntegrityTest` + full PHPUnit green on PostgreSQL | Money safety: **9.5/10** |
| **Task 2** (Trail of Bits Security & SQL Sweep) | 0 high/critical findings, 0 double-quoted `DB::raw`, `composer audit` clean | Security & DB stability: **9.5/10** |
| **Task 3** (Unified `PosTopBar` across all 6 verticals) | All 6 verticals have Invoices, Settings, Print, Barcode, Customer Add; 0 analyze issues | POS UX consistency: **9.0/10** |
| **Task 4** (Playwright E2E Browser Verification) | Real Chromium passes ERP + POS flows with **0 404s, 0 500s, 0 hangs** | Real-world reliability: **9.5/10** |
| **Task 5** (`v2.2.0` Release & Live Verification) | 5/5 CI jobs green + live Playwright smoke green | Overall Product: **9.2–9.5/10** *(evidence-verified)* |
