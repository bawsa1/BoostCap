<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/cryptomus.php';

$u = require_login();

if (isset($_GET['crypto']) && $_GET['crypto'] === 'success') {
    flash('success', 'Paiement reçu. Votre solde sera mis à jour après confirmation Cryptomus (quelques instants).');
    redirect('dashboard.php');
}

$c = cryptomus_config();
$configured = cryptomus_is_configured();
$publicBase = cryptomus_public_base();
$webhookOk = $configured && str_starts_with($publicBase, 'https://') && !str_contains($publicBase, 'votredomaine');

$error = '';

if ($configured && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['amount_fcfa'])) {
    $fcfa = (float) str_replace(',', '.', (string) $_POST['amount_fcfa']);
    $min = (float) $c['min_fcfa'];
    $max = (float) $c['max_fcfa'];
    $rate = (float) $c['fcfa_per_unit'];
    $currency = strtoupper(trim((string) $c['invoice_currency']));

    if ($rate <= 0) {
        $error = 'Configuration fcfa_per_unit invalide.';
    } elseif ($fcfa < $min || $fcfa > $max) {
        $error = sprintf('Montant entre %s et %s FCFA.', money_fmt($min), money_fmt($max));
    } elseif (!in_array($currency, ['USD', 'USDT', 'EUR'], true)) {
        $error = 'Devise de facturation non supportée (USD, USDT ou EUR).';
    } else {
        $invoiceAmount = round($fcfa / $rate, 2);
        if ($invoiceAmount < 0.01) {
            $error = 'Montant trop faible après conversion.';
        } else {
            $orderId = sprintf('bc-%d-%s', (int) $u['id'], bin2hex(random_bytes(8)));

            try {
                $pdo->prepare(
                    'INSERT INTO crypto_deposits (user_id, cryptomus_order_id, amount_fcfa, amount_invoice, invoice_currency, status)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([
                    (int) $u['id'],
                    $orderId,
                    $fcfa,
                    (string) $invoiceAmount,
                    $currency,
                    'pending',
                ]);
            } catch (PDOException $e) {
                $error = 'Base de données : exécutez le script sql/migration_cryptomus.sql dans phpMyAdmin, ou réessayez.';
            }

            if ($error === '') {
                $lifetime = (int) $c['invoice_lifetime_seconds'];
                if ($lifetime < 300) {
                    $lifetime = 3600;
                }
                if ($lifetime > 43200) {
                    $lifetime = 43200;
                }

                $cb = $publicBase . '/webhook_cryptomus.php';
                $payload = [
                    'amount' => number_format($invoiceAmount, 2, '.', ''),
                    'currency' => $currency,
                    'order_id' => $orderId,
                    'url_return' => $publicBase . '/recharge.php',
                    'url_success' => $publicBase . '/recharge.php?crypto=success',
                    'url_callback' => $cb,
                    'lifetime' => $lifetime,
                    'additional_data' => 'uid:' . (int) $u['id'],
                ];

                $api = cryptomus_api_post('/v1/payment', $payload);
                if (!$api['ok']) {
                    $pdo->prepare('DELETE FROM crypto_deposits WHERE cryptomus_order_id = ?')->execute([$orderId]);
                    $error = $api['error'] ?? 'Erreur Cryptomus';
                } else {
                    $result = $api['result'];
                    $url = $result['url'] ?? '';
                    $uuid = $result['uuid'] ?? null;
                    if ($url === '') {
                        $pdo->prepare('DELETE FROM crypto_deposits WHERE cryptomus_order_id = ?')->execute([$orderId]);
                        $error = 'Réponse Cryptomus sans URL de paiement.';
                    } else {
                        if ($uuid) {
                            $pdo->prepare('UPDATE crypto_deposits SET cryptomus_uuid = ? WHERE cryptomus_order_id = ?')
                                ->execute([(string) $uuid, $orderId]);
                        }
                        header('Location: ' . $url, true, 302);
                        exit;
                    }
                }
            }
        }
    }
}

$pageTitle = 'Recharger';
require __DIR__ . '/includes/layout_header.php';
$u = current_user() ?? $u;
?>

<?php if ($error): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="card" style="border-left: 4px solid #ff7900; margin-bottom: 1.5rem;">
    <h2 style="margin-top:0;">Orange Money</h2>
    <p class="price-hint" style="font-weight: 600; font-size: 1.05rem; letter-spacing: 0.04em; color: var(--text-muted, #555);">SERA BIENTOT DISPONIBLE</p>
