<?php
require_once __DIR__ . '/../config.php';
require_admin();

$sessaoId = (int) ($_GET['sessao_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $acao = (string) ($_POST['acao'] ?? '');

    if ($acao === 'bloquear_assentos') {
        $sessaoIdPost = (int) ($_POST['sessao_id'] ?? 0);
        $assentos = isset($_POST['assentos']) ? array_map('intval', (array) $_POST['assentos']) : [];
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        $responsavel = trim((string) ($_POST['responsavel'] ?? ''));
        $usuarioId = (int) current_user()['id'];

        $motivoCompleto = $responsavel ? "Reservado para: $responsavel" : 'Bloqueado pelo admin';
        if ($motivo) $motivoCompleto .= " - $motivo";

        if ($sessaoIdPost > 0 && $assentos) {
            foreach ($assentos as $assento) {
                try {
                    db()->prepare(
                        'INSERT IGNORE INTO assentos_bloqueados (sessao_id, assento_numero, motivo, criado_por)
                         VALUES (?, ?, ?, ?)'
                    )->execute([$sessaoIdPost, $assento, $motivoCompleto, $usuarioId]);
                } catch (Throwable $e) {
                    // Ignore duplicatas
                }
            }
            set_flash(count($assentos) . ' assento(s) bloqueado(s) para: ' . e($responsavel ?: 'admin'), 'success');
        }
        redirect(app_path('admin/index.php?acao=mapa-assentos&sessao_id=' . $sessaoIdPost));
    }

    if ($acao === 'reservar_com_nome') {
        $sessaoIdPost = (int) ($_POST['sessao_id'] ?? 0);
        $assento = (int) ($_POST['assento_numero'] ?? 0);
        $nomeReservado = trim((string) ($_POST['nome_reservado'] ?? ''));
        $usuarioId = (int) current_user()['id'];

        if ($sessaoIdPost > 0 && $assento > 0 && $nomeReservado !== '') {
            try {
                db()->prepare(
                    'INSERT IGNORE INTO assentos_bloqueados (sessao_id, assento_numero, motivo, criado_por)
                     VALUES (?, ?, ?, ?)'
                )->execute([$sessaoIdPost, $assento, "Reservado para: $nomeReservado", $usuarioId]);
                set_flash('Assento ' . assento_label($assento) . ' reservado para ' . e($nomeReservado) . '.', 'success');
            } catch (Throwable $e) {
                set_flash('Erro ao reservar assento.', 'warning');
            }
        }
        redirect(app_path('admin/index.php?acao=mapa-assentos&sessao_id=' . $sessaoIdPost));
    }

    if ($acao === 'desbloquear_assento') {
        $sessaoIdPost = (int) ($_POST['sessao_id'] ?? 0);
        $assento = (int) ($_POST['assento_numero'] ?? 0);
        db()->prepare('DELETE FROM assentos_bloqueados WHERE sessao_id = ? AND assento_numero = ?')
            ->execute([$sessaoIdPost, $assento]);
        set_flash('Assento desbloqueado.', 'success');
        redirect(app_path('admin/index.php?acao=mapa-assentos&sessao_id=' . $sessaoIdPost));
    }
}

$sessoes = db()->query(
    "SELECT s.*,
        COALESCE(SUM(CASE WHEN p.status = 'pago' THEN p.quantidade ELSE 0 END), 0) AS reservados
     FROM sessao_filme s
     LEFT JOIN pedidos_ingresso p ON p.sessao_id = s.id
     GROUP BY s.id
     ORDER BY s.data DESC, s.horario_inicio DESC"
)->fetchAll();

if ($sessaoId <= 0 && $sessoes) $sessaoId = (int) $sessoes[0]['id'];

$sessaoAtual = null;
$ocupacao = [];
$bloqueados = [];
$detalhesAssentos = [];

if ($sessaoId > 0) {
    foreach ($sessoes as $s) { if ((int) $s['id'] === $sessaoId) { $sessaoAtual = $s; break; } }
    if ($sessaoAtual) {
        $ocupacao = assentos_ocupacao($sessaoId);
        $bloqueados = assentos_bloqueados($sessaoId);
    }

    // Detalhes dos ocupantes
    $stmt = db()->prepare(
        "SELECT pa.assento_numero, p.id, p.comprador_nome, p.comprador_telefone, p.comprador_curso,
                p.comprador_ano, p.codigo_acesso, p.status, u.email
         FROM pedido_assentos pa
         INNER JOIN pedidos_ingresso p ON p.id = pa.pedido_id
         LEFT JOIN usuarios u ON u.id = p.usuario_id
         WHERE pa.sessao_id = ? AND p.status IN ('pendente', 'pago')
         ORDER BY p.created_at DESC"
    );
    $stmt->execute([$sessaoId]);
    foreach ($stmt->fetchAll() as $row) {
        $num = (int) $row['assento_numero'];
        $detalhesAssentos[$num][] = [
            'nome' => $row['comprador_nome'] ?: ($row['email'] ?? 'Desconhecido'),
            'curso' => curso_nome((string) $row['comprador_curso']),
            'ano' => ano_nome($row['comprador_ano']),
            'codigo' => $row['codigo_acesso'],
            'status' => status_nome($row['status']),
        ];
    }
    foreach ($bloqueados as $num => $b) {
        $detalhesAssentos[$num][] = [
            'nome' => '🔒 ' . ($b['motivo'] ?? 'Bloqueado'),
            'curso' => '',
            'ano' => '',
            'codigo' => '',
            'status' => 'Bloqueado',
        ];
    }
}
$detalhesJson = json_encode($detalhesAssentos);
$mapaUrl = app_path('admin/index.php?acao=mapa-assentos');
?>

<section class="split-header">
    <div class="page-title">
        <h1>Mapa de Assentos</h1>
        <p>Visualize a ocupação, bloqueie assentos e reserve para pessoas específicas.</p>
    </div>
</section>

<form class="filter-bar" method="get" action="<?= e(app_path('admin/index.php')) ?>">
    <input type="hidden" name="acao" value="mapa-assentos">
    <label>
        Selecionar Sessão
        <select name="sessao_id" onchange="this.form.submit()">
            <option value="">Selecione...</option>
            <?php foreach ($sessoes as $s): ?>
                <option value="<?= (int) $s['id'] ?>" <?= $sessaoId === (int) $s['id'] ? 'selected' : '' ?>>
                    <?= e($s['filme']) ?> - <?= date_br($s['data']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
</form>

<?php if ($sessaoAtual):
    $capacidade = capacidade_sessao($sessaoAtual['capacidade']);
    $pagos = count(array_filter($ocupacao, static fn ($o): bool => ($o['status'] ?? '') === 'pago'));
    $pendentes = count(array_filter($ocupacao, static fn ($o): bool => ($o['status'] ?? '') === 'pendente'));
    $bloqueadosCount = count($bloqueados);
    $livres = $capacidade - $pagos - $pendentes - $bloqueadosCount;
?>
    <section class="summary-grid">
        <article class="summary-card accent-success"><span>Ocupados</span><strong><?= $pagos ?></strong><small>assentos pagos</small></article>
        <article class="summary-card accent-warning"><span>Reservados</span><strong><?= $pendentes ?></strong><small>aguardando pagamento</small></article>
        <article class="summary-card accent-muted"><span>Bloqueados</span><strong><?= $bloqueadosCount ?></strong><small>pelo admin</small></article>
        <article class="summary-card"><span>Disponíveis</span><strong><?= max(0, $livres) ?></strong><small>assentos livres</small></article>
    </section>

    <div class="admin-layout-inner">
        <div class="panel">
            <h2>Mapa - <?= e($sessaoAtual['filme']) ?> (<?= date_br($sessaoAtual['data']) ?>)</h2>
            <p class="muted">Clique nos assentos <strong>livres</strong> para selecioná-los. Depois informe o nome de quem vai ocupar e clique em "Bloquear".</p>

            <div class="seat-map-legend">
                <span class="legend-item"><span class="seat-box seat-free"></span> Livre</span>
                <span class="legend-item"><span class="seat-box seat-pending"></span> Pendente</span>
                <span class="legend-item"><span class="seat-box seat-taken"></span> Ocupado</span>
                <span class="legend-item"><span class="seat-box seat-blocked"></span> Bloqueado</span>
                <span class="legend-item"><span class="seat-box seat-selected"></span> Selecionado</span>
            </div>

            <div class="seat-map-container">
                <div class="seat-map-screen">🎬 TELA</div>
                <div class="seat-map" id="seat-map" data-sessao-id="<?= $sessaoId ?>" data-detalhes='<?= e($detalhesJson) ?>'>
                    <?php foreach (assentos_por_bloco() as $bloco => $assentos): ?>
                        <div class="seat-block">
                            <h3 class="seat-block-title">Bloco <?= e($bloco) ?></h3>
                            <div class="seat-grid">
                                <?php foreach ($assentos as $assento):
                                    $num = (int) $assento['numero'];
                                    $rawStatus = $ocupacao[$num]['status'] ?? 'livre';
                                    // Mapa de nomes PT -> EN para o CSS/JS
                                    $statusMap = ['livre' => 'free', 'pago' => 'taken', 'pendente' => 'pending', 'bloqueado' => 'blocked'];
                                    $status = $statusMap[$rawStatus] ?? 'free';
                                    $classe = 'seat-' . $status;
                                    $temDetalhes = isset($detalhesAssentos[$num]);
                                ?>
                                    <div class="seat <?= $classe ?>" data-assento="<?= $num ?>" data-tem-detalhes="<?= $temDetalhes ? '1' : '0' ?>" data-status="<?= $status ?>">
                                        <?= assento_label($num) ?>
                                        <div class="seat-tooltip">
                                            <strong><?= e(assento_descricao($num)) ?></strong>
                                            <?php if ($temDetalhes): ?>
                                                <?php foreach ($detalhesAssentos[$num] as $det): ?>
                                                    <hr><div class="tooltip-info">
                                                        <span class="tooltip-nome"><?= e($det['nome']) ?></span>
                                                        <?php if ($det['curso']): ?><span><?= e($det['curso']) ?> <?= $det['ano'] ?></span><?php endif; ?>
                                                        <?php if ($det['codigo']): ?><span>Código: <?= e($det['codigo']) ?></span><?php endif; ?>
                                                        <span class="tooltip-status status-<?= e($status) ?>"><?= e($det['status']) ?></span>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <hr><div class="tooltip-info"><span class="tooltip-nome">✅ Disponível</span></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Bloqueio em massa -->
            <form method="post" action="<?= e($mapaUrl) ?>" id="block-form">
                <?= csrf_field() ?>
                <input type="hidden" name="acao" value="bloquear_assentos">
                <input type="hidden" name="sessao_id" value="<?= $sessaoId ?>">
                <!-- Hidden input que o JS vai usar para armazenar os assentos selecionados -->
                <input type="hidden" id="selected-assentos" name="assentos_selecionados" value="">

                <div class="block-controls">
                    <div class="block-selected">
                        <strong>Assentos selecionados: </strong>
                        <span id="selected-count">0</span>
                        <span class="muted">(clique nos assentos livres para selecionar)</span>
                    </div>
                    <div class="form-row">
                        <label>
                            Nome de quem vai ocupar
                            <input type="text" name="responsavel" placeholder="Ex: Maria (Diretoria)" id="block-responsavel">
                        </label>
                        <label>
                            Motivo (opcional)
                            <input type="text" name="motivo" placeholder="Ex: Reservado" id="block-reason">
                        </label>
                    </div>
                    <div class="actions">
                        <button type="button" class="danger" id="btn-block">🔒 Bloquear selecionados</button>
                        <button type="button" class="secondary" id="btn-clear-selection">Limpar seleção</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Reserva rápida individual -->
        <div class="panel">
            <h2>Reserva rápida</h2>
            <p class="muted">Reserve um assento específico para uma pessoa.</p>
            <form method="post" action="<?= e($mapaUrl) ?>" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="acao" value="reservar_com_nome">
                <input type="hidden" name="sessao_id" value="<?= $sessaoId ?>">
                <div class="form-row">
                    <label>
                        Nº do Assento
                        <input type="number" name="assento_numero" min="1" max="<?= total_assentos_sala() ?>" placeholder="Ex: 001" required>
                    </label>
                    <label>
                        Nome da Pessoa
                        <input type="text" name="nome_reservado" placeholder="Nome completo" required>
                    </label>
                </div>
                <button type="submit" class="secondary">📌 Reservar</button>
            </form>
        </div>

        <!-- Bloqueios atuais -->
        <div class="panel">
            <h2>Assentos bloqueados nesta sessão</h2>
            <?php if (!$bloqueados): ?>
                <div class="empty">Nenhum assento bloqueado.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Assento</th><th>Descrição</th><th>Reservado para</th><th>Ação</th></tr></thead>
                        <tbody>
                            <?php foreach ($bloqueados as $b): ?>
                                <tr>
                                    <td><strong><?= assento_label($b['assento_numero']) ?></strong></td>
                                    <td><?= e(assento_descricao($b['assento_numero'])) ?></td>
                                    <td><?= e($b['motivo'] ?? 'Sem informações') ?></td>
                                    <td>
                                        <form method="post" action="<?= e($mapaUrl) ?>" style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="acao" value="desbloquear_assento">
                                            <input type="hidden" name="sessao_id" value="<?= $sessaoId ?>">
                                            <input type="hidden" name="assento_numero" value="<?= (int) $b['assento_numero'] ?>">
                                            <button class="small danger" type="submit">Desbloquear</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php elseif (!$sessoes): ?>
    <div class="empty">Nenhuma sessão cadastrada. Crie uma sessão primeiro.</div>
<?php else: ?>
    <div class="empty">Selecione uma sessão para visualizar o mapa.</div>
<?php endif; ?>