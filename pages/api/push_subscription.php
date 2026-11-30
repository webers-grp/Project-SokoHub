<?php
/**
 * SokoHub Web Push Subscription Controller Endpoint
 * Manages registration and removal of client browser push endpoints.
 */

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/../../includes/push.php';

init_session();
header('Content-Type: application/json; charset=utf-8');

// Handle GET / HEAD: retrieve public key and status
if ($_SERVER['REQUEST_METHOD'] === 'GET' || $_SERVER['REQUEST_METHOD'] === 'HEAD') {
    echo json_encode([
        'ok'         => true,
        'enabled'    => PushNotification::isEnabled(),
        'public_key' => PushNotification::getPublicKey(),
    ]);
    exit;
}

// Handle POST: subscribe or unsubscribe
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = current_user();
    if (!$user) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Authentication required to register push notifications.']);
        exit;
    }

    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: $_POST;

    $action = trim((string) ($data['action'] ?? 'subscribe'));
    $userId = (int) $user['id'];

    if ($action === 'unsubscribe') {
        PushNotification::removeSubscription($userId);
        echo json_encode(['ok' => true, 'message' => 'Push subscription removed successfully.']);
        exit;
    }

    $subscription = $data['subscription'] ?? $data;
    if (empty($subscription['endpoint'])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid push subscription payload. Missing endpoint.']);
        exit;
    }

    $saved = PushNotification::saveSubscription($userId, $subscription);
    if ($saved) {
        echo json_encode(['ok' => true, 'message' => 'Push subscription registered successfully.']);
    } else {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Failed to save push subscription.']);
    }
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
