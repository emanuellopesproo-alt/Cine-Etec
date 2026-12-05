<?php
require_once __DIR__ . '/../config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $acao = (string) ($_POST['acao'] ?? '');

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

        redirect(app_path('admin/index.php?acao=pagamentos'));
    }
}

$filtroStatus = (string) ($_GET['status'] ?? '');
$filtroSessao = (int) ($_GET['sessao_id'] ?? 0);
$filtroBusca = trim((string) ($_GET['busca'] ?? ''));

$pedidos = db()->query(
    "SELECT p.*, u.email, u.curso AS usuario_curso, u.ano, s.filme, s.data, s.horario_inicio, s.pix_chave AS sessao_pix,
        (
            SELECT GROUP_CONCAT(pa.assento_numero ORDER BY pa.assento_numero SEPARATOR ',')
            FROM pedido_assentos pa
            WHERE pa.pedido_id = p.id
        ) AS assentos
     FROM pedidos_ingresso p
     LEFT JOIN usuarios u ON u.id = p.usuario_id
     INNER JOIN sessao_filme s ON s.id = p.sessao_id
     ORDER BY FIELD(p.status, 'pendente', 'pago', 'cancelado'), p.created_at DESC"
)->fetchAll();

$sessoes = db()->query(
    "SELECT s.*,
        COALESCE(SUM(CASE WHEN p.status = 'pago' THEN p.quantidade ELSE 0 END), 0) AS reservados
     FROM sessao_filme s
     LEFT JOIN pedidos_ingresso p ON p.sessao_id = s.id
     GROUP BY s.id
     ORDER BY s.data DESC, s.horario_inicio DESC"
)->fetchAll();

$pedidosPendentes = array_values(array_filter($pedidos, static fn (array $p): bool => $p['status'] === 'pendente'));
$pedidosPagos = array_values(array_filter($pedidos, static fn (array $p): bool => $p['status'] === 'pago'));
$pedidosCancelados = array_values(array_filter($pedidos, static fn (array $p): bool => $p['status'] === 'cancelado'));

$pagamentosUrl = app_path('admin/index.php?acao=pagamentos');

$pedidosFiltrados = array_values(array_filter($pedidos, static function (array $p) use ($filtroStatus, $filtroSessao, $filtroBusca): bool {
    if ($filtroStatus !== '' && $p['status'] !== $filtroStatus) return false;
    if ($filtroSessao > 0 && (int) $p['sessao_id'] !== $filtroSessao) return false;
    if ($filtroBusca !== '') {
        $haystack = mb_strtolower(implode(' ', [
            $p['comprador_nome'] ?? '', $p['email'] ?? '', $p['filme'] ?? '',
            $p['pix_codigo'] ?? '', $p['codigo_acesso'] ?? '', $p['pix_txid'] ?? '',
            $p['assentos'] ?? '', assentos_texto($p['assentos'] ?? null),
        ]));
        if (!str_contains($haystack, mb_strtolower($filtroBusca))) return false;
    }
    return true;
}));
?>

<section class="split-header">
    <div class="page-title">
        <h1>Pagamentos</h1>
        <p>Confirme pagamentos Pix e gerencie os pedidos.</p>
    </div>
</section>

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
    <article class="summary-card accent-danger">
        <span>Cancelados</span>
        <strong><?= count($pedidosCancelados) ?></strong>
        <small>pedidos recusados</small>
    </article>
</section>

