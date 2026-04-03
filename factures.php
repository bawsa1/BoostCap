<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/invoice_helpers.php';
$u = require_login();

$st = $pdo->prepare(
    'SELECT id, service_code, total_price, status, created_at
     FROM orders WHERE user_id = ? ORDER BY created_at DESC'
);
$st->execute([(int) $u['id']]);
$orders = $st->fetchAll();

$labels = [];
foreach (get_active_services($pdo) as $code => $s) {
    $labels[$code] = $s['label'];
}

$deposits = [];
try {
    $st2 = $pdo->prepare(
        'SELECT id, amount_fcfa, amount_invoice, invoice_currency, status, created_at, paid_at
         FROM crypto_deposits WHERE user_id = ? AND status = ? ORDER BY id DESC'
    );
    $st2->execute([(int) $u['id'], 'paid']);
    $deposits = $st2->fetchAll();
} catch (PDOException $e) {
    $deposits = [];
}

$omDeposits = [];
try {
    $st3 = $pdo->prepare(
        'SELECT id, amount_fcfa, om_order_id, status, created_at, paid_at
         FROM om_deposits WHERE user_id = ? AND status = ? ORDER BY id DESC'
    );
    $st3->execute([(int) $u['id'], 'paid']);
    $omDeposits = $st3->fetchAll();
} catch (PDOException $e) {
    $omDeposits = [];
}

$pageTitle = 'Mes factures';
require __DIR__ . '/includes/layout_header.php';
?>

<h1>Mes factures</h1>
<p class="price-hint">Consultez et imprimez vos factures (commandes et recharges payées).</p>

<div class="card">
    <h2>Factures — commandes</h2>
    <?php if (!$orders): ?>
        <p class="price-hint">Aucune commande pour le moment.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>N° facture</th>
                    <th>Date</th>
                    <th>Service</th>
                    <th>Montant</th>
                    <th>Statut</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $o): ?>
                    <?php $invNo = invoice_number_order($o); ?>
                    <tr>
                        <td><strong><?= e($invNo) ?></strong></td>
                        <td><?= e($o['created_at']) ?></td>
                        <td><?= e($labels[$o['service_code']] ?? $o['service_code']) ?></td>
                        <td><?= money_fmt((float) $o['total_price']) ?></td>
                        <td><span class="badge badge-<?= e($o['status']) ?>"><?= e($o['status']) ?></span></td>
                        <td class="no-wrap">
                            <a class="btn btn-primary" style="font-size:0.85rem;padding:0.4rem 0.75rem;" href="<?= e(base_path('facture.php?type=order&id=' . (int) $o['id'])) ?>">Voir / imprimer</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Factures — recharges crypto (payées)</h2>
    <?php if (!$deposits): ?>
        <p class="price-hint">Aucune recharge finalisée.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>N° facture</th>
                    <th>Date de paiement</th>
                    <th>Montant crédité</th>
                    <th>Détail paiement</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($deposits as $d): ?>
                    <?php $invNo = invoice_number_recharge($d); ?>
                    <tr>
                        <td><strong><?= e($invNo) ?></strong></td>
                        <td><?= e($d['paid_at'] ?? $d['created_at']) ?></td>
                        <td><?= money_fmt((float) $d['amount_fcfa']) ?></td>
                        <td><?= e($d['amount_invoice']) ?> <?= e($d['invoice_currency']) ?></td>
                        <td>
                            <a class="btn btn-primary" style="font-size:0.85rem;padding:0.4rem 0.75rem;" href="<?= e(base_path('facture.php?type=recharge&id=' . (int) $d['id'])) ?>">Voir / imprimer</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Factures — Orange Money (payées)</h2>
    <?php if (!$omDeposits): ?>
        <p class="price-hint">Aucune recharge Orange Money finalisée.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>N° facture</th>
                    <th>Date</th>
                    <th>Montant</th>
                    <th>Réf. Orange</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($omDeposits as $d): ?>
                    <?php $invNo = invoice_number_om($d); ?>
                    <tr>
                        <td><strong><?= e($invNo) ?></strong></td>
                        <td><?= e($d['paid_at'] ?? $d['created_at']) ?></td>
                        <td><?= money_fmt((float) $d['amount_fcfa']) ?></td>
                        <td><code style="font-size:0.75rem;"><?= e($d['om_order_id']) ?></code></td>
                        <td>
                            <a class="btn btn-primary" style="font-size:0.85rem;padding:0.4rem 0.75rem;" href="<?= e(base_path('facture.php?type=orange&id=' . (int) $d['id'])) ?>">Voir / imprimer</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
