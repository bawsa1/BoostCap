<?php
declare(strict_types=1);

/**
 * Notification serveur à serveur Orange Money Web Payment (POST).
 * Déclarée comme notif_url lors de la création du paiement.
 */
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/orange_money.php';

header('Content-Type: text/plain; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'METHOD';
    exit;
}

if (!om_is_configured()) {
    http_response_code(503);
    exit;
}

$raw = file_get_contents('php://input');
$data = [];
$ct = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($ct, 'application/json') !== false) {
    $j = json_decode($raw, true);
    $data = is_array($j) ? $j : [];
}
if (!$data) {
    $data = $_POST;
}

$status = (string) ($data['status'] ?? '');
$notif = trim((string) ($data['notif_token'] ?? ''));
$orderId = trim((string) ($data['order_id'] ?? ''));

global $pdo;

$depId = 0;
if ($notif !== '') {
    $st = $pdo->prepare('SELECT id FROM om_deposits WHERE notif_token = ? LIMIT 1');
    $st->execute([$notif]);
    $depId = (int) $st->fetchColumn();
}
if ($depId <= 0 && $orderId !== '') {
    $st = $pdo->prepare('SELECT id FROM om_deposits WHERE om_order_id = ? LIMIT 1');
    $st->execute([$orderId]);
    $depId = (int) $st->fetchColumn();
}

if ($depId > 0 && $status !== '') {
    om_credit_if_success($pdo, $depId, $status, $raw);
}

http_response_code(200);
echo 'OK';
