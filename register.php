<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$cfg = app_config();
$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $whatsappRaw = trim((string) ($_POST['whatsapp'] ?? ''));
    $whatsapp = preg_replace('/\D+/', '', $whatsappRaw);
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password_confirm'] ?? '');

    if (strlen($username) < 3 || strlen($username) > 50) {
        $error = 'Le nom d’utilisateur doit faire entre 3 et 50 caractères.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'E-mail invalide.';
    } elseif (strlen($whatsapp) < 8 || strlen($whatsapp) > 20) {
        $error = 'Numéro WhatsApp invalide : indiquez l’indicatif pays et le numéro (8 à 20 chiffres), sans espaces obligatoires.';
    } elseif (strlen($password) < 6) {
        $error = 'Le mot de passe doit contenir au moins 6 caractères.';
    } elseif ($password !== $password2) {
        $error = 'Les mots de passe ne correspondent pas.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $bonus = (float) ($cfg['app']['signup_bonus'] ?? 0);

        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare(
                'INSERT INTO users (username, email, whatsapp, password_hash, balance) VALUES (?, ?, ?, ?, ?)'
            );
            $st->execute([$username, $email, $whatsapp, $hash, $bonus]);
            $uid = (int) $pdo->lastInsertId();

            if ($bonus > 0) {
                $pdo->prepare(
                    'INSERT INTO balance_transactions (user_id, amount, type, note) VALUES (?, ?, ?, ?)'
                )->execute([$uid, $bonus, 'signup_bonus', 'Bonus d’inscription']);
            }
            $pdo->commit();
            login_user($uid);
            flash('success', 'Compte créé avec succès.');
            redirect('dashboard.php');
        } catch (PDOException $e) {
            $pdo->rollBack();
            if ((int) $e->errorInfo[1] === 1062) {
                $error = 'Ce nom d’utilisateur ou cet e-mail est déjà utilisé.';
            } elseif (str_contains((string) $e->getMessage(), 'whatsapp') || (int) ($e->errorInfo[1] ?? 0) === 1054) {
                $error = 'Base à jour requise : importez sql/migration_user_whatsapp.sql dans phpMyAdmin.';
            } else {
                $error = 'Erreur lors de l’inscription. Réessayez.';
            }
        }
    }
}

$pageTitle = 'Inscription';
require __DIR__ . '/includes/layout_header.php';
?>

<?php if ($error): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="card" style="max-width: 420px;">
    <h1>Inscription</h1>
    <?php if (($cfg['app']['signup_bonus'] ?? 0) > 0): ?>
        <p class="price-hint">Bonus de bienvenue : <strong><?= money_fmt((float) $cfg['app']['signup_bonus']) ?></strong></p>
    <?php endif; ?>
    <form method="post" action="">
        <div class="form-group">
            <label for="username">Nom d’utilisateur</label>
            <input type="text" id="username" name="username" required minlength="3" maxlength="50"
                   value="<?= e($_POST['username'] ?? '') ?>" autocomplete="username">
        </div>
        <div class="form-group">
            <label for="email">E-mail</label>
            <input type="email" id="email" name="email" required
                   value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email">
        </div>
        <div class="form-group">
            <label for="whatsapp">Numéro WhatsApp</label>
            <input type="tel" id="whatsapp" name="whatsapp" required inputmode="numeric" autocomplete="tel"
                   placeholder="ex. 22370123456"
                   value="<?= e($_POST['whatsapp'] ?? '') ?>"
                   minlength="8" maxlength="24">
            <p class="price-hint">Indicatif pays + numéro, chiffres uniquement (ex. 223 pour le Mali).</p>
        </div>
        <div class="form-group">
            <label for="password">Mot de passe</label>
            <input type="password" id="password" name="password" required minlength="6" autocomplete="new-password">
        </div>
        <div class="form-group">
            <label for="password_confirm">Confirmer le mot de passe</label>
            <input type="password" id="password_confirm" name="password_confirm" required minlength="6" autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-primary">Créer mon compte</button>
    </form>
    <p style="margin-top:1rem;color:var(--muted);font-size:0.9rem;">
        Déjà inscrit ? <a href="<?= e(base_path('login.php')) ?>">Connexion</a>
    </p>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
