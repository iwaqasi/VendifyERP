<?php

/**
 * VendifyERP — MySQL vs PostgreSQL Migration Reconciliation Script
 *
 * Compares table row counts and key financial totals between the source MySQL
 * database and the target PostgreSQL database after running pgloader.
 *
 * Usage:
 *   php scripts/pgloader/verify_migration.php
 *
 * Environment overrides (optional):
 *   MYSQL_DSN, MYSQL_USER, MYSQL_PASS
 *   PGSQL_DSN, PGSQL_USER, PGSQL_PASS
 */

$mysqlDsn = getenv('MYSQL_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=ultimatepos';
$mysqlUser = getenv('MYSQL_USER') ?: 'root';
$mysqlPass = getenv('MYSQL_PASS') !== false ? getenv('MYSQL_PASS') : '';

$pgsqlDsn = getenv('PGSQL_DSN') ?: 'pgsql:host=127.0.0.1;port=5432;dbname=vendify_erp';
$pgsqlUser = getenv('PGSQL_USER') ?: 'postgres';
$pgsqlPass = getenv('PGSQL_PASS') !== false ? getenv('PGSQL_PASS') : '';

try {
    $mysql = new PDO($mysqlDsn, $mysqlUser, $mysqlPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pgsql = new PDO($pgsqlDsn, $pgsqlUser, $pgsqlPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) {
    fwrite(STDERR, "Connection failed: {$e->getMessage()}\n");
    exit(1);
}

$coreTables = [
    'business',
    'business_locations',
    'users',
    'contacts',
    'products',
    'variations',
    'variation_location_details',
    'transactions',
    'transaction_sell_lines',
    'transaction_payments',
    'pos_shifts',
    'activity_log',
];

$failures = 0;

echo "=== Row Count Verification ===\n";
foreach ($coreTables as $table) {
    $mCount = (int) $mysql->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    $pCount = (int) $pgsql->query("SELECT COUNT(*) FROM \"{$table}\"")->fetchColumn();
    $status = ($mCount === $pCount) ? 'OK' : 'MISMATCH';
    if ($status !== 'OK') {
        $failures++;
    }
    echo sprintf("  %-30s MySQL=%-8d PgSQL=%-8d [%s]\n", $table, $mCount, $pCount, $status);
}

echo "\n=== Financial Totals Verification ===\n";
$checks = [
    'Total sell final_total' => "SELECT ROUND(COALESCE(SUM(final_total), 0), 4) FROM transactions WHERE type = 'sell'",
    'Total purchase final_total' => "SELECT ROUND(COALESCE(SUM(final_total), 0), 4) FROM transactions WHERE type = 'purchase'",
    'Total transaction_payments' => "SELECT ROUND(COALESCE(SUM(amount), 0), 4) FROM transaction_payments",
    'Total stock qty_available' => "SELECT ROUND(COALESCE(SUM(qty_available), 0), 4) FROM variation_location_details",
];

foreach ($checks as $label => $sql) {
    $mVal = (string) $mysql->query($sql)->fetchColumn();
    $pVal = (string) $pgsql->query($sql)->fetchColumn();
    $status = (abs((float) $mVal - (float) $pVal) < 0.001) ? 'OK' : 'MISMATCH';
    if ($status !== 'OK') {
        $failures++;
    }
    echo sprintf("  %-30s MySQL=%-14s PgSQL=%-14s [%s]\n", $label, $mVal, $pVal, $status);
}

echo "\nResult: " . ($failures === 0 ? "ALL CHECKS PASSED\n" : "{$failures} MISMATCH(ES) FOUND\n");
exit($failures === 0 ? 0 : 1);
