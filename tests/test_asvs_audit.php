<?php
/**
 * SokoHub OWASP ASVS Defensive Security Verification Suite
 *
 * Verifies defensive controls across ASVS categories:
 * - V5: CSV / Formula Injection Sanitization
 * - V7: Global Exception Sanitization & Audit Logging
 * - V8 & V12: KYC Document Storage Protection & Uploads Script Execution Blocking
 * - V9: Communications & Strict TLS Peer Verification
 * - V11: Business Logic Controls (Refund Caps, Stock Decrement Concurrency, Payout Preconditions)
 * - V13: API & Endpoint Sliding-Window Rate Limiting
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/orders.php';
require_once __DIR__ . '/../includes/mpesa.php';

$passed = 0;
$failed = 0;

function assert_asvs(bool $cond, string $name, string $details = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$name}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$name}: {$details}\n";
    }
}

echo "=========================================================\n";
echo " SokoHub OWASP ASVS Defensive Security Verification\n";
echo "=========================================================\n\n";

$pdo = get_db_connection();

// 1. ASVS V9: Communications & TLS Verification
echo "1. Communications & Strict TLS Peer Verification (ASVS V9)\n";
$mpesaSource = file_get_contents(__DIR__ . '/../includes/mpesa.php');
$insecureSslCount = substr_count($mpesaSource, "CURLOPT_SSL_VERIFYPEER => \$config['is_live']");
assert_asvs($insecureSslCount === 0, 'ASVS-01a: Zero conditional or disabled SSL verification flags in includes/mpesa.php');
assert_asvs(str_contains($mpesaSource, 'CURLOPT_SSL_VERIFYPEER => true'), 'ASVS-01b: Strict CURLOPT_SSL_VERIFYPEER => true enforced on outbound Daraja calls');
assert_asvs(str_contains($mpesaSource, 'CURLOPT_SSL_VERIFYHOST => 2'), 'ASVS-01c: Strict CURLOPT_SSL_VERIFYHOST => 2 enforced on outbound Daraja calls');

// 2. ASVS V8 & V12: Sensitive Document Storage Protection
echo "\n2. File Storage & Sensitive KYC Document Protection (ASVS V8 & V12)\n";
$uploadsHtaccess = file_get_contents(__DIR__ . '/../assets/img/uploads/.htaccess');
$kycHtaccess = file_get_contents(__DIR__ . '/../assets/img/uploads/kyc/.htaccess');
assert_asvs(str_contains($uploadsHtaccess, 'Deny from all') || str_contains($uploadsHtaccess, 'Require all denied'), 'ASVS-02a: Uploads folder explicitly blocks script execution');
assert_asvs(str_contains($kycHtaccess, 'Require all denied') || str_contains($kycHtaccess, 'Deny from all'), 'ASVS-02b: KYC directory blocks all direct web browser HTTP access');

$kycUploadSource = file_get_contents(__DIR__ . '/../pages/dashboard/kyc_upload.php');
assert_asvs(str_contains($kycUploadSource, 'pages/api/kyc_document.php?id='), 'ASVS-02c: KYC upload UI links through authenticated controller instead of direct file path');

// 3. ASVS V11: Business Logic & Payout Destination Alerts
echo "\n3. Payout Destination Security & Real-Time Alerts (ASVS V11)\n";
$payoutSettingsSource = file_get_contents(__DIR__ . '/../pages/dashboard/seller_payout_settings.php');
assert_asvs(str_contains($payoutSettingsSource, 'seller.payout_destination_changed'), 'ASVS-03a: Payout destination changes record security audit event');
assert_asvs(str_contains($payoutSettingsSource, 'Notifications::notify('), 'ASVS-03b: Real-time notification dispatched to seller upon payout destination update');

// 4. ASVS V11: Business Logic & Refund Cap Protection
echo "\n4. Refund Balance Validation & Cap Defense (ASVS V11)\n";
// Create test buyer and test order
$testBuyerId = (int) $pdo->query("SELECT id FROM users WHERE role = 'buyer' LIMIT 1")->fetchColumn();
$testOrderCode = 'REF-CAP-TEST-' . bin2hex(random_bytes(3));
$pdo->prepare("
    INSERT INTO orders (order_code, buyer_id, total_amount, payment_method, payment_status, order_status, created_at)
    VALUES (:code, :bid, 500.00, 'M-Pesa', 'paid', 'delivered', NOW())
")->execute([':code' => $testOrderCode, ':bid' => $testBuyerId]);
$testOrderId = (int) $pdo->lastInsertId();

// Attempt refund exceeding order total (5,000 on a 500 order)
$overRefund = request_order_refund($pdo, $testOrderId, 5000.00, 'Customer requesting 5000 on 500 order', $testBuyerId);
assert_asvs($overRefund['ok'] === true, 'ASVS-04a: Excessive refund request is clamped to order total balance');
$refRecord = $pdo->query("SELECT amount FROM refunds WHERE order_id = {$testOrderId} ORDER BY id DESC LIMIT 1")->fetch();
assert_asvs((float) $refRecord['amount'] <= 500.01, 'ASVS-04b: Stored refund amount is strictly capped at order total (KES 500.00)');

// Clean up test order & refund
$pdo->exec("DELETE FROM refunds WHERE order_id = {$testOrderId}");
$pdo->exec("DELETE FROM orders WHERE id = {$testOrderId}");

// 5. ASVS V11: Payout Pre-condition State Verification
echo "\n5. Payout Execution Pre-Condition Verification (ASVS V11)\n";
$unpaidCode = 'TEST-UNPAID-' . bin2hex(random_bytes(3));
$pdo->exec("DELETE FROM orders WHERE order_code LIKE 'TEST-UNPAID-%'");

// Create a fake test payout attached to an UNPAID order
$pdo->prepare("
    INSERT INTO orders (order_code, buyer_id, total_amount, payment_method, payment_status, order_status, created_at)
    VALUES (:code, :bid, 1000.00, 'M-Pesa', 'unpaid', 'pending', NOW())
")->execute([':code' => $unpaidCode, ':bid' => $testBuyerId]);
$unpaidOrderId = (int) $pdo->lastInsertId();

$pdo->prepare("
    INSERT INTO payouts (order_id, user_id, recipient_type, gross_amount, platform_fee_amount, net_amount, payout_destination_type, payout_account, status, created_at)
    VALUES (:oid, :bid, 'seller', 1000.00, 20.00, 980.00, 'phone', '0712345678', 'pending', NOW())
")->execute([':oid' => $unpaidOrderId, ':bid' => $testBuyerId]);
$unpaidPayoutId = (int) $pdo->lastInsertId();

$payoutAttempt = mpesa_execute_single_payout($pdo, $unpaidPayoutId);
assert_asvs($payoutAttempt['ok'] === false, 'ASVS-05a: Payout on unpaid order is strictly rejected');
assert_asvs(str_contains($payoutAttempt['message'], 'not paid'), 'ASVS-05b: Clear rejection message returned for unpaid order payout');

// Clean up
$pdo->exec("DELETE FROM payouts WHERE id = {$unpaidPayoutId}");
$pdo->exec("DELETE FROM orders WHERE id = {$unpaidOrderId}");

// 6. ASVS V5: CSV / Formula Injection Sanitization
echo "\n6. CSV Formula Injection Defense (ASVS V5)\n";
$formulaCell = '=cmd|"/C calc"!A0';
$sanitizedCell = sanitize_csv_cell($formulaCell);
assert_asvs(str_starts_with($sanitizedCell, "'="), 'ASVS-06a: Leading = symbol safely escaped with single quote');

$plusCell = '+1+2';
assert_asvs(str_starts_with(sanitize_csv_cell($plusCell), "'+"), 'ASVS-06b: Leading + symbol safely escaped with single quote');

$atCell = '@SUM(A1:A10)';
assert_asvs(str_starts_with(sanitize_csv_cell($atCell), "'@"), 'ASVS-06c: Leading @ symbol safely escaped with single quote');

$normalCell = 'Kutus Fresh Tomatoes';
assert_asvs(sanitize_csv_cell($normalCell) === 'Kutus Fresh Tomatoes', 'ASVS-06d: Benign strings remain unmodified');

// 7. ASVS V13: Public API Rate Limiting
echo "\n7. Public Endpoint Rate Limiting (ASVS V13)\n";
$testIp = '192.0.2.' . mt_rand(10, 250);
$firstHit = RateLimiter::check('asvs_test_action', $testIp, 3, 60);
assert_asvs($firstHit['allowed'] === true, 'ASVS-07a: Initial request permitted under rate limit window');

RateLimiter::check('asvs_test_action', $testIp, 3, 60);
RateLimiter::check('asvs_test_action', $testIp, 3, 60);
$fourthHit = RateLimiter::check('asvs_test_action', $testIp, 3, 60);
assert_asvs($fourthHit['allowed'] === false, 'ASVS-07b: 4th request exceeds max 3 hits and is rejected');
assert_asvs($fourthHit['retry_after'] > 0, 'ASVS-07c: Positive retry_after window provided');

// 8. ASVS V7: Global Exception Sanitizer
echo "\n8. Global Exception Sanitization (ASVS V7)\n";
$configSource = file_get_contents(__DIR__ . '/../config/config.php');
assert_asvs(str_contains($configSource, 'set_exception_handler('), 'ASVS-08a: Custom global exception handler registered in config/config.php');
assert_asvs(str_contains($configSource, 'ERR-'), 'ASVS-08b: Sanitized error reference code generated without leaking internal paths');

// 9. ASVS V8: KDPA Personal Data Export Integrity
echo "\n9. KDPA Data Portability & Schema Integrity (ASVS V8)\n";
$exportHarness = __DIR__ . '/test_data_export_harness.php';
file_put_contents($exportHarness, '<?php
session_id("asvsexporttest");
session_start();
$_SESSION["user"] = ["id" => ' . $testBuyerId . ', "role" => "buyer", "email" => "testbuyer@sokohub.test", "full_name" => "ASVS Test Buyer"];
ob_start();
require __DIR__ . "/../pages/auth/data_export.php";
$raw = ob_get_clean();
echo $raw;
');

$exportCmd = 'C:\xampp\php\php.exe ' . escapeshellarg($exportHarness);
$exportOutput = shell_exec($exportCmd);
@unlink($exportHarness);

$exportJson = json_decode((string) $exportOutput, true);
assert_asvs(is_array($exportJson), 'ASVS-09a: KDPA data export executes without error and generates valid JSON');
assert_asvs(isset($exportJson['user_profile']['id']) && (int) $exportJson['user_profile']['id'] === $testBuyerId, 'ASVS-09b: Export payload contains valid user profile record');
assert_asvs(array_key_exists('last_seen_at', $exportJson['user_profile'] ?? []), 'ASVS-09c: User profile correctly matches schema without column not found errors');
assert_asvs(isset($exportJson['application']) && $exportJson['application'] === 'SokoHub Marketplace', 'ASVS-09d: Valid SokoHub application identifier in KDPA export');

echo "\n=========================================================\n";
echo "   OWASP ASVS Audit Suite: {$passed} PASSED, {$failed} FAILED\n";
echo "=========================================================\n";

if ($failed > 0) {
    exit(1);
}
