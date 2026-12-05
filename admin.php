<?php
require_once __DIR__ . '/config.php';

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
            redirect('admin.php#sessoes');
        }
    }

    if ($acao === 'alterar_status') {
        $pedidoId = (int) ($_POST['pedido_id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');

        if (in_array($status, ['pendente', 'pago', 'cancelado'], true)) {
            $pdo = db();

            try {
                $pdo->beginTransaction();

                $pedidoStmt = $pdo->prepare(
                    'SELECT p.quantidade, p.sessao_id, s.capacidade
                     FROM pedidos_ingresso p
                     INNER JOIN sessao_filme s ON s.id = p.sessao_id
                     WHERE p.id = ?
                     FOR UPDATE'
                );
                $pedidoStmt->execute([$pedidoId]);
                $pedido = $pedidoStmt->fetch();

                if (!$pedido) {
                    throw new RuntimeException('Pedido não encontrado.');
                }

                $sessaoLock = $pdo->prepare('SELECT id FROM sessao_filme WHERE id = ? FOR UPDATE');
                $sessaoLock->execute([(int) $pedido['sessao_id']]);

                if ($status === 'pago') {
                    $reservadosStmt = $pdo->prepare("SELECT COALESCE(SUM(quantidade), 0) FROM pedidos_ingresso WHERE sessao_id = ? AND id <> ? AND status = 'pago'");
                    $reservadosStmt->execute([(int) $pedido['sessao_id'], $pedidoId]);
                    $reservados = (int) $reservadosStmt->fetchColumn();

                    if ($reservados + (int) $pedido['quantidade'] > capacidade_sessao($pedido['capacidade'])) {
                        throw new RuntimeException('Não foi possível atualizar: essa sessão já está sem vagas suficientes.');
                    }

                    $assentos = assentos_pedido($pedidoId);
                    if (!$assentos) {
                        throw new RuntimeException('Esse pedido não tem assentos escolhidos.');
                    }

                    $placeholders = implode(',', array_fill(0, count($assentos), '?'));
                    $assentosStmt = $pdo->prepare(
                        "SELECT pa.assento_numero
                         FROM pedido_assentos pa
                         INNER JOIN pedidos_ingresso p ON p.id = pa.pedido_id
                         WHERE pa.sessao_id = ?
                           AND pa.pedido_id <> ?
                           AND p.status = 'pago'
                           AND pa.assento_numero IN ($placeholders)"
                    );
                    $assentosStmt->execute([(int) $pedido['sessao_id'], $pedidoId, ...$assentos]);
                    $conflitos = $assentosStmt->fetchAll(PDO::FETCH_COLUMN);

                    if ($conflitos) {
                        throw new RuntimeException('Assento(s) já pago(s): ' . implode(', ', array_map('assento_label', $conflitos)) . '.');
                    }
                }

                $pdo->prepare('UPDATE pedidos_ingresso SET status = ? WHERE id = ?')->execute([$status, $pedidoId]);
                $pdo->commit();
                set_flash('Status do pedido atualizado.', 'success');
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash($exception->getMessage(), 'warning');
            }
        }

        redirect('admin.php#pedidos');
    }

    if ($acao === 'alternar_sessao') {
        $sessaoId = (int) ($_POST['sessao_id'] ?? 0);
        $ativo = (int) ($_POST['ativo'] ?? 0);
        db()->prepare('UPDATE sessao_filme SET ativo = ? WHERE id = ?')->execute([$ativo, $sessaoId]);
        set_flash($ativo ? 'Sessão reaberta.' : 'Sessão pausada.', 'success');
        redirect('admin.php#sessoes');
    }

    if ($acao === 'apagar_sessao') {
        $sessaoId = (int) ($_POST['sessao_id'] ?? 0);
        $stmt = db()->prepare('DELETE FROM sessao_filme WHERE id = ?');
        $stmt->execute([$sessaoId]);
        set_flash('Sessao apagada.', 'success');
        redirect('admin.php#sessoes');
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

$pedidos = db()->query(
    "SELECT p.*, u.email, u.curso AS usuario_curso, u.ano, s.filme, s.data, s.horario_inicio,
        (
            SELECT GROUP_CONCAT(pa.assento_numero ORDER BY pa.assento_numero SEPARATOR ',')
            FROM pedido_assentos pa
            WHERE pa.pedido_id = p.id
        ) AS assentos
     FROM pedidos_ingresso p
     LEFT JOIN usuarios u ON u.id = p.usuario_id
     INNER JOIN sessao_filme s ON s.id = p.sessao_id
     ORDER BY p.created_at DESC"
)->fetchAll();

$pedidosPendentes = array_filter($pedidos, static fn (array $pedido): bool => $pedido['status'] === 'pendente');
$pedidosPagos = array_filter($pedidos, static fn (array $pedido): bool => $pedido['status'] === 'pago');
$pedidosCancelados = array_filter($pedidos, static fn (array $pedido): bool => $pedido['status'] === 'cancelado');
$totalConfirmado = array_reduce($pedidosPagos, static fn (float $total, array $pedido): float => $total + (float) $pedido['valor_total'], 0.0);
$assentosLivres = array_reduce($sessoes, static function (int $total, array $sessao): int {
    return $total + max(0, capacidade_sessao($sessao['capacidade']) - (int) $sessao['reservados']);
}, 0);
$filtroStatus = (string) ($_GET['status'] ?? '');
$filtroSessao = (int) ($_GET['sessao_id'] ?? 0);
$filtroBusca = trim((string) ($_GET['busca'] ?? ''));
$pedidosFiltrados = array_values(array_filter($pedidos, static function (array $pedido) use ($filtroStatus, $filtroSessao, $filtroBusca): bool {
    if ($filtroStatus !== '' && $pedido['status'] !== $filtroStatus) {
        return false;
    }

    if ($filtroSessao > 0 && (int) $pedido['sessao_id'] !== $filtroSessao) {
        return false;
    }

    if ($filtroBusca !== '') {
        $haystack = mb_strtolower(implode(' ', [
            $pedido['comprador_nome'] ?? '',
            $pedido['email'] ?? '',
            $pedido['filme'] ?? '',
            $pedido['pix_codigo'] ?? '',
            $pedido['codigo_acesso'] ?? '',
            $pedido['pix_txid'] ?? '',
            $pedido['assentos'] ?? '',
            assentos_texto($pedido['assentos'] ?? null),
        ]));

        if (!str_contains($haystack, mb_strtolower($filtroBusca))) {
            return false;
        }
    }

    return true;
}));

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

include __DIR__ . '/header.php';
?>

<section class="split-header">
    <div class="page-title">
        <h1>Painel admin</h1>
        <p>Cadastre sessões, acompanhe vendas e confirme pagamentos Pix.</p>
    </div>
</section>

<nav class="tabs">
    <a href="#sessoes">Sessões</a>
    <a href="#verificacao">Verificação Pix<?= $pedidosPendentes ? ' (' . count($pedidosPendentes) . ')' : '' ?></a>
    <a href="#pedidos">Todos os pedidos</a>
</nav>

<section class="summary-grid">
    <article class="summary-card accent-warning">
        <span>Pendentes</span>
        <strong><?= count($pedidosPendentes) ?></strong>
        <small>aguardando Pix</small>
    </article>
    <article class="summary-card accent-success">
        <span>Pagos</span>
        <strong><?= count($pedidosPagos) ?></strong>
        <small>assentos garantidos</small>
    </article>
    <article class="summary-card">
        <span>Recebido</span>
        <strong><?= money_br($totalConfirmado) ?></strong>
        <small>pagamentos confirmados</small>
    </article>
    <article class="summary-card accent-muted">
        <span>Livres</span>
        <strong><?= $assentosLivres ?></strong>
        <small>assentos disponíveis</small>
    </article>
    <article class="summary-card accent-danger">
        <span>Cancelados</span>
        <strong><?= count($pedidosCancelados) ?></strong>
        <small>pedidos recusados</small>
    </article>
</section>

<?php if ($errors): ?>
    <ul class="error-list">
        <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
    </ul>
<?php endif; ?>

<section id="sessoes" class="admin-layout">
    <div class="panel">
        <h2><?= $editando ? 'Editar sessão' : 'Adicionar filme' ?></h2>
        <form method="post">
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
                Chave Pix
                <input name="pix_chave" value="<?= e($form['pix_chave']) ?>">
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
                <?php if ($editando): ?><a class="button secondary" href="admin.php#sessoes">Cancelar edição</a><?php endif; ?>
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
                                <td><?= (int) $sessao['ativo'] === 1 ? '<span class="badge badge-success">Ativa</span>' : '<span class="badge badge-muted">Pausada</span>' ?></td>
                                <td>
                                    <div class="actions">
                                        <a class="button small secondary" href="admin.php?editar=<?= (int) $sessao['id'] ?>#sessoes">Editar</a>
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="acao" value="alternar_sessao">
                                            <input type="hidden" name="sessao_id" value="<?= (int) $sessao['id'] ?>">
                                            <input type="hidden" name="ativo" value="<?= (int) $sessao['ativo'] === 1 ? 0 : 1 ?>">
                                            <button class="small secondary" type="submit"><?= (int) $sessao['ativo'] === 1 ? 'Pausar' : 'Reabrir' ?></button>
                                        </form>
                                        <form method="post" data-confirm="Apagar esta sessao? Os pedidos ligados a ela tambem serao removidos.">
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
</section>

<section id="verificacao" class="panel mt-22">
    <h2>Verificação de pagamentos Pix</h2>
    <?php if (!$pedidosPendentes): ?>
        <div class="empty">Nenhum pagamento pendente de verificação.</div>
    <?php else: ?>
        <div class="verification-list">
            <?php foreach ($pedidosPendentes as $pedido): ?>
                <?php
                $nomeComprador = $pedido['comprador_nome'] ?: ($pedido['email'] ?? 'Comprador');
                $cursoComprador = $pedido['comprador_curso'] ?: ($pedido['usuario_curso'] ?? '');
                ?>
                <article class="verification-card">
                    <div>
                        <span class="<?= e(status_class($pedido['status'])) ?>"><?= e(status_nome($pedido['status'])) ?></span>
                        <h3><?= e($nomeComprador) ?></h3>
                        <p class="muted"><?= e(curso_nome((string) $cursoComprador)) ?> - <?= e(ano_nome($pedido['comprador_ano'] ?? $pedido['ano'] ?? null)) ?> - <?= e($pedido['filme']) ?> - <?= date_br($pedido['data']) ?> às <?= time_br($pedido['horario_inicio']) ?></p>
                    </div>
                    <div class="verification-meta">
                        <div><span>Assentos</span><strong><?= e(assentos_texto($pedido['assentos'] ?? null)) ?></strong></div>
                        <div><span>Total</span><strong><?= money_br($pedido['valor_total']) ?></strong></div>
                        <div><span>Referência Pix</span><strong><?= e($pedido['pix_codigo']) ?></strong></div>
                        <div><span>TXID</span><strong><?= e($pedido['pix_txid'] ?: ($pedido['codigo_acesso'] ?? '')) ?></strong></div>
                    </div>
                    <div class="actions">
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="acao" value="alterar_status">
                            <input type="hidden" name="pedido_id" value="<?= (int) $pedido['id'] ?>">
                            <input type="hidden" name="status" value="pago">
                            <button class="small" type="submit">Confirmar pagamento</button>
                        </form>
                        <form method="post" data-confirm="Cancelar este pedido?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="acao" value="alterar_status">
                            <input type="hidden" name="pedido_id" value="<?= (int) $pedido['id'] ?>">
                            <input type="hidden" name="status" value="cancelado">
                            <button class="small danger" type="submit">Cancelar</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section id="pedidos" class="panel mt-22">
    <h2>Pedidos e compradores</h2>
    <form class="filter-bar" method="get" action="admin.php#pedidos">
        <label>
            Buscar
            <input name="busca" value="<?= e($filtroBusca) ?>" placeholder="Nome, assento, código ou Pix">
        </label>
        <label>
            Status
            <select name="status">
                <option value="">Todos</option>
                <?php foreach (['pendente', 'pago', 'cancelado'] as $status): ?>
                    <option value="<?= e($status) ?>" <?= $filtroStatus === $status ? 'selected' : '' ?>><?= e(status_nome($status)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            Sessão
            <select name="sessao_id">
                <option value="0">Todas</option>
                <?php foreach ($sessoes as $sessao): ?>
                    <option value="<?= (int) $sessao['id'] ?>" <?= $filtroSessao === (int) $sessao['id'] ? 'selected' : '' ?>><?= e($sessao['filme']) ?> - <?= date_br($sessao['data']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="filter-actions">
            <button type="submit">Filtrar</button>
            <a class="button secondary" href="admin.php#pedidos">Limpar</a>
        </div>
    </form>

    <?php if (!$pedidos): ?>
        <div class="empty">Nenhum ingresso comprado ainda.</div>
    <?php elseif (!$pedidosFiltrados): ?>
        <div class="empty">Nenhum pedido encontrado com esses filtros.</div>
    <?php else: ?>
        <p class="muted"><?= count($pedidosFiltrados) ?> de <?= count($pedidos) ?> pedido<?= count($pedidos) === 1 ? '' : 's' ?> exibido<?= count($pedidosFiltrados) === 1 ? '' : 's' ?>.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Comprador</th>
                        <th>Filme</th>
                        <th>Assentos</th>
                        <th>Qtd.</th>
                        <th>Total</th>
                        <th>Pix</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pedidosFiltrados as $pedido): ?>
                        <?php
                        $nomeComprador = $pedido['comprador_nome'] ?: ($pedido['email'] ?? 'Comprador');
                        $cursoComprador = $pedido['comprador_curso'] ?: ($pedido['usuario_curso'] ?? '');
                        ?>
                        <tr>
                            <td><strong><?= e($nomeComprador) ?></strong><br><span class="muted"><?= e(curso_nome((string) $cursoComprador)) ?> - <?= e(ano_nome($pedido['comprador_ano'] ?? $pedido['ano'] ?? null)) ?></span></td>
                            <td><?= e($pedido['filme']) ?><br><span class="muted"><?= date_br($pedido['data']) ?> às <?= time_br($pedido['horario_inicio']) ?></span></td>
                            <td><?= e(assentos_texto($pedido['assentos'] ?? null)) ?></td>
                            <td><?= (int) $pedido['quantidade'] ?></td>
                            <td><?= money_br($pedido['valor_total']) ?></td>
                            <td><?= e($pedido['pix_codigo']) ?><br><span class="muted">TXID <?= e($pedido['pix_txid'] ?: ($pedido['codigo_acesso'] ?? '')) ?></span></td>
                            <td>
                                <form method="post" class="inline-status-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="acao" value="alterar_status">
                                    <input type="hidden" name="pedido_id" value="<?= (int) $pedido['id'] ?>">
                                    <select name="status">
                                        <?php foreach (['pendente', 'pago', 'cancelado'] as $status): ?>
                                            <option value="<?= e($status) ?>" <?= $pedido['status'] === $status ? 'selected' : '' ?>><?= e(status_nome($status)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="small" type="submit">Atualizar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/footer.php'; ?>
