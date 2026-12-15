<?php

/**
 * Authenticated Web & AJAX Route Smoke Test against the active database (PostgreSQL 17).
 * Uses Laravel's HTTP Kernel directly (GET requests only — read-only, zero mutations).
 */

require __DIR__ . '/../../vendor/autoload.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)';
$app = require __DIR__ . '/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

// Boot application
$bootReq = Illuminate\Http\Request::create('/', 'GET');
$app->instance('request', $bootReq);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\User::where('username', 'admin')->first()
    ?? App\User::where('username', 'superadmin')->first()
    ?? App\User::whereNotNull('business_id')->first();

if (! $user) {
    echo "No user found!\n";
    exit(1);
}

$business = App\Business::find($user->business_id);
$currency = DB::table('currencies')->where('id', $business->currency_id)->first();

echo "Testing as user: {$user->username} (id={$user->id}, business_id={$user->business_id}, driver=" . DB::connection()->getDriverName() . ")\n\n";

$routes = [
    // Dashboard & Home AJAX
    ['GET', '/home', false],
    ['GET', '/home/get-totals', true],
    ['GET', '/home/product-stock-alert', true],
    ['GET', '/home/purchase-payment-dues', true],
    ['GET', '/home/sales-payment-dues', true],
    ['GET', '/home/sells-chart', true],

    // Core ERP pages + DataTables AJAX
    ['GET', '/users', false],
    ['GET', '/users', true],
    ['GET', '/roles', false],
    ['GET', '/contacts?type=customer', false],
    ['GET', '/contacts?type=customer', true],
    ['GET', '/contacts?type=supplier', false],
    ['GET', '/contacts?type=supplier', true],
    ['GET', '/products', false],
    ['GET', '/products', true],
    ['GET', '/purchases', false],
    ['GET', '/purchases', true],
    ['GET', '/sells', false],
    ['GET', '/sells', true],
    ['GET', '/pos/create', false],
    ['GET', '/stock-transfers', false],
    ['GET', '/stock-transfers', true],
    ['GET', '/stock-adjustments', false],
    ['GET', '/stock-adjustments', true],
    ['GET', '/expenses', false],
    ['GET', '/expenses', true],
    ['GET', '/account/account', false],
    ['GET', '/bookings', false],

    // Reports
    ['GET', '/reports/profit-loss', false],
    ['GET', '/reports/purchase-sell', false],
    ['GET', '/reports/tax-report', false],
    ['GET', '/reports/stock-report', false],
    ['GET', '/reports/stock-report', true],
    ['GET', '/reports/trending-products', false],
    ['GET', '/reports/expense-report', false],
    ['GET', '/reports/register-report', false],
    ['GET', '/reports/product-sell-report', false],
    ['GET', '/reports/customer-supplier', false],
    ['GET', '/reports/activity-log', false],

    // Settings
    ['GET', '/business/settings', false],
    ['GET', '/business-location', false],
    ['GET', '/tax-rates', false],

    // Modules (Superadmin, Accounting, CRM, Essentials, Repair)
    ['GET', '/superadmin', false],
    ['GET', '/superadmin/business', false],
    ['GET', '/superadmin/business', true],
    ['GET', '/superadmin/superadmin-subscription', false],
    ['GET', '/superadmin/superadmin-subscription', true],
    ['GET', '/superadmin/packages', false],
    ['GET', '/accounting/dashboard', false],
    ['GET', '/accounting/chart-of-accounts', false],
    ['GET', '/crm/dashboard', false],
    ['GET', '/hrm/dashboard', false],
    ['GET', '/repair/dashboard', false],
];

$failures = [];

foreach ($routes as [$method, $uri, $isAjax]) {
    $req = Illuminate\Http\Request::create($uri, $method);
    if ($isAjax) {
        $req->headers->set('X-Requested-With', 'XMLHttpRequest');
        $req->headers->set('Accept', 'application/json');
    }

    // Bind session with authenticated user & business context
    $session = $app->make('session.store');
    $session->start();
    $session->put('user', [
        'id' => $user->id,
        'surname' => $user->surname,
        'first_name' => $user->first_name,
        'last_name' => $user->last_name,
        'email' => $user->email,
        'business_id' => $user->business_id,
        'language' => $user->language ?? 'en',
    ]);
    $session->put('business', $business->toArray());
    if ($currency) {
        $session->put('currency', (array) $currency);
    }
    $req->setLaravelSession($session);
    Illuminate\Support\Facades\Auth::login($user);

    try {
        $res = $kernel->handle($req);
        $status = $res->getStatusCode();
        $tag = $isAjax ? 'AJAX' : 'PAGE';
        $jsonError = null;
        if ($isAjax && $status === 200) {
            $decoded = json_decode($res->getContent(), true);
            if (is_array($decoded) && ! empty($decoded['error'])) {
                $jsonError = (string) $decoded['error'];
            }
        }
        if ($status >= 500 || $jsonError !== null) {
            $errMsg = $jsonError ?? '';
            if ($errMsg === '' && property_exists($res, 'exception') && $res->exception) {
                $errMsg = $res->exception->getMessage() . ' @ ' . basename($res->exception->getFile()) . ':' . $res->exception->getLine();
            } elseif ($errMsg === '') {
                $errMsg = substr(strip_tags($res->getContent()), 0, 200);
            }
            $failures[] = [$tag, $uri, $status, $errMsg];
            echo sprintf("[FAIL %d] %-4s %-35s %s\n", $status, $tag, $uri, $errMsg);
        } else {
            echo sprintf("[OK   %d] %-4s %-35s\n", $status, $tag, $uri);
        }
        $kernel->terminate($req, $res);
    } catch (Throwable $e) {
        $tag = $isAjax ? 'AJAX' : 'PAGE';
        $errMsg = $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
        $failures[] = [$tag, $uri, 500, $errMsg];
        echo sprintf("[ERR  500] %-4s %-35s %s\n", $tag, $uri, $errMsg);
    }
}

echo "\n=== SUMMARY: " . (count($routes) - count($failures)) . "/" . count($routes) . " OK, " . count($failures) . " FAILED ===\n";
exit(count($failures) > 0 ? 1 : 0);
