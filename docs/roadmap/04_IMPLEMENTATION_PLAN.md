# VendifyERP — Document 4: Implementation Plan (6.8 → 9.0 / 10)

**Goal:** Transform VendifyERP + VendifyPOS into a clean, modern, PostgreSQL-backed, high-confidence SaaS product that we **truly own**—without throwing away years of working ERP functionality or rewriting from zero.

---

## Roadmap Overview & Score Progression

| Phase | Focus Area | Score Target | Est. Effort |
|---|---|---|---|
| **Phase 0** | Security Hotfixes, Route Fixes & Repo Hygiene | 6.8 → **7.4** | 1–2 days |
| **Phase 1** | Expand Automated Tests & CI Pipeline (Safety Net) | 7.4 → **7.8** | 3–5 days |
| **Phase 2** | Flutter POS Consolidation (Riverpod + Shared POS Engine) | 7.8 → **8.2** | 1–2 weeks |
| **Phase 3** | Laravel Modernization (9 → 10 → 11 → 12) & Service Layer | 8.2 → **8.6** | 2–3 weeks |
| **Phase 4** | MySQL → PostgreSQL Migration (Schema, SQL, `pgloader`, Cutover) | 8.6 → **9.0** | 2–3 weeks |
| **Phase 5** | Full Product Ownership (De-UltimatePOS, RLS, OpenAPI, Release Ops) | **9.0+** | Ongoing |

> **Why this order matters:** Never upgrade Laravel or switch databases *before* fixing security holes and building a reliable test safety net. Tests turn high-risk migrations into verifiable, mechanical steps.

---

## Phase 0: Security Hotfixes, Route Fixes & Repo Hygiene (6.8 → 7.4)

### 0.1 Security & Secrets
- [x] ~~Remove `certificate_password` from `vendify_pos/pubspec.yaml`~~ *(Intentionally kept in private repo per owner decision; will rotate/externalize when needed).*
- [x] Fix `vendify_pos/lib/services/api_service.dart`: on non-web platforms, store `api_token` **only** in `FlutterSecureStorage` with one-time migration clearing legacy `SharedPreferences` tokens.
- [x] Fix `AuthController::revokeDevice()` ID validation to accept Laravel Passport's 40–128 char hex token IDs in addition to UUID/numeric IDs.

### 0.2 API Route & Licensing Integrity
- [x] Resolve the duplicate `GET /v1/locations` route in `routes/api.php` (removed shadowed `SettingsController@locations` route).
- [x] Move `/v1/locations/*` and `/v1/audit-logs` inside the `pos.license` middleware group, and fixed tenant IDOR + `qty_available` + transaction bugs in `LocationController::productStock()` and `LocationController::createTransfer()`.

### 0.3 Workspace & Documentation Hygiene
- [x] Clean root directory: archived old timestamped `vendify-upgrade-v*.zip` files into `build/releases/` (kept `vendify-upgrade-latest.zip` in root for `publish-to-siteground.ps1`).
- [ ] Optional: remove/archive dead directories (`VendifyPOS_App/`, empty `aide_assistant/`, `scratch/`, `.freebuff/`) and move client-specific one-off scripts (`scripts/*sunbeam*`) once owner confirms they are no longer needed.
- [x] Update `VendifyERP_Feature_Documentation.md` so auth accurately documents **Laravel Passport** (not Sanctum).

---

## Phase 1: Test Safety Net & CI Pipeline (7.4 → 7.8)

We already have a great start (`tests/Concerns/CreatesPosWorld.php`, 5 API feature tests, 8 Flutter unit tests). Before touching Laravel versions or PostgreSQL, expand coverage across the highest-risk paths:

### 1.1 Laravel PHPUnit Expansion (`tests/Feature/Api/V1/`)
- [x] **Multi-Tenant Isolation Test Suite** (`MultiTenantIsolationTest.php`): Verifies unlicensed `403` protection on `/v1/locations*` & `/v1/audit-logs`, and proves Tenant A cannot view Tenant B's sales, product stock, locations, or initiate cross-tenant transfers.
- [x] **Core POS Financial Flows** (`PosFinancialAndShiftTest.php`): Split payments, partial returns + over-return rejection (caught & fixed stock decrement bug in `SellController::returnItems`), and shift open/duplicate/close cash variance.
- [ ] **Vertical Endpoints**: Saloon appointments/tips, Repair job sheets, Restaurant tables/KOT/KDS (can expand further alongside Phase 3/4).
- [ ] **Database Portability Smoke Tests**: Add tests specifically exercising report queries and `DATE_FORMAT` / `GROUP BY` endpoints ahead of Phase 4 PostgreSQL migration.

### 1.2 Flutter Test Expansion (`vendify_pos/test/`)
- [x] Unit tests for cart calculations (`cart_provider_test.dart` — 8 tests covering fixed/percentage line discounts, tax, stock ceilings, flexible pricing, order discounts, shipping, `toJson` contract, and `clear()`).
- [ ] Widget/provider tests for `PosLayoutRouter`, login/PIN flow, and offline sync retry behavior (expand during Phase 2 Riverpod consolidation).

### 1.3 CI Automation (`.github/workflows/ci.yml`)
- [x] CI workflow configured & updated (`main`/`master` triggers, PHP 8.3 / MySQL 8 PHPUnit + `vendify_pos` & `vendify_cms` `flutter analyze` + `flutter test`). PostgreSQL matrix will be added in Phase 4.

---

## Phase 2: Flutter POS Consolidation & Deduplication (7.8 → 8.2)

