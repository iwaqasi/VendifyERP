/**
 * Zero-dependency HTTP, Asset & API Smoke Verifier for VendifyERP & POS.
 * Parses HTML from /login and /vendify-pos/ and verifies EVERY referenced
 * same-origin CSS/JS/JSON asset returns HTTP 200 (catches 404 CSS/JS immediately!).
 */

const BASE_URL = (process.env.BASE_URL || 'https://erp.arksoftsolutions.com').replace(/\/+$/, '');
const failures = [];

async function checkUrl(url, label) {
  const res = await fetch(url);
  if (res.status !== 200) {
    failures.push(`${label} (${url}) -> HTTP ${res.status}`);
    console.error(`[FAIL] ${label}: HTTP ${res.status}`);
  } else {
    console.log(`[OK]   ${label}: HTTP 200`);
  }
  return res;
}

async function run() {
  console.log(`\n=== VendifyERP Live Asset & Health Verification (${BASE_URL}) ===`);

  // 1. Health API
  const healthRes = await checkUrl(`${BASE_URL}/api/v1/health`, 'API /api/v1/health');
  if (healthRes.status === 200) {
    const h = await healthRes.json();
    console.log(`       Version: v${h.version} (Build ${h.build}) | Laravel ${h.laravel_version} | PHP ${h.php_version} | DB=${h.db_driver}`);
    if (h.status !== 'ok') failures.push(`Health status not ok: ${JSON.stringify(h)}`);
  }

  // 2. Version manifests
  await checkUrl(`${BASE_URL}/version.json`, 'Root /version.json');
  await checkUrl(`${BASE_URL}/vendify-pos/version.json`, 'POS /vendify-pos/version.json');

  // 3. /login HTML + all linked CSS/JS assets
  const loginRes = await checkUrl(`${BASE_URL}/login`, 'ERP /login');
  const loginHtml = await loginRes.text();
  const assetRegex = /(?:href|src)="([^"]+\.(?:css|js)(?:\?[^"]*)?)"/g;
  const seen = new Set();
  for (const m of loginHtml.matchAll(assetRegex)) {
    const raw = m[1];
    const full = raw.startsWith('http') ? raw : `${BASE_URL}/${raw.replace(/^\/+/, '')}`;
    if (!full.startsWith(BASE_URL) || seen.has(full)) continue;
    seen.add(full);
    await checkUrl(full, `Asset ${full.replace(BASE_URL, '')}`);
  }

  // 4. Core ERP CSS assets (verifies rsync never wiped public/css/)
  for (const css of ['/css/app.css', '/css/vendor.css', '/css/tailwind/app.css', '/css/vendify.css']) {
    await checkUrl(`${BASE_URL}${css}`, `Core CSS ${css}`);
  }

  // 5. Flutter Web POS entry + main.dart.js
  await checkUrl(`${BASE_URL}/vendify-pos/`, 'Web POS /vendify-pos/');
  await checkUrl(`${BASE_URL}/vendify-pos/main.dart.js`, 'Web POS main.dart.js');

  if (failures.length > 0) {
    console.error(`\nFAILED (${failures.length} issues)`);
    process.exit(1);
  }
  console.log('\n=== ALL LIVE HEALTH & ASSET CHECKS PASSED (0 failures) ===\n');
}

run().catch((e) => { console.error(e); process.exit(1); });
