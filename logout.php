<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
logout_user();
flash('success', 'Vous êtes déconnecté.');
redirect('index.php');