### 2.1 Single State Management (Riverpod Only)
- [x] Migrate `ThemeProvider` and `LocaleProvider` from `package:provider` to `flutter_riverpod` (`ChangeNotifierProvider`).
- [x] Updated all 9 files (`main.dart`, `settings_screen.dart`, `pos_screen.dart`, and all 6 vertical POS layouts); **0 `package:provider/` imports remain** in `vendify_pos/lib/`.

### 2.2 Extract Shared POS Core Utilities
- [x] Extracted shared [LocaleToggleButton](file:///d:/Projects/Laravel/UltimatePOS7.0/vendify_pos/lib/screens/pos/widgets/locale_toggle_button.dart) across all 7 POS screens.
- [x] Extracted shared [PosCartCalculations](file:///d:/Projects/Laravel/UltimatePOS7.0/vendify_pos/lib/screens/pos/widgets/pos_cart_calculations.dart) with unit tests in `cart_provider_test.dart` (18/18 Flutter tests passing, 0 `flutter analyze` issues).
- [ ] Next iteration: progressively adopt `PosShell` / `cartProvider` inside the 6 vertical POS screens and break down large dialog widgets (`booking_dialog.dart`, `appointment_detail_dialog.dart`, `payment_screen.dart`).

---

## Phase 3: Laravel Modernization (9 → 10 → 11) & Backend Ownership (8.2 → 9.0)

### 3.1 UltimatePOS Upgrade Blockers Removed
- [x] **Internalized `nwidart/laravel-menus`**, **`laravelcollective/html`** (preserving all 5,804 `Form::` calls in 401 Blade views), and **`knox/pesapal`** into `packages/` with Laravel 10/11/12 support.
- [x] **Replaced `arcanedev/log-viewer`** with actively maintained **`opcodesio/log-viewer` v3.24**.
- [x] **Consolidated `CreateSaleRequest` validation** and extracted **`DailySalesReportService`** & **`SaleReturnService`** out of `SellController` (-131 lines).

### 3.2 Stepwise Laravel Framework Upgrades
1. **Laravel 9.52 → Laravel 10.50.5** — **[COMPLETED & VERIFIED]**
2. **Laravel 10.50.5 → Laravel 11.57.2** — **[COMPLETED & VERIFIED]**:
   - Upgraded to **Laravel 11.57.2**, **Symfony 7.4**, **Passport 12.4.3**, **Modules 11.1.10**, **DataTables 11.1.8**, **Spatie Permission 6.25.0**, **Spatie Backup 9.3.6**, **DomPDF 3.1.2**, **OpenAI 0.10.2**, **Barcode 11.0.1**, **PHPUnit 11.5.58**, **Collision 8.9.6**.
   - All **38/38** PHPUnit tests (167 assertions) and **53/53** ERP + Module routes pass on **Laravel 11.57.2 + PostgreSQL 17.12**.
3. **Laravel 11 → Laravel 12** — *Deferred only on `unicodeveloper/laravel-paystack` (can be removed/internalized when ready).*

---

## Phase 4: MySQL → PostgreSQL 17 Migration (Completed Locally)

- [x] Built self-contained PHP migrator ([migrate_mysql_to_pgsql.php](file:///d:/Projects/Laravel/UltimatePOS7.0/scripts/pgloader/migrate_mysql_to_pgsql.php)) + parity verifier ([verify_migration.php](file:///d:/Projects/Laravel/UltimatePOS7.0/scripts/pgloader/verify_migration.php)) + PostgreSQL compatibility functions ([pgsql_compat_functions.sql](file:///d:/Projects/Laravel/UltimatePOS7.0/scripts/pgloader/pgsql_compat_functions.sql)) + `SqlCompat` helper.
- [x] Migrated all **150 tables / 7,731 rows / 337 indexes / 129 sequences** to local PostgreSQL 17.12 (`vendify_erp`) with **100% row-count & financial parity**.
- [x] Fixed PostgreSQL strict `GROUP BY`, `CHAR(n)` padding, uppercase table aliases, and double-quoted SQL string literals across core ERP & all 5 modules (**53/53 routes & DataTables AJAX OK**).
- [x] Added PostgreSQL 17 CI job to `.github/workflows/ci.yml`.
- [ ] *SiteGround Production Cutover (`dbdmypolyedkrn`)*: held until owner completes local QA and gives the green light.

---

## Phase 5: Making It Truly "Our Own Product" (9.0+)

- [x] Added reusable tenant-ownership trait [BelongsToBusiness.php](file:///d:/Projects/Laravel/UltimatePOS7.0/app/Traits/BelongsToBusiness.php).
- [ ] Apply `BelongsToBusiness` across core models, enable PostgreSQL RLS where desired, and generate OpenAPI/Scribe docs for `/api/v1/*`.

---

## Score Target Verification (How We Know We Hit 9/10)

| Dimension | Now | Target (9/10) | Concrete Exit Criteria |
|---|---|---|---|
| **Product Vision & Features** | 8.5 | **9.5** | All 6 POS verticals share one bug-free engine + Kuwait/GCC compliance verified. |
| **Security & Multi-Tenancy** | 6.5 | **9.0** | Zero secrets in repo, secure token storage, all API routes licensed, tenant isolation tests passing. |
| **Architecture & Maintainability** | 5.5 | **9.0** | Riverpod-only Flutter, shared POS shell, thin API controllers backed by Services. |
| **Testing & Verification** | 5.5 | **8.5** | CI running PHPUnit (PostgreSQL) + Flutter analyze/test on every PR; core financial flows covered. |
| **Stack Modernity & Database** | 6.0 | **9.0** | Laravel 12 + PHP 8.3+ + PostgreSQL 16/17 + zero abandoned blockers + clean repo. |