<form class="filter-bar" method="get" action="<?= e($pagamentosUrl) ?>">
    <label>
        Buscar
        <input name="busca" value="<?= e($filtroBusca) ?>" placeholder="Nome, assento, código ou Pix">
    </label>
    <label>
        Status
        <select name="status">
            <option value="">Todos</option>
            <?php foreach (['pendente', 'pago', 'cancelado'] as $s): ?>
                <option value="<?= e($s) ?>" <?= $filtroStatus === $s ? 'selected' : '' ?>><?= e(status_nome($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        Sessão
        <select name="sessao_id">
            <option value="0">Todas</option>
            <?php foreach ($sessoes as $s): ?>
                <option value="<?= (int) $s['id'] ?>" <?= $filtroSessao === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['filme']) ?> - <?= date_br($s['data']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <div class="filter-actions">
        <button type="submit">Filtrar</button>
        <a class="button secondary" href="<?= e($pagamentosUrl) ?>">Limpar</a>
    </div>
</form>

<?php if ($pedidosPendentes): ?>
    <div class="panel">
        <h2>Pagamentos pendentes</h2>
        <div class="verification-list">
            <?php foreach ($pedidosPendentes as $pedido): ?>
                <?php
                $nome = $pedido['comprador_nome'] ?: ($pedido['email'] ?? 'Comprador');
                $curso = $pedido['comprador_curso'] ?: ($pedido['usuario_curso'] ?? '');
                ?>
                <article class="verification-card">
                    <div>
                        <span class="<?= e(status_class($pedido['status'])) ?>"><?= e(status_nome($pedido['status'])) ?></span>
                        <h3><?= e($nome) ?></h3>
                        <p class="muted">
                            <?php if ($pedido['comprador_telefone']): ?>
                                📞 <?= e(telefone_formatado($pedido['comprador_telefone'])) ?> &middot;
                            <?php endif; ?>
                            <?= e(curso_nome((string) $curso)) ?> - <?= e(ano_nome($pedido['comprador_ano'] ?? $pedido['ano'] ?? null)) ?>
                            <br>
                            <?= e($pedido['filme']) ?> - <?= date_br($pedido['data']) ?> às <?= time_br($pedido['horario_inicio']) ?>
                        </p>
                    </div>
                    <div class="verification-meta">
                        <div><span>Assentos</span><strong><?= e(assentos_texto($pedido['assentos'] ?? null)) ?></strong></div>
                        <div><span>Total</span><strong><?= money_br($pedido['valor_total']) ?></strong></div>
                        <div><span>Ref. Pix</span><strong><?= e($pedido['pix_codigo']) ?></strong></div>
                        <div><span>TXID</span><strong><?= e($pedido['pix_txid'] ?: ($pedido['codigo_acesso'] ?? '')) ?></strong></div>
                    </div>
                    <div class="actions">
                        <form method="post" action="<?= e($pagamentosUrl) ?>" style="display:inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="acao" value="alterar_status">
                            <input type="hidden" name="pedido_id" value="<?= (int) $pedido['id'] ?>">
                            <input type="hidden" name="status" value="pago">
                            <button class="small" type="submit">✔ Confirmar pagamento</button>
                        </form>
                        <form method="post" action="<?= e($pagamentosUrl) ?>" style="display:inline" data-confirm="Cancelar este pedido?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="acao" value="alterar_status">
                            <input type="hidden" name="pedido_id" value="<?= (int) $pedido['id'] ?>">
                            <input type="hidden" name="status" value="cancelado">
                            <button class="small danger" type="submit">✕ Cancelar</button>
                        </form>
                        <?php if ($pedido['comprador_telefone'] && telefone_valido($pedido['comprador_telefone'])): ?>
                            <a class="button small secondary" href="<?= e(whatsapp_web_url($pedido['comprador_telefone'], whatsapp_mensagem_pedido($pedido))) ?>" target="_blank">📱 WhatsApp</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="panel mt-22">
    <h2>Todos os pedidos</h2>
    <?php if (!$pedidosFiltrados): ?>
        <div class="empty">Nenhum pedido encontrado.</div>
    <?php else: ?>
        <p class="muted"><?= count($pedidosFiltrados) ?> de <?= count($pedidos) ?> pedido<?= count($pedidos) === 1 ? '' : 's' ?>.</p>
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
                        <?php $nome = $pedido['comprador_nome'] ?: ($pedido['email'] ?? 'Comprador'); $curso = $pedido['comprador_curso'] ?: ($pedido['usuario_curso'] ?? ''); ?>
                        <tr>
                            <td><strong><?= e($nome) ?></strong><br><span class="muted"><?php if ($pedido['comprador_telefone']): ?>📞 <?= e(telefone_formatado($pedido['comprador_telefone'])) ?><br><?php endif; ?><?= e(curso_nome((string) $curso)) ?> - <?= e(ano_nome($pedido['comprador_ano'] ?? $pedido['ano'] ?? null)) ?></span></td>
                            <td><?= e($pedido['filme']) ?><br><span class="muted"><?= date_br($pedido['data']) ?> às <?= time_br($pedido['horario_inicio']) ?></span></td>
                            <td><?= e(assentos_texto($pedido['assentos'] ?? null)) ?></td>
                            <td><?= (int) $pedido['quantidade'] ?></td>
                            <td><?= money_br($pedido['valor_total']) ?></td>
                            <td><?= e($pedido['pix_codigo']) ?><br><span class="muted">TXID <?= e($pedido['pix_txid'] ?: ($pedido['codigo_acesso'] ?? '')) ?></span></td>
                            <td>
                                <form method="post" action="<?= e($pagamentosUrl) ?>" class="inline-status-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="acao" value="alterar_status">
                                    <input type="hidden" name="pedido_id" value="<?= (int) $pedido['id'] ?>">
                                    <select name="status">
                                        <?php foreach (['pendente', 'pago', 'cancelado'] as $s): ?>
                                            <option value="<?= e($s) ?>" <?= $pedido['status'] === $s ? 'selected' : '' ?>><?= e(status_nome($s)) ?></option>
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
</div>