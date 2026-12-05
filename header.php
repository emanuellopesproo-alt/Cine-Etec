<?php
require_once __DIR__ . '/config.php';
$usuarioLogado = current_user();
$flash = flash();
?>
<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CineEtec</title>
    <link rel="stylesheet" href="<?= e(app_path('style.css')) ?>">
    <script src="<?= e(app_path('app.js')) ?>" defer></script>
</head>
<body>
    <header class="topbar">
        <a class="brand" href="<?= e(app_path('index.php')) ?>">
            <span class="brand-mark">C</span>
            <span>CineEtec</span>
        </a>
        <nav class="nav">
            <a href="<?= e(app_path('index.php')) ?>">Filmes</a>
            <a href="<?= e(app_path('pedido.php')) ?>">Consultar pedido</a>
            <?php if ($usuarioLogado): ?>
                <?php if (($usuarioLogado['tipo'] ?? '') === 'admin'): ?>
                    <a href="<?= e(app_path('admin/index.php')) ?>">Admin</a>
                <?php endif; ?>
                <a href="<?= e(app_path('logout.php')) ?>">Sair</a>
            <?php else: ?>
                <a class="button small secondary" href="<?= e(app_path('login.php')) ?>">Admin</a>
            <?php endif; ?>
        </nav>
    </header>

    <main class="container">
        <?php if ($flash): ?>
            <div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>