</div>

<div class="card recharge-card">
    <h1>Recharger en crypto</h1>
    <p class="price-hint">
        Paiement sécurisé via <strong>Cryptomus</strong> (BTC, ETH, USDT, etc.). Le montant en <?= e(strtoupper((string) $c['invoice_currency'])) ?> est calculé automatiquement selon votre taux FCFA.
    </p>

    <?php if (!$configured): ?>
        <div class="alert alert-warn">
            <strong>Configuration requise.</strong> Ouvrez <code>config/config.php</code> et renseignez
            <code>cryptomus.merchant_uuid</code> et <code>cryptomus.payment_key</code> (clés du tableau marchand Cryptomus).
        </div>
    <?php elseif (!$webhookOk): ?>
        <div class="alert alert-warn">
            <strong>URL publique HTTPS.</strong> Définissez <code>cryptomus.public_base_url</code> vers l’adresse réelle du site
            (ex. <code>https://monsite.com</code> ou avec sous-dossier <code>https://monsite.com/BoostCaps</code>). En local, utilisez un tunnel (ngrok, Cloudflare Tunnel) pour que Cryptomus puisse appeler le webhook.
            <br><small>Webhook : <code><?= e($publicBase) ?>/webhook_cryptomus.php</code></small>
        </div>
    <?php else: ?>
        <form method="post" action="" class="recharge-form">
            <div class="form-group">
                <label for="amount_fcfa">Montant à créditer (FCFA)</label>
                <input type="number" step="100" name="amount_fcfa" id="amount_fcfa" required
                       min="<?= (int) $c['min_fcfa'] ?>" max="<?= (int) $c['max_fcfa'] ?>"
                       value="<?= e($_POST['amount_fcfa'] ?? '5000') ?>">
                <p class="price-hint">
                    Taux : <?= money_fmt((float) $c['fcfa_per_unit']) ?> pour 1 <?= e(strtoupper((string) $c['invoice_currency'])) ?> —
                    équivalent : <strong id="eq-invoice">—</strong>
                </p>
            </div>
            <button type="submit" class="btn btn-primary btn-glow">Payer avec Cryptomus</button>
        </form>
        <script>
        (function () {
          var inp = document.getElementById('amount_fcfa');
          var out = document.getElementById('eq-invoice');
          var rate = <?= json_encode((float) $c['fcfa_per_unit'], JSON_THROW_ON_ERROR) ?>;
          var cur = <?= json_encode(strtoupper((string) $c['invoice_currency']), JSON_THROW_ON_ERROR) ?>;
          function upd() {
            var v = parseFloat(inp.value, 10) || 0;
            var inv = (v / rate).toFixed(2);
            out.textContent = inv + ' ' + cur;
          }
          inp.addEventListener('input', upd);
          upd();
        })();
        </script>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Mes dernières recharges</h2>
    <?php
    $rows = [];
    try {
        $st = $pdo->prepare(
            'SELECT amount_fcfa, amount_invoice, invoice_currency, status, created_at, paid_at
             FROM crypto_deposits WHERE user_id = ? ORDER BY id DESC LIMIT 15'
        );
        $st->execute([(int) $u['id']]);
        $rows = $st->fetchAll();
    } catch (PDOException $e) {
        $rows = [];
    }
    ?>
    <?php if (!$rows): ?>
        <p class="price-hint">Aucune tentative enregistrée.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                <tr>
                    <th>FCFA</th>
                    <th>Facture</th>
                    <th>Statut</th>
                    <th>Créée</th>
                    <th>Payée</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= money_fmt((float) $r['amount_fcfa']) ?></td>
                        <td><?= e($r['amount_invoice']) ?> <?= e($r['invoice_currency']) ?></td>
                        <?php
                        $bst = match ($r['status']) {
                            'paid' => 'paid',
                            'pending' => 'pending',
                            'expired' => 'expired',
                            'failed' => 'failed',
                            default => 'cancelled',
                        };
                        ?>
                        <td><span class="badge badge-<?= e($bst) ?>"><?= e($r['status']) ?></span></td>
                        <td><?= e($r['created_at']) ?></td>
                        <td><?= e($r['paid_at'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
