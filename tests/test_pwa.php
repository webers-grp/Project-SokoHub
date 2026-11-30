<?php
/**
 * SokoHub Progressive Web App (PWA) & Web Push Verification Suite
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/push.php';
require_once __DIR__ . '/../includes/notifications.php';

$passed = 0;
$failed = 0;

function assert_pwa(bool $condition, string $testName, string $details = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$testName}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$testName}" . ($details ? ": {$details}" : '') . "\n";
    }
}

echo "=========================================================\n";
echo " SokoHub Progressive Web App (PWA) Verification Suite\n";
echo "=========================================================\n\n";

// 1. Web App Manifest
echo "1. Web App Manifest & App Metadata\n";
$manifestPath = __DIR__ . '/../manifest.json';
assert_pwa(file_exists($manifestPath), 'PWA-01a: manifest.json exists in project root');

$manifestData = json_decode((string) @file_get_contents($manifestPath), true);
assert_pwa(is_array($manifestData), 'PWA-01b: manifest.json contains valid JSON');
assert_pwa(!empty($manifestData['name']) && str_contains($manifestData['name'], 'SokoHub'), 'PWA-01c: Manifest defines correct app name');
assert_pwa(!empty($manifestData['short_name']) && $manifestData['short_name'] === 'SokoHub', 'PWA-01d: Manifest defines short_name');
assert_pwa(($manifestData['display'] ?? '') === 'standalone', 'PWA-01e: Manifest display is set to standalone');
assert_pwa(!empty($manifestData['start_url']), 'PWA-01f: Manifest start_url is defined');
assert_pwa(!empty($manifestData['theme_color']) && strtoupper($manifestData['theme_color']) === '#FF6600', 'PWA-01g: Manifest theme_color matches SokoHub orange');

// Check Manifest Icons
$icons = $manifestData['icons'] ?? [];
assert_pwa(count($icons) >= 6, 'PWA-01h: Manifest defines full multi-size icon set');

$has192 = false;
$has512 = false;
$hasMaskable = false;
foreach ($icons as $ico) {
    $sizes = $ico['sizes'] ?? '';
    $purpose = $ico['purpose'] ?? 'any';
    if ($sizes === '192x192') $has192 = true;
    if ($sizes === '512x512') $has512 = true;
    if ($purpose === 'maskable') $hasMaskable = true;

    $icoFile = __DIR__ . '/../' . ltrim($ico['src'], './');
    if (!file_exists($icoFile)) {
        assert_pwa(false, "PWA-01i: Referenced icon {$ico['src']} exists on disk");
    }
}
assert_pwa($has192, 'PWA-01j: 192x192 icon declared in manifest');
assert_pwa($has512, 'PWA-01k: 512x512 icon declared in manifest');
assert_pwa($hasMaskable, 'PWA-01l: Maskable purpose icon declared in manifest');

// Apple Touch Icons
assert_pwa(file_exists(__DIR__ . '/../assets/img/icons/apple-touch-icon.png'), 'PWA-01m: apple-touch-icon.png exists');
assert_pwa(file_exists(__DIR__ . '/../assets/img/icons/apple-touch-icon-180x180.png'), 'PWA-01n: apple-touch-icon-180x180.png exists');

// 2. Service Worker & Caching Logic
echo "\n2. Service Worker Implementation & Safety Rules\n";
$swPath = __DIR__ . '/../sw.js';
assert_pwa(file_exists($swPath), 'PWA-02a: Service worker sw.js exists in project root');

$swContent = (string) @file_get_contents($swPath);
assert_pwa(str_contains($swContent, 'sokohub-static-v1'), 'PWA-02b: sw.js defines versioned static cache');
assert_pwa(str_contains($swContent, 'sokohub-dynamic-v1'), 'PWA-02c: sw.js defines versioned dynamic cache');
assert_pwa(str_contains($swContent, 'offline.html'), 'PWA-02d: sw.js pre-caches offline fallback shell');

// Verify Strict Exclusions in Service Worker
assert_pwa(str_contains($swContent, 'checkout') && str_contains($swContent, 'STRICT_NETWORK_PATTERNS'), 'PWA-02e: sw.js strictly excludes checkout from caching');
assert_pwa(str_contains($swContent, 'mpesa_'), 'PWA-02f: sw.js strictly excludes M-Pesa API endpoints');
assert_pwa(str_contains($swContent, 'devconsole/'), 'PWA-02g: sw.js strictly excludes Developer Console');
assert_pwa(str_contains($swContent, 'login') && str_contains($swContent, 'register'), 'PWA-02h: sw.js strictly excludes auth endpoints');
assert_pwa(str_contains($swContent, "request.method !== 'GET'"), 'PWA-02i: sw.js bypasses cache for all non-GET requests');
assert_pwa(str_contains($swContent, "addEventListener('push'"), 'PWA-02j: sw.js listens for Web Push events');
assert_pwa(str_contains($swContent, "addEventListener('notificationclick'"), 'PWA-02k: sw.js handles notification clicks');

// 3. Offline Fallback Shell
echo "\n3. Offline Fallback Experience\n";
$offlinePath = __DIR__ . '/../offline.html';
assert_pwa(file_exists($offlinePath), 'PWA-03a: offline.html exists in project root');

$offlineHtml = (string) @file_get_contents($offlinePath);
assert_pwa(str_contains($offlineHtml, "You're Offline"), 'PWA-03b: offline.html contains friendly offline message');
assert_pwa(str_contains($offlineHtml, 'Retry Connection'), 'PWA-03c: offline.html provides retry action button');
assert_pwa(str_contains($offlineHtml, 'M-Pesa') && str_contains($offlineHtml, 'active connection'), 'PWA-03d: offline.html clearly notes payment requires connection');
assert_pwa(str_contains($offlineHtml, 'Kirinyaga'), 'PWA-03e: offline.html contains local Kirinyaga hub references');

// 4. HTML Head & iOS Support
echo "\n4. HTML Head Integration & iOS Support\n";
$headerFile = (string) @file_get_contents(__DIR__ . '/../includes/header.php');
assert_pwa(str_contains($headerFile, 'rel="manifest"'), 'PWA-04a: header.php links manifest.json');
assert_pwa(str_contains($headerFile, 'name="apple-mobile-web-app-capable"'), 'PWA-04b: header.php sets apple-mobile-web-app-capable');
assert_pwa(str_contains($headerFile, 'rel="apple-touch-icon"'), 'PWA-04c: header.php declares apple-touch-icon');
assert_pwa(str_contains($headerFile, 'viewport-fit=cover'), 'PWA-04d: header.php specifies viewport-fit=cover for device notches');
assert_pwa(str_contains($headerFile, 'name="theme-color"'), 'PWA-04e: header.php declares theme-color meta tag');

$footerFile = (string) @file_get_contents(__DIR__ . '/../includes/footer.php');
assert_pwa(str_contains($footerFile, 'assets/js/pwa.js'), 'PWA-04f: footer.php loads assets/js/pwa.js');
assert_pwa(str_contains($footerFile, 'data-pwa-install'), 'PWA-04g: footer.php includes manual PWA install hook');

// 5. Web Push Notification Engine
echo "\n5. Web Push Engine & User Subscriptions\n";
assert_pwa(PushNotification::isEnabled() === true, 'PWA-05a: Web Push is enabled in configuration');
assert_pwa(!empty(PushNotification::getPublicKey()), 'PWA-05b: VAPID public key is configured');
assert_pwa(!empty(PushNotification::getPrivateKey()), 'PWA-05c: VAPID private key is configured');

// Test Subscription Storage
$pdo = get_db_connection();
$testUserId = (int) $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 1;
$testSub = [
    'endpoint' => 'https://fcm.googleapis.com/fcm/send/test_token_sokohub_123',
    'keys'     => [
        'p256dh' => 'BDqF2...test_key',
        'auth'   => 'test_auth_secret',
    ],
];

$saved = PushNotification::saveSubscription($testUserId, $testSub);
assert_pwa($saved === true, 'PWA-05d: PushNotification::saveSubscription succeeds');

$retrieved = PushNotification::getSubscription($testUserId);
assert_pwa(is_array($retrieved) && ($retrieved['endpoint'] ?? '') === $testSub['endpoint'], 'PWA-05e: PushNotification::getSubscription retrieves saved payload');

// Test Push Dispatch (simulation / test endpoint)
$dispatch = PushNotification::send($testUserId, 'Order Confirmed', 'Your order TEST-001 has been confirmed!', 'pages/buyer/orders.php');
assert_pwa($dispatch['ok'] === true, 'PWA-05f: PushNotification::send completes cleanly for test subscriber');

// Cleanup Subscription
$removed = PushNotification::removeSubscription($testUserId);
assert_pwa($removed === true, 'PWA-05g: PushNotification::removeSubscription removes record');
assert_pwa(PushNotification::getSubscription($testUserId) === null, 'PWA-05h: Subscription no longer exists after removal');

// 6. Push Subscription API Controller
echo "\n6. Push Subscription HTTP API Controller\n";
$apiSource = (string) @file_get_contents(__DIR__ . '/../pages/api/push_subscription.php');
assert_pwa(str_contains($apiSource, 'PushNotification::getPublicKey()'), 'PWA-06a: API returns VAPID public key on GET');
assert_pwa(str_contains($apiSource, 'PushNotification::saveSubscription('), 'PWA-06b: API saves subscription on POST');
assert_pwa(str_contains($apiSource, 'PushNotification::removeSubscription('), 'PWA-06c: API removes subscription on unsubscribe');

// 7. Live Server HTTP Probing (Port 8088)
echo "\n7. Live HTTP Probing Against Running Server\n";
$baseUrl = 'http://127.0.0.1:8088';

function pwa_http_code(string $url): int
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 3,
        CURLOPT_CONNECTTIMEOUT => 2,
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
}

$manifestHttp = pwa_http_code($baseUrl . '/manifest.json');
assert_pwa($manifestHttp === 200, 'PWA-07a: HTTP GET /manifest.json returns 200 OK', "Got {$manifestHttp}");

$swHttp = pwa_http_code($baseUrl . '/sw.js');
assert_pwa($swHttp === 200, 'PWA-07b: HTTP GET /sw.js returns 200 OK', "Got {$swHttp}");

$offlineHttp = pwa_http_code($baseUrl . '/offline.html');
assert_pwa($offlineHttp === 200, 'PWA-07c: HTTP GET /offline.html returns 200 OK', "Got {$offlineHttp}");

$pushApiHttp = pwa_http_code($baseUrl . '/pages/api/push_subscription.php');
assert_pwa($pushApiHttp === 200, 'PWA-07d: HTTP GET /pages/api/push_subscription.php returns 200 OK', "Got {$pushApiHttp}");

echo "\n=========================================================\n";
printf("   PWA & Mobile App Suite: %d PASSED, %d FAILED\n", $passed, $failed);
echo "=========================================================\n";

if ($failed > 0) {
    exit(1);
}
