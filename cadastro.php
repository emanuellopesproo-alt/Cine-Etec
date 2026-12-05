<?php
require_once __DIR__ . '/config.php';

if (current_user()) {
    redirect('index.php');
}

$errors = [];
$email = '';
$curso = 'info';
$ano = 1;
$setupCode = '';
$primeiroUsuario = ((int) db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn()) === 0;

if (!$primeiroUsuario) {
    set_flash('A compra de ingressos não precisa de conta. Use o login apenas para administrar.', 'warning');
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    $telefone = trim((string) ($_POST['telefone'] ?? ''));
    $curso = (string) ($_POST['curso'] ?? '');
    $ano = (int) ($_POST['ano'] ?? 0);
    $senha = (string) ($_POST['senha'] ?? '');
    $confirmar = (string) ($_POST['confirmar_senha'] ?? '');
    $setupCode = trim((string) ($_POST['setup_code'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Informe um e-mail válido.';
    }

    if (!telefone_valido($telefone)) {
        $errors[] = 'Informe um telefone válido com DDD (ex: 11999999999).';
    }

    if (!array_key_exists($curso, cursos())) {
        $errors[] = 'Escolha um curso válido.';
    }

    if (!array_key_exists($ano, anos_curso())) {
        $errors[] = 'Escolha um ano válido.';
    }

    if (strlen($senha) < 6) {
        $errors[] = 'A senha precisa ter pelo menos 6 caracteres.';
    }

    if ($senha !== $confirmar) {
        $errors[] = 'A confirmação de senha não confere.';
    }

    if (!$errors) {
        try {
            $totalUsuarios = (int) db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
            $tipo = 'usuario';

            if ($totalUsuarios === 0) {
                if (!hash_equals(ADMIN_SETUP_CODE, $setupCode)) {
                    $errors[] = 'Codigo de instalacao invalido.';
                } else {
                    $tipo = 'admin';
                }
            }

            if ($errors) {
                $primeiroUsuario = $totalUsuarios === 0;
                throw new RuntimeException('validation');
            }

            $stmt = db()->prepare('INSERT INTO usuarios (email, telefone, senha_hash, curso, ano, tipo) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$email, apenas_digitos($telefone), password_hash($senha, PASSWORD_DEFAULT), $curso, $ano, $tipo]);
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int) db()->lastInsertId();
            set_flash('Conta criada com sucesso. Já pode escolher sua sessão.', 'success');
            redirect('index.php');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'validation') {
                throw $exception;
            }
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                $errors[] = 'Esse e-mail já está cadastrado.';
            } else {
                throw $exception;
            }
        }
    }
}

include __DIR__ . '/header.php';
?>

<section class="auth-layout">
    <div class="panel">
        <h1>Criar admin</h1>
        <p class="muted">Use esta tela apenas para criar o primeiro acesso administrativo.</p>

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
                Telefone com DDD
                <input type="tel" name="telefone" placeholder="11999999999" required>
            </label>
            <label>
                Curso
                <select name="curso" required>
                    <?php foreach (cursos() as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $curso === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                Ano
                <select name="ano" required>
                    <?php foreach (anos_curso() as $key => $label): ?>
                        <option value="<?= (int) $key ?>" <?= (int) $ano === (int) $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="form-grid">
                <label>
                    Senha
                    <input type="password" name="senha" required minlength="6" autocomplete="new-password">
                </label>
                <label>
                    Confirmar senha
                    <input type="password" name="confirmar_senha" required minlength="6" autocomplete="new-password">
                </label>
            </div>
            <?php if ($primeiroUsuario): ?>
                <label>
                    Codigo de instalacao do admin
                    <input type="password" name="setup_code" value="<?= e($setupCode) ?>" required autocomplete="off">
                </label>
            <?php endif; ?>
            <button type="submit">Criar admin</button>
        </form>
    </div>

    <aside class="panel">
        <h2>Já tem acesso?</h2>
        <p class="muted">Entre para conferir pagamentos e administrar as sessões.</p>
        <a class="button secondary" href="login.php">Entrar</a>
    </aside>
</section>

<?php include __DIR__ . '/footer.php'; ?>
