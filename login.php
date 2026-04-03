<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim((string) ($_POST['login'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($login === '' || $password === '') {
        $error = 'Renseignez identifiant et mot de passe.';
    } else {
        $st = $pdo->prepare(
            'SELECT id, password_hash FROM users WHERE username = ? OR email = ? LIMIT 1'
        );
        $st->execute([$login, $login]);
        $row = $st->fetch();
        if (!$row || !password_verify($password, $row['password_hash'])) {
            $error = 'Identifiants incorrects.';
        } else {
            login_user((int) $row['id']);
            flash('success', 'Bienvenue !');
            redirect('dashboard.php');
        }
    }
}

$pageTitle = 'Connexion';
require __DIR__ . '/includes/layout_header.php';

$m = flash('error');
if ($m) {
    $error = $m;
}
?>

<?php if ($error): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="card" style="max-width: 420px;">
    <h1>Connexion</h1>
    <form method="post" action="">
        <div class="form-group">
            <label for="login">Nom d’utilisateur ou e-mail</label>
            <input type="text" id="login" name="login" required autocomplete="username"
                   value="<?= e($_POST['login'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label for="password">Mot de passe</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-primary">Se connecter</button>
    </form>
    <p style="margin-top:1rem;color:var(--muted);font-size:0.9rem;">
        Pas encore de compte ? <a href="<?= e(base_path('register.php')) ?>">Inscription</a>
    </p>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
