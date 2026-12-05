<?php
require_once __DIR__ . '/../config.php';
require_admin();

$errors = [];
$editando = null;
$usuarioLogado = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $acao = (string) ($_POST['acao'] ?? '');

    if ($acao === 'salvar_usuario') {
        $id = (int) ($_POST['id'] ?? 0);
        $email = trim((string) ($_POST['email'] ?? ''));
        $senha = (string) ($_POST['senha'] ?? '');
        $confirmarSenha = (string) ($_POST['confirmar_senha'] ?? '');
        $tipo = (string) ($_POST['tipo'] ?? 'usuario');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'E-mail inválido.';
        }

        if ($id === 0) {
            // Novo usuário - senha obrigatória
            if ($senha === '') {
                $errors[] = 'Senha é obrigatória para novo usuário.';
            } elseif (strlen($senha) < 6) {
                $errors[] = 'A senha deve ter pelo menos 6 caracteres.';
            } elseif ($senha !== $confirmarSenha) {
                $errors[] = 'As senhas não conferem.';
            }
        } else {
            // Editando - senha opcional
            if ($senha !== '' && strlen($senha) < 6) {
                $errors[] = 'A senha deve ter pelo menos 6 caracteres.';
            } elseif ($senha !== $confirmarSenha) {
                $errors[] = 'As senhas não conferem.';
            }
        }

        // Impedir que o próprio admin altere seu próprio tipo para 'usuario'
        if ($id === $usuarioLogado['id'] && $tipo !== 'admin') {
            $errors[] = 'Você não pode remover seu próprio acesso de administrador.';
        }

        if (!$errors) {
            if ($id > 0) {
                if ($senha !== '') {
                    $hash = password_hash($senha, PASSWORD_DEFAULT);
                    db()->prepare('UPDATE usuarios SET email = ?, senha_hash = ?, tipo = ? WHERE id = ?')
                        ->execute([$email, $hash, $tipo, $id]);
                } else {
                    db()->prepare('UPDATE usuarios SET email = ?, tipo = ? WHERE id = ?')
                        ->execute([$email, $tipo, $id]);
                }
                set_flash('Usuário atualizado.', 'success');
            } else {
                // Verificar se email já existe
                $stmt = db()->prepare('SELECT COUNT(*) FROM usuarios WHERE email = ?');
                $stmt->execute([$email]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $errors[] = 'Este e-mail já está cadastrado.';
                } else {
                    $hash = password_hash($senha, PASSWORD_DEFAULT);
                    db()->prepare('INSERT INTO usuarios (email, senha_hash, curso, ano, tipo) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$email, $hash, 'info', 1, $tipo]);
                    set_flash('Usuário criado com sucesso.', 'success');
                }
            }
            if (!$errors) {
                redirect(app_path('admin/index.php?acao=usuarios'));
            }
        }
    }

    if ($acao === 'apagar_usuario') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id === $usuarioLogado['id']) {
            $errors[] = 'Você não pode apagar sua própria conta.';
        } elseif ($id > 0) {
            $stmt = db()->prepare('DELETE FROM usuarios WHERE id = ?');
            $stmt->execute([$id]);
            set_flash('Usuário removido.', 'success');
            redirect(app_path('admin/index.php?acao=usuarios'));
        }
    }
}

if (isset($_GET['editar'])) {
    $stmt = db()->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_GET['editar']]);
    $editando = $stmt->fetch() ?: null;
}

$usuarios = db()->query(
    "SELECT u.*, 
        (SELECT COUNT(*) FROM pedidos_ingresso p WHERE p.usuario_id = u.id) AS total_pedidos
     FROM usuarios u
     ORDER BY u.tipo DESC, u.created_at DESC"
)->fetchAll();

$form = $editando ?: [
    'id' => 0,
    'email' => '',
    'tipo' => 'usuario',
];
$acaoUrl = app_path('admin/index.php?acao=usuarios');
?>

<section class="split-header">
    <div class="page-title">
        <h1>Gerenciar Usuários</h1>
        <p>Crie e gerencie administradores do sistema.</p>
    </div>
</section>

<?php if ($errors): ?>
    <ul class="error-list">
        <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<div class="admin-layout-inner">
    <div class="panel">
        <h2><?= $editando ? 'Editar usuário' : 'Adicionar novo administrador' ?></h2>
        <form method="post" action="<?= e($acaoUrl) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar_usuario">
            <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

            <label>
                E-mail *
                <input type="email" name="email" value="<?= e($form['email']) ?>" required <?= $editando ? '' : 'autocomplete="email"' ?>>
            </label>

            <div class="form-grid">
                <label>
                    Senha <?= $editando ? '(deixe em branco para não alterar)' : '*' ?>
                    <input type="password" name="senha" <?= $editando ? '' : 'required' ?> autocomplete="new-password" minlength="6">
                </label>
                <label>
                    Confirmar Senha
                    <input type="password" name="confirmar_senha" <?= $editando ? '' : 'required' ?> autocomplete="new-password" minlength="6">
                </label>
            </div>

            <label>
                Tipo de usuário
                <select name="tipo">
                    <option value="admin" <?= ($form['tipo'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrador</option>
                    <option value="usuario" <?= ($form['tipo'] ?? '') === 'usuario' ? 'selected' : '' ?>>Usuário comum</option>
                </select>
                <small class="muted">Administradores têm acesso total ao painel. Usuários comuns só podem comprar ingressos.</small>
            </label>

            <div class="actions">
                <button type="submit"><?= $editando ? 'Atualizar' : 'Criar usuário' ?></button>
                <?php if ($editando): ?>
                    <a class="button secondary" href="<?= e($acaoUrl) ?>">Cancelar edição</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="panel">
        <h2>Usuários cadastrados</h2>
        <?php if (!$usuarios): ?>
            <div class="empty">Nenhum usuário cadastrado.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>E-mail</th>
                            <th>Tipo</th>
                            <th>Pedidos</th>
                            <th>Criado em</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $usuario): ?>
                            <?php $isSelf = $usuario['id'] === $usuarioLogado['id']; ?>
                            <tr>
                                <td>
                                    <strong><?= e($usuario['email']) ?></strong>
                                    <?php if ($isSelf): ?><span class="badge badge-success badge-sm">Você</span><?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $usuario['tipo'] === 'admin' ? 'badge-success' : 'badge-muted' ?>">
                                        <?= $usuario['tipo'] === 'admin' ? 'Administrador' : 'Usuário' ?>
                                    </span>
                                </td>
                                <td><?= (int) $usuario['total_pedidos'] ?></td>
                                <td><?= date_br($usuario['created_at']) ?></td>
                                <td>
                                    <div class="actions">
                                        <a class="button small secondary" href="<?= e(app_path('admin/index.php?acao=usuarios&editar=' . $usuario['id'])) ?>">Editar</a>
                                        <?php if (!$isSelf): ?>
                                            <form method="post" action="<?= e($acaoUrl) ?>" style="display:inline" data-confirm="Tem certeza que deseja apagar este usuário?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="acao" value="apagar_usuario">
                                                <input type="hidden" name="id" value="<?= (int) $usuario['id'] ?>">
                                                <button class="small danger" type="submit">Apagar</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>