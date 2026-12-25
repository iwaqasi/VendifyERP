# Unified Vendify POS Plan: Powering `shopify_pos` with VendifyERP

**Verdict:** **YES — adopt `shopify_pos` (`Vendify Retail OS v2.5.6`) as the flagship Vendify POS client.**

## Why This Is the Right Architectural Call

| Metric | `vendify_pos/` (Current) | `shopify_pos/` (Vendify Retail OS) |
|---|---|---|
| **Maturity & Scope** | Basic POS, 6 copy-pasted screens | **254 Dart files** — Drift SQLite + DAOs, Arabic ESC/POS shaper, Receipt/Barcode Designers, ZATCA Phase 2, Kuwait XBRL, CFD Server, Purchasing, Smart Reorder, Transfers, Physical Count, WMS, Promotions, Attendance, Enterprise Dashboard |
| **Shopify Coupling** | N/A | **Only 19 of 254 files (7.5%)** import `shopify_service.dart` or `graphql_flutter` — and **11 of those 19 are clean `*_repository.dart` classes** |
| **Backend Agnosticism** | Coupled to Laravel REST | **92.5% (235 files)** are already pure UI, local Drift SQLite, printing, and business logic |
| **Strategic Outcome** | Two diverging POS apps to maintain | **ONE unified Flutter POS** supporting both **Shopify** (`BackendMode.shopify`) and **VendifyERP** (`BackendMode.vendifyErp`) via a clean backend adapter |

---

## Core Architecture: Dual-Mode Backend Adapter

Instead of deleting Shopify support (and breaking your Shopify customers on `pos.arksoftsolutions.com`), introduce a clean **`PosBackendMode`** switch stored in `PreferencesService`:

```
┌──────────────────────────────────────────────────────────────────────┐
│           Vendify Retail OS (235 Backend-Agnostic Files)             │
│  UI · Drift SQLite · ESC/POS · CFD · ZATCA · Reports · Designers     │
└──────────────────────────────────┬───────────────────────────────────┘
                                   │
                    11 Repository Interfaces / Gateways
                                   │
              ┌────────────────────┴────────────────────┐
              ▼                                         ▼
┌────────────────────────────┐         ┌────────────────────────────────┐
│   ShopifyGraphqlAdapter    │         │      VendifyErpApiClient       │
│  (pos.arksoftsolutions.com │         │ (erp.arksoftsolutions.com/api) │
│   + Shopify Admin GraphQL) │         │  Laravel 11 + PostgreSQL 18    │
└────────────────────────────┘         └────────────────────────────────┘
```

### Key Design Rules
1. **ID Compatibility:** `shopify_pos` models store IDs as `String` (e.g., `gid://shopify/Product/123`). VendifyERP adapters simply map numeric IDs cleanly (`"123"` or `"erp:product:123"` with a helper `ErpId.toInt(id)`). Zero model rewrites required!
2. **Auth Unification:** In `BackendMode.vendifyErp`, `VendifyLoginScreen` calls `POST /api/v1/auth/login` (Laravel Passport Bearer token), stores the token in `FlutterSecureStorage`, auto-loads `business_id`, `location_id`, `currency`, and `business_type`, and unlocks `CashierLockScreen` (which supports staff PIN via `POST /api/v1/auth/pin-login`).
3. **Offline-First & Idempotency:** Keep `shopify_pos`'s Drift SQLite (`vendify_erp_database.dart`) + `erp_offline_outbox` intact! On checkout, `VendifyErpCheckoutAdapter` sends `local_transaction_id` to `POST /api/v1/sales` (which already enforces idempotent replay on PostgreSQL 18!).

---

## Exact 19-File Impact Map (Every Shopify-Coupled File in `shopify_pos/lib/`)

### Group A — Core Client & Onboarding (5 files)
| File | What Changes |
|---|---|
| `core/services/shopify_service.dart` | Keep for Shopify mode; add sibling `core/services/vendify_erp_client.dart` (Passport Bearer HTTP client + token refresh + tenant headers). |
| `features/onboarding/views/vendify_login_screen.dart` | Add backend mode selector ("VendifyERP Server" vs "Shopify Store"). In ERP mode, call `POST /api/v1/auth/login`, save server URL + Passport token + location, go straight to `CashierLockScreen` / Dashboard. |
| `features/onboarding/views/api_key_screen.dart` | Only shown in Shopify mode (skipped in ERP mode). |
| `features/onboarding/views/onboarding_wizard_screen.dart` | Branch wizard step: ERP Server URL + Login vs Shopify Store Domain. |
| `features/settings/views/shopify_settings_screens.dart` | Show "VendifyERP Connection & Locations" when in ERP mode; Shopify settings when in Shopify mode. |

### Group B — Phase 1 Repositories: Core POS Selling Loop (4 files)
| Repository | Shopify GraphQL Today | VendifyERP REST Endpoint (`/api/v1/*`) | Status on Laravel Backend |
|---|---|---|---|
| `features/products/repositories/product_repository.dart` | `products` / `collections` GraphQL | `GET /v1/products`, `GET /v1/categories`, `GET /v1/products/barcode/{sku}` | **Already exists!** |
| `features/products/providers/shop_provider.dart` | `shop` & `locations` GraphQL | `GET /v1/settings`, `GET /v1/locations` | **Already exists!** |
| `features/checkout/repositories/checkout_repository.dart` | `draftOrderCreate` / `orderCreate` | `POST /v1/sales` (with `local_transaction_id` idempotency) | **Already exists!** |
| `features/orders/repositories/order_repository.dart` & `sales_order_repository.dart` | `orders` / `refundCreate` | `GET /v1/sells`, `GET /v1/sells/{id}`, `POST /v1/sells/{id}/return` | **Already exists!** |

