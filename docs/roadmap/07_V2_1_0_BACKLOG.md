# VendifyERP v2.1.0 Handoff & Execution Backlog

**Baseline (Live as of v2.0.0 Build 5):**
- **Production URL:** `https://erp.arksoftsolutions.com` (`Laravel 11.57.2`, `PHP 8.4.28`, `PostgreSQL 18.7` on `dbdmypolyedkrn`)
- **Web POS URL:** `https://erp.arksoftsolutions.com/vendify-pos/` (auto-built & deployed by `.github/workflows/ci.yml`)
- **Local Dev:** `http://ultimatepos7.0.test/` (Laravel Herd + `PostgreSQL 17.12` on `vendify_erp`)
- **CI/CD:** 5 green jobs on `main` (MySQL 8 tests, PostgreSQL 17 tests, Flutter POS tests, Flutter CMS tests, SiteGround auto-deploy + `/api/v1/health` verification)
- **Score:** `8.7 / 10` (up from `6.8 / 10`). Completing the 4 modular sessions below brings VendifyERP to **9.3–9.5 / 10**.

---

## Modular Session Plan (1 Independent Session Each)

Each session below is self-contained so it can be completed in a single focused chat without burning excessive tokens.

### Session 1: Hardware Thermal Printing & Cash Drawer (Port from `shopify_pos`)
- **Goal:** Add direct ESC/POS thermal receipt printing (USB/Network 58mm & 80mm) and cash drawer kick (`ESC p`) to `vendify_pos` alongside the existing PDF/iframe fallback.
- **Reference Source:** `shopify_pos` `ReceiptService` / `esc_pos_utils_plus` + Windows/Android thermal printer settings.
- **Target Files:**
  - `vendify_pos/lib/services/thermal_print_service.dart` (new)
  - `vendify_pos/lib/services/print_service.dart` (dispatch to thermal printer when configured, fallback to PDF/iframe)
  - `vendify_pos/lib/screens/pos/widgets/print_settings_dialog.dart` (add IP/Port/USB printer & auto-open drawer toggles)
- **Done When:** Test receipt prints cleanly on an 80mm printer + drawer kicks on Cash sale; `flutter analyze` & `flutter test` pass.

### Session 2: In-App OTA Updater & Native Installers (Windows + Android)
- **Goal:** Port `shopify_pos`'s OTA `UpdateService` into `vendify_pos` pointing at `https://erp.arksoftsolutions.com/version.json`, and build signed Windows & Android `v2.1.0` installers.
- **Target Files:**
  - `vendify_pos/lib/services/update_service.dart` (new — compares `ApiConfig.appBuild` against `/version.json`)
  - `vendify_pos/lib/screens/settings/settings_screen.dart` ("Check for Updates" tile + startup update banner)
  - `scripts/bump-version.php` (already updates `public/version.json` & `public/vendify-pos/version.json`)
- **Done When:** Desktop/Android app detects newer build from `erp.arksoftsolutions.com/version.json` and launches installer download.

### Session 3: Customer Facing Display (CFD) + Hive Fast Catalog Cache + Kiosk Controls
- **Goal:** Port `shopify_pos`'s local WebSocket CFD server (`shelf_web_socket`), Hive local product/customer cache for instant cold-start, `window_manager` desktop kiosk controls, and X-Out shift report.
- **Target Files:**
  - `vendify_pos/lib/services/cfd_server_service.dart` (broadcasts `CartState` updates on port `8765`)
  - `vendify_pos/lib/services/offline_storage_service.dart` (upgrade hot catalog lookup to Hive box)
  - `vendify_pos/lib/screens/pos/shift_management_screen.dart` (add printable X-Out / Z-Out thermal summary)
- **Done When:** Secondary CFD screen updates live on cart changes; cold-start catalog loads in <200ms offline.

### Session 4: Deduplicate the 6 Vertical POS Layouts onto `PosShell`
- **Goal:** Eliminate code duplication across `retail_pos_screen.dart`, `restaurant_pos_screen.dart`, `saloon_pos_screen.dart`, `clinic_pos_screen.dart`, `repair_pos_screen.dart`, and `wholesale_pos_screen.dart` by extracting a shared `PosShell` widget.
- **Target Files:**
  - `vendify_pos/lib/screens/pos/widgets/pos_shell.dart` (shared header, search, category bar, cart panel, shift/sync/locale controls)
  - Each vertical layout passes only its specialized product grid & action slots into `PosShell`.
- **Done When:** Net LOC reduced by >1,500 lines, all 6 verticals render identically, `flutter analyze` & `flutter test` pass.

---

## Important Constraints to Preserve
- **Do NOT remove `certificate_password`** in `vendify_pos/pubspec.yaml` (private repo under owner supervision).
- **Never commit** `.env`, SiteGround DB passwords, or SSH private keys.
- **Always use single quotes (`''`)** for SQL string literals in `DB::raw(...)` (PostgreSQL treats `""` as identifiers).
