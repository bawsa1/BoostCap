<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/orange_money.php';

$u = require_login();
$c = om_config();
$configured = om_is_configured();
$publicBase = om_public_base();
$httpsOk = $configured && str_starts_with($publicBase, 'https://') && !str_contains($publicBase, 'votredomaine');

$error = '';

if ($configured && $httpsOk && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['amount_fcfa'])) {
    $fcfa = (float) str_replace(',', '.', (string) $_POST['amount_fcfa']);
    $min = (float) $c['min_fcfa'];
    $max = (float) $c['max_fcfa'];
    $amountInt = (int) round($fcfa);

    if ($amountInt < (int) $min || $amountInt > (int) $max) {
        $error = sprintf('Montant entre %s et %s FCFA.', money_fmt($min), money_fmt($max));
    } elseif ($amountInt < 1) {
        $error = 'Montant invalide.';
    } else {
        $orderId = sprintf('bmom-%d-%s', (int) $u['id'], bin2hex(random_bytes(10)));

        try {
            $pdo->prepare(
                'INSERT INTO om_deposits (user_id, om_order_id, amount_fcfa, amount_api, status)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([
                (int) $u['id'],
                $orderId,
                $fcfa,
                $amountInt,
                'pending',
            ]);
            $dbId = (int) $pdo->lastInsertId();
        } catch (PDOException $e) {
            $error = 'Base : importez sql/migration_orange_money.sql ou réessayez.';
            $dbId = 0;
        }

        if ($error === '' && $dbId > 0) {
            $ret = $publicBase . '/return_orange.php?d=' . $dbId;
            $can = $publicBase . '/cancel_orange.php?d=' . $dbId;
            $notif = $publicBase . '/webhook_orange_money.php';

            $api = om_create_webpayment($orderId, $amountInt, $ret, $can, $notif);
            if (!$api['ok']) {
                $pdo->prepare('DELETE FROM om_deposits WHERE id = ?')->execute([$dbId]);
                $error = $api['error'] ?? 'Erreur Orange Money';
            } else {
                $payTok = (string) ($api['pay_token'] ?? '');
                $notTok = (string) ($api['notif_token'] ?? '');
                if ($payTok === '') {
                    $pdo->prepare('DELETE FROM om_deposits WHERE id = ?')->execute([$dbId]);
                    $error = 'Réponse Orange sans pay_token.';
                } else {
                    $pdo->prepare(
                        'UPDATE om_deposits SET pay_token = ?, notif_token = ? WHERE id = ?'
                    )->execute([$payTok, $notTok !== '' ? $notTok : null, $dbId]);
                    $_SESSION['om_last_deposit_id'] = $dbId;
                    header('Location: ' . $api['payment_url'], true, 302);
                    exit;
                }
            }
        }
    }
}

$pageTitle = 'Orange Money';
require __DIR__ . '/includes/layout_header.php';
$u = current_user() ?? $u;
?>

<?php if ($error): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="card recharge-card" style="border-color: rgba(255, 121, 0, 0.2);">
    <h1>Recharger avec Orange Money</h1>
    <p class="price-hint">
        Paiement via <strong>Orange Money Web Payment</strong> : le montant est crédité sur votre compte <?= e(app_config()['app']['name'] ?? 'BoostCaps') ?> après validation (code OTP sur votre téléphone Orange).
        L’argent est encaissé sur le <strong>compte marchand Orange</strong> associé à la clé <code>merchant_key</code> — pas comme un transfert manuel vers un numéro perso.
    </p>

    <?php if (!$configured): ?>
        <div class="alert alert-warn">
            <strong>Configuration.</strong> Dans <code>config/config.php</code> → <code>orange_money</code> : activez le module et renseignez
            <code>client_id</code>, <code>client_secret</code>, <code>merchant_key</code> (fournis par Orange après souscription marchand).
        </div>
    <?php elseif (!$httpsOk): ?>
        <div class="alert alert-warn">
            <strong>HTTPS requis.</strong> Définissez <code>orange_money.public_base_url</code> en <code>https://...</code> (tunnel ngrok si besoin).
            <br><small>Webhook : <code><?= e($publicBase) ?>/webhook_orange_money.php</code></small>
        </div>
    <?php else: ?>
        <div class="alert alert-warn" style="margin-bottom:1rem;">
            Vous devez être <strong>client Orange Money</strong> : sur votre mobile, générez le mot de passe à usage unique (OTP) demandé sur la page Orange, puis saisissez-le pour payer.
        </div>
        <form method="post" action="">
            <div class="form-group">
                <label for="amount_fcfa">Montant (FCFA)</label>
                <input type="number" name="amount_fcfa" id="amount_fcfa" required
                       min="<?= (int) $c['min_fcfa'] ?>" max="<?= (int) $c['max_fcfa'] ?>"
                       step="100"
                       value="<?= e($_POST['amount_fcfa'] ?? '2000') ?>">
            </div>
            <button type="submit" class="btn btn-primary">Continuer vers Orange Money</button>
        </form>
    <?php endif; ?>
</div>

<p class="price-hint"><a href="<?= e(base_path('recharge.php')) ?>">← Autres moyens de recharge</a></p>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
