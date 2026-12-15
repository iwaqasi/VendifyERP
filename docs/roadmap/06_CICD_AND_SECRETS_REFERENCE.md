# VendifyERP — CI/CD & GitHub Actions Secrets Reference

**Workflow File:** `.github/workflows/ci.yml`  
**Production Target:** `https://erp.arksoftsolutions.com` (SiteGround)  
**Last Updated:** 2026-12-15

> **Security Note:** This document lists secret **names and purposes only**—never store actual private keys or production passwords inside git.

---

## 1. GitHub Repository Secrets

Configured at: **GitHub Repo → Settings → Secrets and variables → Actions → Secrets → Repository secrets**

| Secret Name | Purpose | Example / Format |
|---|---|---|
| `SITEGROUND_HOST` | SiteGround SSH hostname | `ssh.arksoftsolutions.com` |
| `SITEGROUND_PORT` | SiteGround SSH port | `18765` |
| `SITEGROUND_USER` | SiteGround SSH account username | `u2391-...` |
| `SITEGROUND_PATH` | Absolute path to Laravel root on SiteGround | `~/www/erp.arksoftsolutions.com/public_html` |
| `SITEGROUND_SSH_KEY` | OpenSSH private key matching the public key authorized in SiteGround Site Tools | Full contents of `C:\Users\vikki\.ssh\siteground_ed25519` (`-----BEGIN OPENSSH PRIVATE KEY----- ...`) |

---

## 2. GitHub Repository Variables

Configured at: **GitHub Repo → Settings → Secrets and variables → Actions → Variables → Repository variables**

| Variable Name | Value | Purpose |
|---|---|---|
| `ENABLE_AUTO_DEPLOY` | `true` / `false` | Master switch for automatic production deployment on push to `main`. Set to `false` anytime you want to pause auto-deploys without editing workflow files. |

---

## 3. CI/CD Pipeline Flow (`.github/workflows/ci.yml`)

Every push or pull request to `main` runs **4 parallel test gates**:
1. **`laravel-tests`** — PHP 8.3 + MySQL 8 full PHPUnit suite.
2. **`laravel-pgsql-tests`** — PHP 8.3 + PostgreSQL 17 unit & API v1 PHPUnit suite.
3. **`flutter-pos`** — `flutter analyze` + `flutter test` for `vendify_pos/`.
4. **`flutter-cms`** — `flutter analyze` + `flutter test` for `vendify_cms/`.

### Automatic Production Deploy Gate (`deploy-siteground`)
- Runs **only** on `push` to `main`, **only** when `ENABLE_AUTO_DEPLOY == 'true'`, and **only after all 4 test jobs succeed**.
- Connects via SSH to SiteGround and executes:
  1. `php artisan down` (maintenance mode)
  2. `git fetch origin main && git reset --hard origin/main`
  3. `composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader`
  4. `php artisan migrate --force`
  5. `php artisan optimize:clear` + rebuilds config/route/view caches + `package:discover`
  6. `php artisan queue:restart` + `php artisan up`
  7. Verifies `https://erp.arksoftsolutions.com/api/v1/health` returns `"status":"ok"`.

---

## 4. Rotating Keys or Pausing Deploys
- **Pause auto-deploy temporarily:** Change `ENABLE_AUTO_DEPLOY` to `false` in GitHub Variables.
- **Rotate SSH key:** Generate a new `ed25519` keypair, add the public key in SiteGround Site Tools → Devs → SSH Keys Manager, and update `SITEGROUND_SSH_KEY` in GitHub Secrets.
- **Verify live deployed version & DB driver anytime:**
  ```powershell
  Invoke-RestMethod -Uri "https://erp.arksoftsolutions.com/api/v1/health"
  ```
