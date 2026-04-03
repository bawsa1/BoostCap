<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$u = current_user();
$id = (int) ($_GET['d'] ?? 0);

if ($u && $id > 0) {
    $pdo->prepare(
        "UPDATE om_deposits SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status = 'pending' AND credited = 0"
    )->execute([$id, (int) $u['id']]);
}

unset($_SESSION['om_last_deposit_id']);
flash('error', 'Paiement Orange Money annulé.');
redirect($u ? 'recharge.php' : 'index.php');
