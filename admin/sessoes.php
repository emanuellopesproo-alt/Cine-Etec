<?php
require_once __DIR__ . '/../config.php';
require_admin();

$errors = [];
$editando = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $acao = (string) ($_POST['acao'] ?? '');

    if ($acao === 'salvar_sessao') {
        $id = (int) ($_POST['id'] ?? 0);
        $dados = [
            'nome_evento' => trim((string) ($_POST['nome_evento'] ?? '')),
            'data' => (string) ($_POST['data'] ?? ''),
            'horario_inicio' => (string) ($_POST['horario_inicio'] ?? ''),
            'horario_termino' => (string) ($_POST['horario_termino'] ?? ''),
            'local' => trim((string) ($_POST['local'] ?? '')),
            'filme' => trim((string) ($_POST['filme'] ?? '')),
            'genero' => trim((string) ($_POST['genero'] ?? '')),
            'classificacao' => trim((string) ($_POST['classificacao'] ?? '')),
            'duracao' => trim((string) ($_POST['duracao'] ?? '')),
            'responsavel' => trim((string) ($_POST['responsavel'] ?? '')),
            'equipamentos' => trim((string) ($_POST['equipamentos'] ?? '')),
            'capacidade' => capacidade_sessao($_POST['capacidade'] ?? 1),
            'preco' => parse_money((string) ($_POST['preco'] ?? '0')),
            'pix_chave' => trim((string) ($_POST['pix_chave'] ?? '')),
            'pix_titular' => trim((string) ($_POST['pix_titular'] ?? '')),
            'descricao' => trim((string) ($_POST['descricao'] ?? '')),
            'cartaz_url' => trim((string) ($_POST['cartaz_url'] ?? '')),
            'ativo' => isset($_POST['ativo']) ? 1 : 0,
        ];

        foreach (['nome_evento', 'data', 'horario_inicio', 'horario_termino', 'filme'] as $campo) {
            if ($dados[$campo] === '') {
                $errors[] = 'Preencha os campos obrigatórios da sessão.';
                break;
            }
        }

        if (!$errors) {
            if ($id > 0) {
                $sql = 'UPDATE sessao_filme SET nome_evento = ?, data = ?, horario_inicio = ?, horario_termino = ?, local = ?, filme = ?, genero = ?, classificacao = ?, duracao = ?, responsavel = ?, equipamentos = ?, capacidade = ?, preco = ?, pix_chave = ?, pix_titular = ?, descricao = ?, cartaz_url = ?, ativo = ? WHERE id = ?';
                db()->prepare($sql)->execute([...array_values($dados), $id]);
                set_flash('Sessão atualizada.', 'success');
            } else {
                $sql = 'INSERT INTO sessao_filme (nome_evento, data, horario_inicio, horario_termino, local, filme, genero, classificacao, duracao, responsavel, equipamentos, capacidade, preco, pix_chave, pix_titular, descricao, cartaz_url, ativo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                db()->prepare($sql)->execute(array_values($dados));
                set_flash('Sessão criada.', 'success');
            }
            redirect(app_path('admin/index.php?acao=sessoes'));
        }
    }

    if ($acao === 'alternar_sessao') {
        $sessaoId = (int) ($_POST['sessao_id'] ?? 0);
        $ativo = (int) ($_POST['ativo'] ?? 0);
        db()->prepare('UPDATE sessao_filme SET ativo = ? WHERE id = ?')->execute([$ativo, $sessaoId]);
        set_flash($ativo ? 'Sessão reaberta.' : 'Sessão pausada.', 'success');
        redirect(app_path('admin/index.php?acao=sessoes'));
    }

    if ($acao === 'apagar_sessao') {
        $sessaoId = (int) ($_POST['sessao_id'] ?? 0);
        $stmt = db()->prepare('DELETE FROM sessao_filme WHERE id = ?');
        $stmt->execute([$sessaoId]);
        set_flash('Sessão apagada.', 'success');
        redirect(app_path('admin/index.php?acao=sessoes'));
    }
}

