<?php
require_once __DIR__ . '/config.php';

if (current_user()) {
    redirect('index.php');
}

$errors = [];
$email = '';
$primeiroUsuario = ((int) db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn()) === 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    $senha = (string) ($_POST['senha'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Informe um e-mail válido.';
    }

    if ($senha === '') {
        $errors[] = 'Informe sua senha.';
    }

    if (!$errors && login_blocked($email)) {
        $errors[] = 'Muitas tentativas incorretas. Aguarde alguns minutos e tente novamente.';
    }

    if (!$errors) {
        $stmt = db()->prepare('SELECT * FROM usuarios WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        if ($usuario && password_verify($senha, $usuario['senha_hash'])) {
            record_login_attempt($email, true);
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int) $usuario['id'];
            redirect(($usuario['tipo'] ?? '') === 'admin' ? 'admin/index.php' : 'index.php');
        }

        record_login_attempt($email, false);
        $errors[] = 'E-mail ou senha incorretos.';
    }
}

include __DIR__ . '/header.php';
?>

<section class="auth-layout">
    <div class="panel">
        <h1>Entrar</h1>
        <p class="muted">Use sua conta para garantir ingressos e acompanhar o status do Pix.</p>

        <?php if ($errors): ?>
            <ul class="error-list">
                <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form method="post">
            <?= csrf_field() ?>
            <label>
                E-mail
                <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
            </label>
            <label>
                Senha
                <input type="password" name="senha" required autocomplete="current-password">
            </label>
            <button type="submit">Entrar</button>
        </form>
    </div>

    <aside class="panel">
        <h2>Área administrativa</h2>
        <p class="muted">A compra de ingressos não precisa de conta. Este acesso é somente para a equipe confirmar pagamentos.</p>
        <?php if ($primeiroUsuario): ?>
            <a class="button secondary" href="cadastro.php">Criar primeiro admin</a>
        <?php endif; ?>
    </aside>
</section>

<?php include __DIR__ . '/footer.php'; ?>
