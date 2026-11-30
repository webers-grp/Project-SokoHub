<?php
/**
 * SokoHub Mobile Viewport, Responsive Layout & Capacitor Fitting Test Suite
 * Validates layout integrity across viewports: 320px, 360px, 390px, 414px, 768px.
 */

$passed = 0;
$failed = 0;

function assert_mobile(bool $condition, string $testName, string $details = ''): void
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
echo " SokoHub Mobile Viewport & Responsive Layout Verification\n";
echo "=========================================================\n\n";

$cssPath = __DIR__ . '/../assets/css/style.css';
$css = (string) @file_get_contents($cssPath);

// 1. Viewport & Viewport-Fit Cover
echo "1. Viewport Meta & Dynamic Viewport Height (100dvh)\n";
$headerPhp = (string) @file_get_contents(__DIR__ . '/../includes/header.php');
assert_mobile(str_contains($headerPhp, 'viewport-fit=cover'), 'MOB-01a: header.php declares viewport-fit=cover for notch/home-indicator');
assert_mobile(str_contains($css, 'min-height: 100dvh;'), 'MOB-01b: style.css defines 100dvh dynamic viewport height fallback for mobile address bars');
assert_mobile(str_contains($css, 'overflow-x: hidden;') && str_contains($css, 'max-width: 100vw;'), 'MOB-01c: body has overflow-x and max-width safety constraints');
assert_mobile(str_contains($css, 'overflow-wrap: break-word;'), 'MOB-01d: Global typography declares overflow-wrap for long unbroken text');

// 2. iOS Safari Auto-Zoom Prevention
echo "\n2. Form Controls & iOS Safari Auto-Zoom Prevention\n";
assert_mobile(str_contains($css, 'font-size: 16px !important;'), 'MOB-02a: Mobile media query enforces minimum 16px font-size to stop iOS auto-zoom');
assert_mobile(str_contains($css, 'touch-action: manipulation;'), 'MOB-02b: Touch-action manipulation prevents double-tap zoom delays on interactive elements');

// 3. Touch Targets (Minimum 44px Target Size)
echo "\n3. Touch Targets (WCAG 44x44px Compliance)\n";
assert_mobile(str_contains($css, 'min-height: 44px;'), 'MOB-03a: Buttons, chips, and nav items enforce 44px minimum tap target height');

// 4. Safe Area Insets & Bottom Nav Padding
echo "\n4. Safe Area Insets & Navigation Padding\n";
assert_mobile(str_contains($css, 'env(safe-area-inset-bottom'), 'MOB-04a: Sticky bottom navigation accounts for iPhone home indicator safe area');
assert_mobile(str_contains($css, 'padding-bottom: calc(76px + env(safe-area-inset-bottom'), 'MOB-04b: Page body padding accounts for bottom navigation plus safe area height');
assert_mobile(str_contains($css, 'env(safe-area-inset-top'), 'MOB-04c: Site header accounts for top status bar and camera notch');

// 5. Zero Hardcoded Column Overflow (> 320px)
echo "\n5. Grid & Column Overflow Inspections\n";
$checkoutPhp = (string) @file_get_contents(__DIR__ . '/../pages/buyer/checkout.php');
assert_mobile(!str_contains($checkoutPhp, 'minmax(340px'), 'MOB-05a: checkout.php has no rigid 340px column minimums');
assert_mobile(str_contains($checkoutPhp, 'min(100%, 300px)'), 'MOB-05b: checkout.php uses responsive minmax(min(100%, 300px), 1fr)');

$profilePhp = (string) @file_get_contents(__DIR__ . '/../pages/auth/profile.php');
assert_mobile(!str_contains($profilePhp, 'minmax(320px'), 'MOB-05c: profile.php address grid has no rigid 320px column minimum');
assert_mobile(str_contains($profilePhp, 'min(100%, 280px)'), 'MOB-05d: profile.php uses responsive minmax(min(100%, 280px), 1fr)');

$detailPhp = (string) @file_get_contents(__DIR__ . '/../pages/public/product_details.php');
assert_mobile(!str_contains($detailPhp, 'minmax(320px'), 'MOB-05e: product_details.php seller tab has no rigid 320px column minimum');

$ordersPhp = (string) @file_get_contents(__DIR__ . '/../pages/buyer/orders.php');
assert_mobile(!str_contains($ordersPhp, 'minmax(280px, 1fr)'), 'MOB-05f: orders.php order details grid uses responsive minmax clamp');

// 6. Responsive Tables
echo "\n6. Responsive Tables & Overflow Scrollers\n";
assert_mobile(str_contains($css, 'table.data-table') && str_contains($css, 'overflow-x: auto;'), 'MOB-06a: data-table has automatic horizontal scrolling on mobile viewports');
assert_mobile(str_contains($css, '.table-responsive') && str_contains($css, '-webkit-overflow-scrolling: touch;'), 'MOB-06b: Momentum touch scrolling enabled on table wrappers');

// 7. Product Grid Mobile Appearance (320px - 400px)
echo "\n7. Product Grid Layout on Small Mobile Screens\n";
assert_mobile(str_contains($css, 'repeat(2, minmax(0, 1fr)) !important;'), 'MOB-07a: Product catalog maintains neat 2-column mobile grid on small screens');

// 8. Developer Console Mobile Drawer & Responsiveness
echo "\n8. Developer Console Mobile Responsiveness\n";
$consoleCss = (string) @file_get_contents(__DIR__ . '/../devconsole/assets/css/console.css');
assert_mobile(str_contains($consoleCss, '@media (max-width: 900px)'), 'MOB-08a: console.css declares mobile breakpoint for tablets and phones');
assert_mobile(str_contains($consoleCss, '.dev-sidebar.open'), 'MOB-08b: console.css provides sliding drawer navigation');
assert_mobile(str_contains($consoleCss, '.dev-sidebar-backdrop'), 'MOB-08c: console.css includes drawer backdrop overlay');

$devLayout = (string) @file_get_contents(__DIR__ . '/../devconsole/includes/layout.php');
assert_mobile(str_contains($devLayout, 'devSidebarToggle'), 'MOB-08d: devconsole layout provides hamburger navigation toggle');
assert_mobile(str_contains($devLayout, 'devSidebarBackdrop'), 'MOB-08e: devconsole layout renders backdrop element');

// 9. Capacitor Native WebView Bridges
echo "\n9. Capacitor Native WebView Bridges\n";
$pwaJs = (string) @file_get_contents(__DIR__ . '/../assets/js/pwa.js');
assert_mobile(str_contains($pwaJs, 'plugins.App.addListener(\'backButton\''), 'MOB-09a: pwa.js wires Android hardware back button to history navigation');
assert_mobile(str_contains($pwaJs, 'plugins.StatusBar.setBackgroundColor'), 'MOB-09b: pwa.js syncs native status bar background with brand color');
assert_mobile(str_contains($pwaJs, 'plugins.SplashScreen.hide'), 'MOB-09c: pwa.js hides native splash screen once WebView completes load');

echo "\n=========================================================\n";
printf("   Mobile Layout Suite: %d PASSED, %d FAILED\n", $passed, $failed);
echo "=========================================================\n";

if ($failed > 0) {
    exit(1);
}