if (isset($_GET['editar'])) {
    $stmt = db()->prepare('SELECT * FROM sessao_filme WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_GET['editar']]);
    $editando = $stmt->fetch() ?: null;
}

$sessoes = db()->query(
    "SELECT s.*,
        COALESCE(SUM(CASE WHEN p.status = 'pago' THEN p.quantidade ELSE 0 END), 0) AS reservados
     FROM sessao_filme s
     LEFT JOIN pedidos_ingresso p ON p.sessao_id = s.id
     GROUP BY s.id
     ORDER BY s.data DESC, s.horario_inicio DESC"
)->fetchAll();

$form = $editando ?: [
    'id' => 0,
    'nome_evento' => 'CineEtec',
    'data' => date('Y-m-d'),
    'horario_inicio' => '14:00',
    'horario_termino' => '16:00',
    'local' => 'Auditório',
    'filme' => '',
    'genero' => '',
    'classificacao' => 'Livre',
    'duracao' => '',
    'responsavel' => '',
    'equipamentos' => '',
    'capacidade' => total_assentos_sala(),
    'preco' => '0.00',
    'pix_chave' => DEFAULT_PIX_COPIA_COLA,
    'pix_titular' => 'CineEtec',
    'descricao' => '',
    'cartaz_url' => '',
    'ativo' => 1,
];
$acaoUrl = app_path('admin/index.php?acao=sessoes');
?>

<section class="split-header">
    <div class="page-title">
        <h1>Gerenciar Sessões</h1>
        <p>Cadastre e edite as sessões de filmes.</p>
    </div>
</section>

<?php if ($errors): ?>
    <ul class="error-list">
        <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<div class="admin-layout-inner">
    <div class="panel">
        <h2><?= $editando ? 'Editar sessão' : 'Adicionar filme' ?></h2>
        <form method="post" action="<?= e($acaoUrl) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar_sessao">
            <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

            <label>
                Filme *
                <input name="filme" value="<?= e($form['filme']) ?>" required>
            </label>
            <label>
                Nome do evento *
                <input name="nome_evento" value="<?= e($form['nome_evento']) ?>" required>
            </label>
            <div class="form-grid">
                <label>
                    Data *
                    <input type="date" name="data" value="<?= e($form['data']) ?>" required>
                </label>
                <label>
                    Local
                    <input name="local" value="<?= e($form['local']) ?>">
                </label>
                <label>
                    Início *
                    <input type="time" name="horario_inicio" value="<?= e(substr((string) $form['horario_inicio'], 0, 5)) ?>" required>
                </label>
                <label>
                    Término *
                    <input type="time" name="horario_termino" value="<?= e(substr((string) $form['horario_termino'], 0, 5)) ?>" required>
                </label>
                <label>
                    Capacidade *
                    <input type="number" name="capacidade" min="1" max="<?= total_assentos_sala() ?>" value="<?= (int) $form['capacidade'] ?>" required>
                </label>
                <label>
                    Preço
                    <input name="preco" value="<?= e(number_format((float) $form['preco'], 2, ',', '.')) ?>">
                </label>
                <label>
                    Gênero
                    <input name="genero" value="<?= e($form['genero']) ?>">
                </label>
                <label>
                    Classificação
                    <input name="classificacao" value="<?= e($form['classificacao']) ?>">
                </label>
                <label>
                    Duração
                    <input name="duracao" value="<?= e($form['duracao']) ?>" placeholder="Ex: 120 min">
                </label>
                <label>
                    Responsável
                    <input name="responsavel" value="<?= e($form['responsavel']) ?>">
                </label>
            </div>
            <label>
                Chave Pix (QR Code da sessão)
                <input name="pix_chave" value="<?= e($form['pix_chave']) ?>" placeholder="Deixe vazio para usar a chave padrão">
                <small class="muted">Se preenchida, esta chave será usada no checkout da sessão automaticamente.</small>
            </label>
            <label>
                Titular Pix
                <input name="pix_titular" value="<?= e($form['pix_titular']) ?>">
            </label>
            <label>
                URL do cartaz
                <input type="url" name="cartaz_url" value="<?= e($form['cartaz_url']) ?>" placeholder="https://...">
            </label>
            <label>
                Descrição
                <textarea name="descricao"><?= e($form['descricao']) ?></textarea>
            </label>
            <label>
                Equipamentos
                <textarea name="equipamentos"><?= e($form['equipamentos']) ?></textarea>
            </label>
            <label class="checkbox">
                <input type="checkbox" name="ativo" value="1" <?= (int) $form['ativo'] === 1 ? 'checked' : '' ?>>
                Sessão ativa para venda
            </label>
            <div class="actions">
                <button type="submit">Salvar sessão</button>
                <?php if ($editando): ?><a class="button secondary" href="<?= e($acaoUrl) ?>">Cancelar edição</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="panel">
        <h2>Sessões cadastradas</h2>
        <?php if (!$sessoes): ?>
            <div class="empty">Nenhuma sessão cadastrada.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Filme</th>
                            <th>Data</th>
                            <th>Vagas</th>
                            <th>Preço</th>
                            <th>Pix</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sessoes as $sessao): ?>
                            <?php
                            $capacidade = capacidade_sessao($sessao['capacidade']);
                            $vagas = max(0, $capacidade - (int) $sessao['reservados']);
                            ?>
                            <tr>
                                <td><strong><?= e($sessao['filme']) ?></strong><br><span class="muted"><?= e($sessao['local']) ?></span></td>
                                <td><?= date_br($sessao['data']) ?><br><?= time_br($sessao['horario_inicio']) ?></td>
                                <td><?= $vagas ?> / <?= $capacidade ?></td>
                                <td><?= money_br($sessao['preco']) ?></td>
                                <td><small class="muted"><?= e(substr((string) ($sessao['pix_chave'] ?: 'Padrão'), 0, 20)) ?>...</small></td>
                                <td><?= (int) $sessao['ativo'] === 1 ? '<span class="badge badge-success">Ativa</span>' : '<span class="badge badge-muted">Pausada</span>' ?></td>
                                <td>
                                    <div class="actions">
                                        <a class="button small secondary" href="<?= e(app_path('admin/index.php?acao=sessoes&editar=' . $sessao['id'])) ?>">Editar</a>
                                        <form method="post" action="<?= e($acaoUrl) ?>" style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="acao" value="alternar_sessao">
                                            <input type="hidden" name="sessao_id" value="<?= (int) $sessao['id'] ?>">
                                            <input type="hidden" name="ativo" value="<?= (int) $sessao['ativo'] === 1 ? 0 : 1 ?>">
                                            <button class="small secondary" type="submit"><?= (int) $sessao['ativo'] === 1 ? 'Pausar' : 'Reabrir' ?></button>
                                        </form>
                                        <form method="post" action="<?= e($acaoUrl) ?>" style="display:inline" data-confirm="Apagar esta sessão? Os pedidos ligados a ela também serão removidos.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="acao" value="apagar_sessao">
                                            <input type="hidden" name="sessao_id" value="<?= (int) $sessao['id'] ?>">
                                            <button class="small danger" type="submit">Apagar</button>
                                        </form>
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