<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

$services = get_active_services($pdo);
$error = '';

if (!$services) {
    $pageTitle = 'Nouvelle commande';
    require __DIR__ . '/includes/layout_header.php';
    echo '<div class="alert alert-error">Aucun service n’est disponible pour le moment. Contactez l’administrateur.</div>';
    require __DIR__ . '/includes/layout_footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = (string) ($_POST['service_code'] ?? '');
    $url = trim((string) ($_POST['tiktok_url'] ?? ''));
    $qty = (int) ($_POST['quantity'] ?? 0);

    $svc = $services[$code] ?? null;
    if (!$svc) {
        $error = 'Service invalide.';
    } elseif ($url === '' || !preg_match('#^https?://#i', $url)) {
        $error = 'Indiquez une URL valide (commençant par http:// ou https://).';
    } elseif ($qty < (int) $svc['min_qty'] || $qty > (int) $svc['max_qty']) {
        $error = sprintf(
            'La quantité doit être entre %s et %s pour ce service.',
            $svc['min_qty'],
            $svc['max_qty']
        );
    } else {
        $unit = service_fcfa_per_single_unit($svc);
        $total = round($unit * $qty, 2);

        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT balance FROM users WHERE id = ? FOR UPDATE');
            $st->execute([(int) $u['id']]);
            $balRow = $st->fetch();
            if (!$balRow) {
                throw new RuntimeException('Utilisateur introuvable.');
            }
            $balance = (float) $balRow['balance'];
            if ($balance < $total) {
                $pdo->rollBack();
                $error = 'Solde insuffisant. Il vous faut ' . money_fmt($total) . ' (solde : ' . money_fmt($balance) . ').';
            } else {
                $pdo->prepare('UPDATE users SET balance = balance - ? WHERE id = ?')->execute([$total, (int) $u['id']]);
                $pdo->prepare(
                    'INSERT INTO orders (user_id, service_code, tiktok_url, quantity, unit_price, total_price, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([(int) $u['id'], $code, $url, $qty, $unit, $total, 'pending']);
                $oid = (int) $pdo->lastInsertId();
                $pdo->prepare(
                    'INSERT INTO balance_transactions (user_id, amount, type, reference_order_id, note)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([(int) $u['id'], -$total, 'order', $oid, 'Commande #' . $oid]);
                $pdo->commit();

                require_once __DIR__ . '/includes/smm_provider.php';
                try {
                    $out = smm_process_order_after_payment(
                        $pdo,
                        $oid,
                        (int) $u['id'],
                        $code,
                        $url,
                        $qty,
                        $total
                    );
                } catch (PDOException $e) {
                    $out = [
                        'flash' => 'success',
                        'message' => 'Commande n° ' . $oid . ' enregistrée. Importez sql/migration_smm_api.sql dans phpMyAdmin pour activer l’envoi automatique vers votre panneau.',
                    ];
                }

                require_once __DIR__ . '/includes/notify.php';
                notify_new_order(
                    $oid,
                    (string) $u['username'],
                    (string) ($svc['label'] ?? $code),
                    $qty,
                    $total,
                    $url
                );

                if ($out['flash'] === 'error') {
                    flash('error', $out['message']);
                } else {
                    flash('success', $out['message']);
                }
                redirect('dashboard.php');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($error === '') {
                $error = 'Erreur technique. Réessayez.';
            }
        }
    }
}

$pageTitle = 'Nouvelle commande';
require __DIR__ . '/includes/layout_header.php';

// Rafraîchir solde affiché dans le header
$u = current_user() ?? $u;
?>

<?php if ($error): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="card" style="max-width: 520px;">
    <h1>Nouvelle commande</h1>
    <form method="post" action="" id="order-form">
        <div class="form-group">
            <label for="service_code">Type de boost</label>
            <select name="service_code" id="service_code" required>
                <?php foreach ($services as $code => $s): ?>
                    <option value="<?= e($code) ?>"
                            data-per-1000="<?= e((string) $s['price_per_1000']) ?>"
                            data-min="<?= (int) $s['min_qty'] ?>"
                            data-max="<?= (int) $s['max_qty'] ?>"
                        <?= (($_POST['service_code'] ?? '') === $code) ? ' selected' : '' ?>>
                        <?= e($s['label']) ?> — <?= money_fmt((float) $s['price_per_1000']) ?> / 1000
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="tiktok_url">Lien TikTok (vidéo ou profil selon votre process)</label>
            <input type="url" name="tiktok_url" id="tiktok_url" required
                   placeholder="https://www.tiktok.com/@..."
                   value="<?= e($_POST['tiktok_url'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="quantity">Quantité</label>
            <input type="number" name="quantity" id="quantity" required min="1"
                   value="<?= e((string) ($_POST['quantity'] ?? '')) ?>">
            <p class="price-hint" id="qty-hint"></p>
        </div>
        <p><strong>Total estimé :</strong> <span id="total-display">—</span></p>
        <p class="price-hint">Solde disponible : <?= money_fmt((float) $u['balance']) ?></p>
        <button type="submit" class="btn btn-primary">Confirmer et payer</button>
    </form>
</div>

<script>
(function () {
  var form = document.getElementById('order-form');
  if (!form) return;
  var sel = document.getElementById('service_code');
  var qty = document.getElementById('quantity');
  var hint = document.getElementById('qty-hint');
  var totalEl = document.getElementById('total-display');

  function fmt(n) {
    return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' FCFA';
  }

  function update() {
    var opt = sel.options[sel.selectedIndex];
    var per1000 = parseFloat(opt.getAttribute('data-per-1000') || '0');
    var min = parseInt(opt.getAttribute('data-min') || '1', 10);
    var max = parseInt(opt.getAttribute('data-max') || '999999', 10);
    qty.min = min;
    qty.max = max;
    hint.textContent = 'Min : ' + min + ' — Max : ' + max;
    var q = parseInt(qty.value, 10) || 0;
    if (q < min) q = min;
    if (q > max) q = max;
    totalEl.textContent = fmt(per1000 * q / 1000);
  }
  sel.addEventListener('change', update);
  qty.addEventListener('input', update);
  update();
})();
</script>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
