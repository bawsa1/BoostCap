<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Accueil';
require __DIR__ . '/includes/layout_header.php';
?>

<section class="hero">
    <div class="hero-inner">
        <div class="hero-badges">
            <span class="hero-chip like" title="J’aime">❤️ +1k j’aime</span>
            <span class="hero-chip follow" title="Abonnés">👥 +500 abonnés</span>
            <span class="hero-chip like">🔥 vues boostées</span>
        </div>
        <h1>Boost TikTok — <span class="hero-like">abonnés</span>, j’aime &amp; vues</h1>
        <p class="lead">
            Créez un compte, rechargez en <strong>crypto (Cryptomus)</strong>, puis commandez avec le lien TikTok et la quantité souhaitée.
            Suivez chaque commande depuis votre espace personnel.
        </p>
        <div class="hero-actions">
            <?php if (!$u): ?>
                <a class="btn btn-primary" href="<?= e(base_path('register.php')) ?>">Créer un compte</a>
                <a class="btn" href="<?= e(base_path('login.php')) ?>">Se connecter</a>
            <?php else: ?>
                <a class="btn btn-primary" href="<?= e(base_path('order.php')) ?>">Nouvelle commande</a>
                <a class="btn" href="<?= e(base_path('recharge.php')) ?>">Recharger</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="card card--soft" style="max-width:640px;margin-left:auto;margin-right:auto;">
    <h2>Ce que vous pouvez faire</h2>
    <ul class="feature-list">
        <li><span class="feature-ic" aria-hidden="true">✓</span> Solde affiché en permanence dans le menu</li>
        <li><span class="feature-ic" aria-hidden="true">✓</span> Recharge par cryptomonnaie (Cryptomus)</li>
        <li><span class="feature-ic" aria-hidden="true">✓</span> Services : abonnés, j’aime ou vues</li>
        <li><span class="feature-ic" aria-hidden="true">✓</span> Lien TikTok + quantité, prix calculé automatiquement</li>
        <li><span class="feature-ic" aria-hidden="true">✓</span> Historique, factures et statuts de commande</li>
    </ul>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
