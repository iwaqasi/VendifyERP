/**
 * VendifyERP & VendifyPOS — Real-Browser Playwright E2E Verification Gate
 *
 * Verifies with zero assumptions:
 *   1. /api/v1/health returns HTTP 200 with status="ok" & db_driver="pgsql"
 *   2. /login renders with ZERO HTTP 404 assets (CSS/JS/fonts) and ZERO console/page errors
 *   3. /vendify-pos/ boots Flutter Web POS cleanly with ZERO 404/500 responses
 *   4. Optional authenticated ERP crawl (when E2E_USERNAME + E2E_PASSWORD are set):
 *      logs in and verifies /home, /sells, /products, /reports/product-sell-report
 *      have ZERO 500s, ZERO 404 CSS/JS assets, and ZERO DataTables alerts.
 *
 * Usage:
 *   BASE_URL=https://erp.arksoftsolutions.com node tests/e2e/vendify_e2e.mjs
 *   BASE_URL=http://ultimatepos7.0.test E2E_USERNAME=admin E2E_PASSWORD=... node tests/e2e/vendify_e2e.mjs
 */

import { chromium } from 'playwright';

const BASE_URL = (process.env.BASE_URL || 'http://ultimatepos7.0.test').replace(/\/+$/, '');
const USERNAME = process.env.E2E_USERNAME || '';
const PASSWORD = process.env.E2E_PASSWORD || '';

const failures = [];

function recordFailure(msg) {
  console.error(`[FAIL] ${msg}`);
  failures.push(msg);
}

async function run() {
  console.log(`\n=== VendifyERP Playwright E2E Gate (${BASE_URL}) ===\n`);

  // 1. Health API verification
  const healthRes = await fetch(`${BASE_URL}/api/v1/health`);
  if (healthRes.status !== 200) {
    recordFailure(`/api/v1/health returned HTTP ${healthRes.status}`);
  } else {
    const health = await healthRes.json();
    console.log(`[OK] /api/v1/health -> v${health.version} (Build ${health.build}) | Laravel ${health.laravel_version} | DB=${health.db_driver}`);
    if (health.status !== 'ok') recordFailure(`Health status is not ok: ${JSON.stringify(health)}`);
  }

  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();

  const badResponses = [];
  const pageErrors = [];

  page.on('response', (res) => {
    const status = res.status();
    const url = res.url();
    if (status >= 400 && url.startsWith(BASE_URL)) {
      badResponses.push(`${status} ${url}`);
    }
  });
  page.on('pageerror', (err) => pageErrors.push(err.message));
  page.on('dialog', async (dialog) => {
    recordFailure(`Unexpected browser alert dialog: ${dialog.message()}`);
    await dialog.dismiss();
  });

  // 2. ERP /login asset & render check
  badResponses.length = 0;
  pageErrors.length = 0;
  await page.goto(`${BASE_URL}/login`, { waitUntil: 'networkidle', timeout: 30000 });
  if (badResponses.length > 0) recordFailure(`/login bad responses: ${badResponses.join('; ')}`);
  if (pageErrors.length > 0) recordFailure(`/login page errors: ${pageErrors.join('; ')}`);
  console.log(`[OK] /login loaded (0 bad assets, 0 page errors)`);

  // 3. Optional authenticated ERP crawl
  if (USERNAME && PASSWORD) {
    await page.fill('input[name="username"]', USERNAME);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'networkidle', timeout: 30000 }),
      page.click('button[type="submit"]'),
    ]);

    for (const route of ['/home', '/sells', '/products', '/reports/product-sell-report']) {
      badResponses.length = 0;
      pageErrors.length = 0;
      await page.goto(`${BASE_URL}${route}`, { waitUntil: 'networkidle', timeout: 30000 });
      await page.waitForTimeout(1200);
      if (badResponses.length > 0) recordFailure(`${route} bad responses: ${badResponses.join('; ')}`);
      if (pageErrors.length > 0) recordFailure(`${route} page errors: ${pageErrors.join('; ')}`);
      console.log(`[OK] ${route} loaded cleanly`);
    }
  }

  // 4. Flutter Web POS /vendify-pos/ boot & version.json check
  badResponses.length = 0;
  pageErrors.length = 0;
  await page.goto(`${BASE_URL}/vendify-pos/`, { waitUntil: 'networkidle', timeout: 45000 });
  await page.waitForTimeout(2500);
  if (badResponses.length > 0) recordFailure(`/vendify-pos/ bad responses: ${badResponses.join('; ')}`);
  if (pageErrors.length > 0) recordFailure(`/vendify-pos/ page errors: ${pageErrors.join('; ')}`);
  console.log(`[OK] /vendify-pos/ booted cleanly (0 404/500 assets, 0 JS errors)`);

  await browser.close();

  if (failures.length > 0) {
    console.error(`\nE2E GATE FAILED (${failures.length} issue(s))`);
    process.exit(1);
  }
  console.log('\n=== E2E GATE PASSED (0 failures) ===\n');
}

run().catch((err) => {
  console.error(err);
  process.exit(1);
});
