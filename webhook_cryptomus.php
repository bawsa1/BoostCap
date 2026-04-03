<?php
declare(strict_types=1);

/**
 * Webhook Cryptomus — doit être accessible en HTTPS publiquement.
 * URL à déclarer : {public_base_url}/webhook_cryptomus.php
 */
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/cryptomus.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'method']);
    exit;
}

if (!cryptomus_is_configured()) {
    http_response_code(503);
    echo json_encode(['error' => 'not_configured']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid_json']);
    exit;
}

if (!cryptomus_verify_webhook_signature($data)) {
    http_response_code(403);
    echo json_encode(['error' => 'bad_sign']);
    exit;
}

$orderId = (string) ($data['order_id'] ?? '');
$status = (string) ($data['status'] ?? '');

if ($orderId === '' || !in_array($status, ['paid', 'paid_over'], true)) {
    http_response_code(200);
    echo json_encode(['ok' => true, 'ignored' => true]);
    exit;
}

global $pdo;

try {
    $pdo->beginTransaction();
    $st = $pdo->prepare(
        'SELECT id, user_id, amount_fcfa, credited FROM crypto_deposits WHERE cryptomus_order_id = ? FOR UPDATE'
    );
    $st->execute([$orderId]);
    $row = $st->fetch();
    if (!$row) {
        $pdo->rollBack();
        http_response_code(200);
        echo json_encode(['ok' => true, 'unknown_order' => true]);
        exit;
    }
    if ((int) $row['credited'] === 1) {
        $pdo->commit();
        http_response_code(200);
        echo json_encode(['ok' => true, 'already_credited' => true]);
        exit;
    }

    $amountFcfa = (float) $row['amount_fcfa'];
    $uid = (int) $row['user_id'];

    $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')->execute([$amountFcfa, $uid]);
    $pdo->prepare(
        'INSERT INTO balance_transactions (user_id, amount, type, note) VALUES (?, ?, ?, ?)'
    )->execute([$uid, $amountFcfa, 'crypto_deposit', 'Recharge Cryptomus #' . $row['id']]);
    $pdo->prepare(
        'UPDATE crypto_deposits SET status = ?, credited = 1, paid_at = NOW(), cryptomus_uuid = COALESCE(?, cryptomus_uuid) WHERE id = ?'
    )->execute(['paid', $data['uuid'] ?? null, (int) $row['id']]);

    $pdo->commit();

    require_once __DIR__ . '/includes/notify.php';
    $stName = $pdo->prepare('SELECT username FROM users WHERE id = ?');
    $stName->execute([$uid]);
    $uname = (string) ($stName->fetchColumn() ?: '?');
    notify_crypto_recharge($uname, $amountFcfa, (int) $row['id']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'server']);
    exit;
}

http_response_code(200);
echo json_encode(['ok' => true]);
