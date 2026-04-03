<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/invoice_helpers.php';
$u = require_login();

$st = $pdo->prepare(
    'SELECT id, service_code, tiktok_url, quantity, total_price, status, created_at, external_order_id, provider_error
     FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 50'
);
$st->execute([(int) $u['id']]);
$orders = $st->fetchAll();

$st2 = $pdo->prepare(
    'SELECT amount, type, note, created_at FROM balance_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 20'
);
$st2->execute([(int) $u['id']]);
$tx = $st2->fetchAll();

$labels = [];
foreach (get_active_services($pdo) as $code => $s) {
    $labels[$code] = $s['label'];
}

$pageTitle = 'Mon espace';
require __DIR__ . '/includes/layout_header.php';

$s = flash('success');
$err = flash('error');
?>

<?php if ($s): ?><div class="alert alert-success"><?= e($s) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endif; ?>

<h1>Bonjour, <?= e($u['username']) ?></h1>
<p class="price-hint">Votre solde actuel : <strong><?= money_fmt((float) $u['balance']) ?></strong></p>
<p>
    <a class="btn btn-primary" href="<?= e(base_path('order.php')) ?>">Passer une commande</a>
    <a class="btn" href="<?= e(base_path('recharge.php')) ?>">Recharger</a>
</p>

<div class="card">
    <h2>Mes commandes récentes</h2>
    <?php if (!$orders): ?>
        <p class="price-hint">Aucune commande pour le moment.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Service</th>
                    <th>Lien</th>
                    <th>Qté</th>
                    <th>Total</th>
                    <th>Statut</th>
                    <th>Réf. panneau</th>
                    <th>Date</th>
                    <th>Facture</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <td><?= (int) $o['id'] ?></td>
                        <td><?= e($labels[$o['service_code']] ?? $o['service_code']) ?></td>
                        <td style="max-width:180px;overflow:hidden;text-overflow:ellipsis;">
                            <a href="<?= e($o['tiktok_url']) ?>" target="_blank" rel="noopener">Voir</a>
                        </td>
                        <td><?= (int) $o['quantity'] ?></td>
                        <td><?= money_fmt((float) $o['total_price']) ?></td>
                        <td>
                            <span class="badge badge-<?= e($o['status']) ?>"><?= e($o['status']) ?></span>
                            <?php if (!empty($o['provider_error']) && in_array($o['status'], ['cancelled', 'failed'], true)): ?>
                                <br><small class="price-hint" title="<?= e($o['provider_error']) ?>">Détail panneau</small>
                            <?php endif; ?>
                        </td>
                        <td><?= !empty($o['external_order_id']) ? e('#' . $o['external_order_id']) : '—' ?></td>
                        <td><?= e($o['created_at']) ?></td>
                        <td>
                            <a href="<?= e(base_path('facture.php?type=order&id=' . (int) $o['id'])) ?>"><?= e(invoice_number_order($o)) ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<p class="no-print"><a class="btn" href="<?= e(base_path('factures.php')) ?>">Toutes mes factures</a></p>

<div class="card">
    <h2>Mouvements de solde</h2>
    <?php if (!$tx): ?>
        <p class="price-hint">Aucun mouvement enregistré.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Montant</th>
                    <th>Type</th>
                    <th>Note</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($tx as $t): ?>
                    <tr>
                        <td><?= e($t['created_at']) ?></td>
                        <td><?= money_fmt((float) $t['amount']) ?></td>
                        <td><?= e($t['type']) ?></td>
                        <td><?= e($t['note'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
