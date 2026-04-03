<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/orange_money.php';

$u = require_login();

$id = (int) ($_GET['d'] ?? 0);
if ($id <= 0) {
    $id = (int) ($_SESSION['om_last_deposit_id'] ?? 0);
}
unset($_SESSION['om_last_deposit_id']);

if ($id <= 0) {
    flash('error', 'Session de paiement introuvable.');
    redirect('recharge_orange.php');
}

$st = $pdo->prepare('SELECT * FROM om_deposits WHERE id = ? AND user_id = ?');
$st->execute([$id, (int) $u['id']]);
$row = $st->fetch();
if (!$row) {
    flash('error', 'Paiement introuvable.');
    redirect('recharge_orange.php');
}

if ((int) $row['credited'] === 1) {
    flash('success', 'Votre recharge Orange Money est déjà enregistrée.');
    redirect('dashboard.php');
}

$payTok = (string) ($row['pay_token'] ?? '');
if ($payTok === '') {
    flash('error', 'Paiement non initialisé correctement.');
    redirect('recharge_orange.php');
}

$chk = om_check_transaction_status(
    (string) $row['om_order_id'],
    (int) $row['amount_api'],
    $payTok
);

if ($chk['ok'] && isset($chk['status'])) {
    om_credit_if_success($pdo, $id, $chk['status'], null);
    $st2 = $pdo->prepare('SELECT credited FROM om_deposits WHERE id = ?');
    $st2->execute([$id]);
    $row2 = $st2->fetch();
    if ($row2 && (int) $row2['credited'] === 1) {
        flash('success', 'Recharge Orange Money réussie. Votre solde est à jour.');
        redirect('dashboard.php');
    }
}

flash('success', 'Si le paiement est validé, votre solde sera mis à jour dans quelques instants (notification Orange).');
redirect('dashboard.php');
