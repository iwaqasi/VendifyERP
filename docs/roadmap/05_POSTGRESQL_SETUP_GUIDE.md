# VendifyERP — PostgreSQL Local Setup & Migration Runbook

Because PostgreSQL is not yet installed on this machine, here is the exact checklist of what is required from you so we can run and verify the PostgreSQL cutover locally.

---

## 1. Install PostgreSQL 16 or 17 on Windows (Pick One)

### Option A — Laravel Herd Pro (Easiest if you have Herd Pro)
1. Open **Herd** → **Services** → click **Add Service** → **PostgreSQL 16** (or 17).
2. Start the PostgreSQL service on port `5432`.

### Option B — Official PostgreSQL Windows Installer (Free)
1. Download PostgreSQL 16/17 from https://www.enterprisedb.com/downloads/postgres-postgresql-downloads
2. Install with default port `5432` and note the `postgres` superuser password.
3. Add `C:\Program Files\PostgreSQL\16\bin` (or `17\bin`) to your Windows `PATH`.

### Option C — Docker Desktop
```powershell
docker run --name vendify-postgres -e POSTGRES_PASSWORD=postgres -e POSTGRES_DB=vendify_erp -p 5432:5432 -d postgres:16
```

---

## 2. Verify PHP `pdo_pgsql` Extension in Herd
Run in PowerShell:
```powershell
php -m | Select-String pgsql
```
If `pdo_pgsql` is listed, you're ready! (Herd's PHP 8.3 includes `pdo_pgsql` out of the box.)

---

## 3. Create the Databases
```powershell
psql -U postgres -c "CREATE DATABASE vendify_erp;"
psql -U postgres -c "CREATE DATABASE ultimatepos_test;"
```

---

## 4. Migrate Data From MySQL → PostgreSQL
Using `pgloader` (via WSL or Docker):
```powershell
docker run --rm --network host -v "${PWD}/scripts/pgloader:/load" dimitri/pgloader:latest pgloader /load/vendify.load
```
Then run the reconciliation script to verify 100% row-count & financial-total parity:
```powershell
php scripts/pgloader/verify_migration.php
```

---

## 5. Point Laravel to PostgreSQL & Run the Test Suite
Update `.env` (or test via environment overrides):
```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=vendify_erp
DB_USERNAME=postgres
DB_PASSWORD=postgres
```
Then let me know once PostgreSQL is running—I will run the full PHPUnit suite against PostgreSQL and fix any remaining strict `GROUP BY` / raw SQL issues across all reports and modules.