### Group C — Phase 2 Repositories: Customers, Reports & Inventory (5 files)
| Repository | Shopify GraphQL Today | VendifyERP REST Endpoint (`/api/v1/*`) | Status on Laravel Backend |
|---|---|---|---|
| `features/customers/repositories/customer_repository.dart` | `customers` / `customerCreate` | `GET /v1/contacts`, `POST /v1/contacts`, `GET /v1/contacts/{id}` | **Already exists!** |
| `features/reports/repositories/report_repository.dart` | `orders` aggregation | `GET /v1/sells/daily-summary`, `GET /v1/shifts/*`, `GET /v1/sells` | **Already exists!** |
| `features/inventory/repositories/inventory_repository.dart` | `inventoryLevels` | `GET /v1/locations/{id}/stock`, `GET /v1/products` | **Already exists!** |
| `features/inventory/repositories/transfer_repository.dart` | Inventory transfer mutations | `POST /v1/locations/transfer` | **Already exists!** |
| `features/inventory/repositories/adjustment_repository.dart` | `inventoryAdjustQuantities` | Add `POST /v1/inventory/adjust` (thin wrapper around `ProductUtil::decreaseProductQuantity` / `StockAdjustmentController`) | **Small new endpoint (~40 LOC)** |

### Group D — Phase 3 Repositories: Purchasing, Promotions & Catalog UI (4 files)
| File | Action |
|---|---|
| `features/purchasing/repositories/purchasing_repository.dart` | Keep local Drift SQLite POs + add optional `POST /v1/purchases` sync endpoint in Laravel. |
| `features/promotions/repositories/promotions_repository.dart` & `promotions_provider.dart` | Keep local Drift promotions engine + sync discounts from `GET /v1/settings`. |
| `features/inventory/views/products_catalog_screen.dart` | Route product edits through `ProductRepository` instead of direct `ShopifyService` call. |

---

## Phased Implementation Roadmap

### Phase 1: Foundation & Core Selling Loop (Fastest Path to Live ERP POS)
1. Add `PosBackendMode` (`shopify` | `vendifyErp`) and `erpBaseUrl` to `PreferencesService`.
2. Build `core/services/vendify_erp_client.dart` (Passport Bearer auth, 401 handler, base URL config).
3. Wire `VendifyLoginScreen` to `POST /api/v1/auth/login` + location auto-selection.
4. Implement ERP branches inside the **4 core repositories**:
   - `ShopProvider` (`GET /v1/settings`, `GET /v1/locations`)
   - `ProductRepository` (`GET /v1/products` + `GET /v1/categories` → populates Drift SQLite `catalog_dao`!)
   - `CheckoutRepository` (`POST /v1/sales` with `local_transaction_id`)
   - `OrderRepository` (`GET /v1/sells`, `GET /v1/sells/{id}`, `POST /v1/sells/{id}/return`)
5. **Milestone 1 Deliverable:** Log into `erp.arksoftsolutions.com` from `shopify_pos`, load live PostgreSQL catalog into Drift SQLite, complete a sale, print Arabic/English ESC/POS thermal receipt, open cash drawer, view & return invoice!

### Phase 2: Customers, Shifts, Reports & Stock Transfers
1. Wire `CustomerRepository` (`GET/POST /v1/contacts`, loyalty points, credit limits).
2. Wire `ReportRepository` (`GET /v1/sells/daily-summary`, X-Out / Z-Out shift reports).
3. Wire `InventoryRepository` & `TransferRepository` (`GET /v1/locations/{id}/stock`, `POST /v1/locations/transfer`).
4. Add `POST /api/v1/inventory/adjust` on Laravel for `AdjustmentRepository`.
5. **Milestone 2 Deliverable:** Full daily retail/store operations running 100% against VendifyERP PostgreSQL 18.

### Phase 3: Purchasing Sync, Promotions & Vertical Plug-Ins (Repair / Salon)
1. Add `POST /api/v1/purchases` & `GET /api/v1/suppliers` for `PurchasingRepository`.
2. Add optional **Repair Tickets** & **Salon Appointments** module tabs inside `EnterpriseDashboardShell` driven by `business_type` from `/v1/settings` (so one single app handles Retail, Repair, Salon, Wholesale, and Shopify!).

### Phase 4: Build Pipeline & Deprecating Old `vendify_pos/`
1. Configure flavor/define `--dart-define=POS_BACKEND=vendify_erp` for ERP builds (Windows `.msix`, Android `.apk`, Web `/vendify-pos/`) and `--dart-define=POS_BACKEND=shopify` for Shopify builds.
2. Update `.github/workflows/ci.yml` to test & build the unified POS.
3. Archive the old `vendify_pos/` folder once all live merchants are on the unified client.

---

## Risks & Mitigations
- **Web Support (`drift` + `dart:io`):** `shopify_pos` uses native `drift` (`sqlite3_flutter_libs`), `window_manager`, and `flutter_pos_printer_platform_image_3` which shine on **Windows Desktop & Android/iOS**. For browser `/vendify-pos/`, we either configure `drift_flutter` WASM web worker or keep the lightweight web build for browser-only users while shipping the full `shopify_pos` engine as your flagship **Windows (.msix) & Android (.apk)** POS.
- **Zero Disruption to Shopify Merchants:** Because every ERP call sits behind `if (prefs.backendMode == PosBackendMode.vendifyErp)`, your existing Shopify GraphQL code path stays **100% untouched**.
