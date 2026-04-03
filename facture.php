<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/invoice_helpers.php';

$u = require_login();
$type = (string) ($_GET['type'] ?? 'order');
$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    flash('error', 'Facture introuvable.');
    redirect('factures.php');
}

$isAdmin = ($u['role'] ?? '') === 'admin';
$seller = invoice_seller();

if ($type === 'recharge') {
    $st = $pdo->prepare(
        'SELECT d.*, usr.username, usr.email
         FROM crypto_deposits d
         JOIN users usr ON usr.id = d.user_id
         WHERE d.id = ?'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row || (int) $row['user_id'] !== (int) $u['id'] && !$isAdmin) {
        flash('error', 'Facture introuvable.');
        redirect('factures.php');
    }
    if (($row['status'] ?? '') !== 'paid') {
        flash('error', 'Cette recharge n’est pas encore payée.');
        redirect('factures.php');
    }
    $invoiceNo = invoice_number_recharge($row);
    $invoiceDate = (string) ($row['paid_at'] ?? $row['created_at']);
    $clientName = (string) $row['username'];
    $clientEmail = (string) $row['email'];
    $lines = [[
        'desc' => 'Recharge de compte (paiement cryptomonnaie — Cryptomus)',
        'qty' => 1,
        'unit' => (float) $row['amount_fcfa'],
        'total' => (float) $row['amount_fcfa'],
    ]];
    $subtotal = (float) $row['amount_fcfa'];
    $detailPay = $row['amount_invoice'] . ' ' . $row['invoice_currency'];
    $pageTitle = 'Facture ' . $invoiceNo;
} elseif ($type === 'orange') {
    $st = $pdo->prepare(
        'SELECT d.*, usr.username, usr.email
         FROM om_deposits d
         JOIN users usr ON usr.id = d.user_id
         WHERE d.id = ?'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row || (int) $row['user_id'] !== (int) $u['id'] && !$isAdmin) {
        flash('error', 'Facture introuvable.');
        redirect('factures.php');
    }
    if (($row['status'] ?? '') !== 'paid') {
        flash('error', 'Cette recharge n’est pas encore payée.');
        redirect('factures.php');
    }
    $invoiceNo = invoice_number_om($row);
    $invoiceDate = (string) ($row['paid_at'] ?? $row['created_at']);
    $clientName = (string) $row['username'];
    $clientEmail = (string) $row['email'];
    $lines = [[
        'desc' => 'Recharge de compte (Orange Money — Web Payment)',
        'qty' => 1,
        'unit' => (float) $row['amount_fcfa'],
        'total' => (float) $row['amount_fcfa'],
    ]];
    $subtotal = (float) $row['amount_fcfa'];
    $detailPay = 'Réf. Orange : ' . $row['om_order_id'];
    $pageTitle = 'Facture ' . $invoiceNo;
} elseif ($type === 'order') {
    $st = $pdo->prepare(
        'SELECT o.*, usr.username, usr.email
         FROM orders o
         JOIN users usr ON usr.id = o.user_id
         WHERE o.id = ?'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row || (int) $row['user_id'] !== (int) $u['id'] && !$isAdmin) {
        flash('error', 'Facture introuvable.');
        redirect('factures.php');
    }
    $labels = [];
    foreach (get_active_services($pdo) as $code => $s) {
        $labels[$code] = $s['label'];
    }
    $svcLabel = $labels[$row['service_code']] ?? $row['service_code'];
    $invoiceNo = invoice_number_order($row);
    $invoiceDate = (string) $row['created_at'];
    $clientName = (string) $row['username'];
    $clientEmail = (string) $row['email'];
    $unit = (float) $row['unit_price'];
    $qty = (int) $row['quantity'];
    $total = (float) $row['total_price'];
    $lines = [[
        'desc' => 'Prestation « ' . $svcLabel . ' » (TikTok)',
        'qty' => $qty,
        'unit' => $unit,
        'total' => $total,
    ]];
    $subtotal = $total;
    $detailPay = 'Réf. commande site : #' . $row['id'];
    if (!empty($row['external_order_id'])) {
        $detailPay .= ' — Fournisseur : #' . $row['external_order_id'];
    }
    $orderStatus = (string) $row['status'];
    $pageTitle = 'Facture ' . $invoiceNo;
} else {
    flash('error', 'Type de facture invalide.');
    redirect('factures.php');
}

$invoicePage = true;
$extraCss = 'assets/css/invoice.css';
require __DIR__ . '/includes/layout_header.php';
?>

<div class="invoice-toolbar no-print">
    <a href="<?= e(base_path('factures.php')) ?>">← Mes factures</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Imprimer ou enregistrer en PDF</button>
</div>

<div class="invoice-sheet card">
    <div class="invoice-head">
        <div>
            <p class="invoice-brand"><?= e($seller['seller_name'] ?? app_config()['app']['name']) ?></p>
            <ul class="invoice-seller-lines">
                <?php if (!empty($seller['seller_address'])): ?>
                    <li><?= nl2br(e($seller['seller_address'])) ?></li>
                <?php endif; ?>
                <?php if (!empty($seller['seller_email'])): ?>
                    <li><?= e($seller['seller_email']) ?></li>
                <?php endif; ?>
                <?php if (!empty($seller['seller_phone'])): ?>
                    <li><?= e($seller['seller_phone']) ?></li>
                <?php endif; ?>
                <?php if (!empty($seller['seller_nif'])): ?>
                    <li>NIF / N° fiscal : <?= e($seller['seller_nif']) ?></li>
                <?php endif; ?>
            </ul>
        </div>
        <div class="invoice-meta">
            <h2>FACTURE</h2>
            <div class="inv-num"><?= e($invoiceNo) ?></div>
            <div class="inv-date">Date : <?= e($invoiceDate) ?></div>
        </div>
    </div>

    <div class="invoice-parties">
        <div class="invoice-box">
            <h3>Client</h3>
            <p><strong><?= e($clientName) ?></strong></p>
            <p><?= e($clientEmail) ?></p>
        </div>
        <div class="invoice-box">
            <h3>Informations</h3>
            <p><?= e($detailPay) ?></p>
            <?php if ($type === 'order' && isset($orderStatus)): ?>
                <p class="price-hint" style="margin-top:0.5rem;">Statut commande : <?= e($orderStatus) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($type === 'order'): ?>
        <p class="price-hint" style="margin-bottom:1rem;">Lien concerné : <a href="<?= e($row['tiktok_url']) ?>" target="_blank" rel="noopener"><?= e($row['tiktok_url']) ?></a></p>
    <?php endif; ?>

    <div class="invoice-table-wrap">
        <table class="invoice-table">
            <thead>
            <tr>
                <th>Description</th>
                <th class="num">Qté</th>
                <th class="num">Prix unitaire</th>
                <th class="num">Montant</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($lines as $ln): ?>
                <tr>
                    <td><?= e($ln['desc']) ?></td>
                    <td class="num"><?= (int) $ln['qty'] ?></td>
                    <td class="num"><?= money_fmt((float) $ln['unit']) ?></td>
                    <td class="num"><?= money_fmt((float) $ln['total']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="invoice-totals">
        <div class="invoice-totals-inner">
            <div class="invoice-totals-row total">
                <span>Total TTC</span>
                <span><?= money_fmt($subtotal) ?></span>
            </div>
        </div>
    </div>

    <?php if (!empty($seller['footer_legal'])): ?>
        <p class="invoice-footer-legal"><?= nl2br(e($seller['footer_legal'])) ?></p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
