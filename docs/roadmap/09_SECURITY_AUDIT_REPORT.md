# VendifyERP — Security, Financial Integrity & PostgreSQL Audit Report (v2.2.0)

**Date:** 2026-12-16  
**Skills Applied:** `insecure-defaults`, `sharp-edges`, `variant-analysis`, `fp-check`, `supply-chain-risk-auditor`

---

## Executive Summary

| Audit Domain | Findings Identified | Fixed in v2.2.0 | Status |
|---|---|---|---|
| **Financial Invariants & Concurrency** | 2 (`SaleReturnService` race condition + `<= 0` guard) | 2 | **Verified by `FinancialIntegrityTest`** |
| **SQL Injection & PostgreSQL Variant Hazards** | 11 (`ProductUtil`, `AccountController`, `ProductController`, `CashRegisterUtil`, `ReportController`) | 11 | **Fixed & Parameterized** |
| **Insecure Defaults (`config/cors.php`)** | 1 (Hardcoded wildcard `allowed_origins: ['*']`) | 1 | **Env-configurable (`CORS_ALLOWED_ORIGINS`)** |
| **Supply-Chain (`composer audit`)** | 63 advisories across 9 packages (primarily Laravel 11 EOL vs 12/13 backports) | Documented | **Tracked for Laravel 12 upgrade** |

---

## Confirmed TRUE POSITIVE Findings & Fixes

### 1. SQL Injection + PostgreSQL Syntax Crash in `app/Utils/ProductUtil.php` (HIGH)
- **Root Cause:** Raw string interpolation inside `whereRaw('LOWER(name)="'.$variation_value_name.'"')` (lines 96, 147, 251, 1565, 1566) caused both SQL injection exposure and PostgreSQL `42703` / `42601` syntax errors.
- **Fix:** Replaced all 5 occurrences with parameterized bindings (`->whereRaw('LOWER(name) = ?', [...])`) and converted `IF(VGP.price_type = "fixed", ...)` to ANSI `CASE WHEN vgp.price_type = 'fixed' ...`.

### 2. Concurrent Return Race Condition in `app/Services/Pos/SaleReturnService.php` (HIGH — Money Safety)
- **Root Cause:** `TransactionSellLine` was fetched without `->lockForUpdate()`, allowing two simultaneous return requests to read the same `quantity_returned` and issue duplicate refunds / inflate stock.
- **Fix:** Added `->lockForUpdate()`, explicit `$qty <= 0` rejection, and `round(..., 4)` arithmetic across all line/total return calculations. Pinned with `Tests\Feature\Api\V1\FinancialIntegrityTest`.

### 3. Double-Quoted SQL String Literals Across Accounting, Products, Register & Reports (MEDIUM — PostgreSQL 500s)
- **Files Fixed:**
  - `app/Http/Controllers/AccountController.php:296` (`account_transactions.type = 'credit'`)
  - `app/Http/Controllers/ProductController.php:1402` (`CONCAT(products.name, ' - ', products.sku)`)
  - `app/Utils/CashRegisterUtil.php:507` (`CASE WHEN discount_type = 'percentage' ...`)
  - `app/Http/Controllers/ReportController.php:2736,3519,3520` (`DATE_FORMAT(..., '%Y-%m-%d')`)

### 4. Hardcoded Wildcard CORS Origin (`config/cors.php:22`) (MEDIUM — Insecure Default)
- **Fix:** Switched `'allowed_origins'` to read comma-separated `CORS_ALLOWED_ORIGINS` from `.env` (defaults to `*` only if unset in dev; production `.env` can lock to `https://erp.arksoftsolutions.com`).

---

## Supply-Chain Risk Summary (`composer audit`)
- `composer audit` flagged medium-severity framework advisories affecting `laravel/framework < 12.77.0` (`whereRelation` operator injection, `X-Forwarded-Prefix` proxy header validation).
- **Mitigation:** VendifyERP does not pass raw user input to 2-argument `whereRelation()`/`whereNot()`. Upgrading to **Laravel 12** is blocked solely by `unicodeveloper/laravel-paystack` (replacing or internalizing Paystack unlocks Laravel 12 in a dedicated follow-up).
