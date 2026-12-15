# VendifyERP — Document 1: Our Skills & Capabilities

**Project:** VendifyERP & VendifyPOS (Multi-Tenant ERP + Cross-Platform POS + CMS)  
**Target Score:** 9.0 / 10 (Current Baseline: 6.8 / 10)  
**Last Updated:** 2026-12-15

---

## 1. Core Engineering Capabilities

This document inventories the technical, architectural, and domain skills we bring to VendifyERP as we take full ownership and elevate it to a 9/10 production-grade SaaS product.

### Backend & Platform Engineering (Laravel / PHP)
- **Laravel Modernization**: Incremental upgrades across major versions (Laravel 9 → 10 → 11 → 12), PHP 8.2/8.3+ strict typing, dependency replacement (removing abandoned packages like `laravelcollective/html` and custom forks), and modern service/action architecture.
- **Multi-Tenant SaaS Architecture**: Strict `business_id` tenant isolation, IDOR protection, Superadmin subscription & feature-flag licensing (`VerifyPosLicense`), role-based access control (`spatie/laravel-permission`), and Laravel Passport OAuth2 token lifecycle management.
- **Database Engineering (MySQL → PostgreSQL)**: Schema squashing, `pgloader` data migration, translating MySQL-specific SQL (`DATE_FORMAT`, `GROUP_CONCAT`, `IFNULL`, `MODIFY COLUMN`, loose `GROUP BY`) to ANSI/PostgreSQL-native SQL, indexing, and transactional integrity.
- **Modular Monolith Maintenance**: Working cleanly across `app/` (241 PHP files) and `Modules/` (669 PHP files across `Superadmin`, `Accounting`, `Crm`, `Essentials`, `Repair`) without breaking existing ERP workflows.

### Cross-Platform Frontend & Mobile (Flutter / Dart)
- **Flutter Multi-Platform Delivery**: Single codebase shipping Windows desktop (MSIX), Android (APK), and Web (`vendify_pos` + `vendify_cms`).
- **State Management Consolidation**: Standardizing on **Riverpod** (removing dual `provider` + `riverpod` mixing), building shared POS cart/checkout engines, and eliminating code duplication across the 6 vertical POS layouts.
- **Offline-First & Resilient Sync**: Local persistence, offline transaction queueing, idempotent server reconciliation (`local_transaction_id`), and hardware integration (barcode scanners, receipt printing/PDF).

### Quality, Security & DevOps
- **Automated Testing**: Expanding existing PHPUnit (`tests/Feature/Api/V1/*`) and Flutter (`vendify_pos/test/*`) suites to cover multi-tenancy, financial calculations, PostgreSQL compatibility, and POS workflows.
- **Security Hardening**: Secret management (eliminating hardcoded keys/passwords), secure token storage, route middleware audits, fail-closed authorization, and PII-safe logging.
- **Release & Deployment Automation**: Version bumping, upgrade packaging, CI pipelines, and zero-downtime deployment workflows.

### Domain & Regional Specialization (GCC / Kuwait)
- **Multi-Industry ERP & POS Flows**: Retail, Saloon & Spa (appointments, staff scheduling, tips, commissions), Repair (job sheets, device tracking), Restaurant (tables, KOT, KDS), Clinic (appointments/sessions), and Wholesale (price groups, credit limits).
- **Regional Compliance & Payments**: ZATCA Phase 1 QR codes, Kuwait MOCI QAYD / XBRL & VAT 2027 readiness, Arabic/English RTL/LTR UX, and GCC payment rails (MyFatoorah, KNET, Mada, Apple Pay, STC Pay).

---

## 2. How We Work Going Forward (Single-Owner Discipline)

To eliminate the "multi-agent drift" accumulated in earlier phases, every change from this point forward follows four rules:
1. **One Source of Truth**: One state management system (Riverpod), one validation path per endpoint, one shared POS cart engine, and docs kept in sync with code.
2. **Strangler-Fig Ownership**: Improve and own the product incrementally—never break working revenue features and never restart from zero.
3. **Test Before & After**: Every bug fix, refactor, Laravel bump, and PostgreSQL query conversion is backed by automated PHPUnit or Flutter tests.
4. **Security by Default**: Fail-closed licensing, zero secrets in versioned config files, and strict tenant scoping on every query.
