<?php
require_once __DIR__ . '/../config.php';
require_admin();

$acao = (string) ($_GET['acao'] ?? 'painel');

$paginas = [
    'painel' => 'Painel',
    'sessoes' => 'Sessões',
    'pagamentos' => 'Pagamentos',
    'pedidos' => 'Pedidos',
    'mapa-assentos' => 'Mapa de Assentos',
    'webhook' => 'Webhook',
    'usuarios' => 'Usuários',
    'whatsapp' => 'WhatsApp',
];

if (!array_key_exists($acao, $paginas)) {
    $acao = 'painel';
}

$sessoes = db()->query(
    "SELECT s.*,
        COALESCE(SUM(CASE WHEN p.status = 'pago' THEN p.quantidade ELSE 0 END), 0) AS reservados,
        COALESCE(SUM(CASE WHEN p.status = 'pendente' THEN p.quantidade ELSE 0 END), 0) AS pendentes
     FROM sessao_filme s
     LEFT JOIN pedidos_ingresso p ON p.sessao_id = s.id
     GROUP BY s.id
     ORDER BY s.data DESC, s.horario_inicio DESC"
)->fetchAll();

$pedidos = db()->query(
    "SELECT p.*, u.email, u.curso AS usuario_curso, u.ano, s.filme, s.data, s.horario_inicio,
        (SELECT GROUP_CONCAT(pa.assento_numero ORDER BY pa.assento_numero SEPARATOR ',') FROM pedido_assentos pa WHERE pa.pedido_id = p.id) AS assentos
     FROM pedidos_ingresso p
     LEFT JOIN usuarios u ON u.id = p.usuario_id
     INNER JOIN sessao_filme s ON s.id = p.sessao_id
     ORDER BY p.created_at DESC"
)->fetchAll();

$pedidosPendentes = array_values(array_filter($pedidos, static fn (array $p): bool => $p['status'] === 'pendente'));
$pedidosPagos = array_values(array_filter($pedidos, static fn (array $p): bool => $p['status'] === 'pago'));
$pedidosCancelados = array_values(array_filter($pedidos, static fn (array $p): bool => $p['status'] === 'cancelado'));
$totalConfirmado = array_reduce($pedidosPagos, static fn (float $total, array $p): float => $total + (float) $p['valor_total'], 0.0);
$totalGeral = array_reduce($pedidos, static fn (float $total, array $p): float => $total + (float) $p['valor_total'], 0.0);

$assentosLivres = array_reduce($sessoes, static function (int $total, array $s): int {
    return $total + max(0, capacidade_sessao($s['capacidade']) - (int) $s['reservados'] - (int) $s['pendentes']);
}, 0);
$assentosTotais = array_reduce($sessoes, static fn (int $total, array $s): int => $total + capacidade_sessao($s['capacidade']), 0);
$assentosOcupados = array_sum(array_map(static fn (array $s): int => (int) $s['reservados'], $sessoes));
$assentosPendentesTotal = array_sum(array_map(static fn (array $s): int => (int) $s['pendentes'], $sessoes));

// Para gráfico de ocupação geral
$percentOcupados = $assentosTotais > 0 ? round(($assentosOcupados / $assentosTotais) * 100) : 0;
$percentPendentes = $assentosTotais > 0 ? round(($assentosPendentesTotal / $assentosTotais) * 100) : 0;
$percentLivres = 100 - $percentOcupados - $percentPendentes;

// Sessão com mais vendas
$sessaoTop = null;
$topVendas = 0;
foreach ($sessoes as $s) {
    $v = (int) $s['reservados'];
    if ($v > $topVendas) { $topVendas = $v; $sessaoTop = $s; }
}

include __DIR__ . '/../header.php';
?>

<section class="admin-layout">
    <aside class="admin-sidebar">
        <nav class="sidebar-nav">
            <div class="sidebar-brand">
                <span class="brand-icon">🎬</span>
                <span>CineEtec</span>
            </div>
            <ul class="sidebar-menu">
                <?php foreach ($paginas as $key => $label): ?>
                    <li>
                        <a href="<?= e(app_path('admin/index.php?acao=' . $key)) ?>" class="<?= $acao === $key ? 'active' : '' ?>">
                            <span class="menu-icon"><?= match($key) {
                                'painel' => '📊',
                                'sessoes' => '🎞️',
                                'pagamentos' => '💰',
                                'pedidos' => '📋',
                                'mapa-assentos' => '🪑',
                                'usuarios' => '👥',
                                'webhook' => '🔗',
                                'whatsapp' => '💬',
                                default => '•'
                            } ?></span>
                            <span><?= e($label) ?></span>
                            <?php if ($key === 'pagamentos' && count($pedidosPendentes) > 0): ?>
                                <span class="badge badge-warning badge-sm"><?= count($pedidosPendentes) ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="sidebar-footer">
                <a href="<?= e(app_path('logout.php')) ?>" class="logout-link">
                    <span class="menu-icon">🚪</span>
                    <span>Sair</span>
                </a>
            </div>
        </nav>
    </aside>

    <main class="admin-content">
        <?php if ($acao === 'painel'): ?>
            <section class="split-header">
                <div class="page-title">
                    <h1>Painel administrativo</h1>
                    <p>Resumo geral do sistema de vendas.</p>
                </div>
            </section>

            <!-- Cards de resumo -->
            <section class="summary-grid">
                <article class="summary-card accent-warning">
                    <span>⏳ Pendentes</span>
                    <strong><?= count($pedidosPendentes) ?></strong>
                    <small>aguardando confirmação Pix</small>
                </article>
                <article class="summary-card accent-success">
                    <span>✅ Pagos</span>
                    <strong><?= count($pedidosPagos) ?></strong>
                    <small>assentos garantidos</small>
                </article>
                <article class="summary-card accent-info">
                    <span>💰 Receita total</span>
                    <strong><?= money_br($totalConfirmado) ?></strong>
                    <small><?= money_br($totalGeral - $totalConfirmado) ?> pendente</small>
                </article>
                <article class="summary-card accent-muted">
                    <span>🪑 Assentos</span>
                    <strong><?= max(0, $assentosLivres) ?></strong>
                    <small><?= $assentosOcupados ?> ocupados · <?= $assentosPendentesTotal ?> reservados</small>
                </article>
                <article class="summary-card accent-danger">
                    <span>❌ Cancelados</span>
                    <strong><?= count($pedidosCancelados) ?></strong>
                    <small><?= count($sessoes) ?> sessões ativas</small>
                </article>
            </section>

            <!-- Gráfico de ocupação -->
            <div class="dashboard-grid">
                <div class="panel">
                    <h2>📊 Ocupação geral</h2>
                    <p class="muted">Distribuição dos assentos em todas as sessões.</p>
                    <?php if ($assentosTotais > 0): ?>
                        <div class="bar-chart-horizontal">
                            <div class="bar-row">
                                <span class="bar-label">Ocupados</span>
                                <div class="bar-track">
                                    <div class="bar-fill bar-green" style="width: <?= $percentOcupados ?>%"></div>
                                </div>
                                <span class="bar-value"><?= $assentosOcupados ?> (<?= $percentOcupados ?>%)</span>
                            </div>
                            <div class="bar-row">
                                <span class="bar-label">Reservados</span>
                                <div class="bar-track">
                                    <div class="bar-fill bar-yellow" style="width: <?= $percentPendentes ?>%"></div>
                                </div>
                                <span class="bar-value"><?= $assentosPendentesTotal ?> (<?= $percentPendentes ?>%)</span>
                            </div>
                            <div class="bar-row">
                                <span class="bar-label">Disponíveis</span>
                                <div class="bar-track">
                                    <div class="bar-fill bar-gray" style="width: <?= $percentLivres ?>%"></div>
                                </div>
                                <span class="bar-value"><?= max(0, $assentosLivres) ?> (<?= $percentLivres ?>%)</span>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="empty">Nenhum assento disponível.</div>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h2>🏆 Sessão mais popular</h2>
                    <?php if ($sessaoTop): ?>
                        <div class="popular-card">
                            <div class="popular-icon">🎞️</div>
                            <div class="popular-body">
                                <h3><?= e($sessaoTop['filme']) ?></h3>
                                <p class="muted"><?= date_br($sessaoTop['data']) ?> às <?= time_br($sessaoTop['horario_inicio']) ?></p>
                                <div class="popular-stats">
                                    <span>🎟️ <strong><?= (int) $sessaoTop['reservados'] ?></strong> vendidos</span>
                                    <span>💵 <strong><?= money_br((int) $sessaoTop['reservados'] * (float) $sessaoTop['preco']) ?></strong></span>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="empty">Nenhuma sessão cadastrada.</div>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h2>📈 Receita por status</h2>
                    <?php
                    $pagoTotal = array_reduce($pedidosPagos, static fn (float $t, array $p): float => $t + (float) $p['valor_total'], 0.0);
                    $pendTotal = array_reduce($pedidosPendentes, static fn (float $t, array $p): float => $t + (float) $p['valor_total'], 0.0);
                    $cancelTotal = array_reduce($pedidosCancelados, static fn (float $t, array $p): float => $t + (float) $p['valor_total'], 0.0);
                    $maxReceita = max($pagoTotal, $pendTotal, $cancelTotal, 1);
                    ?>
                    <?php if ($maxReceita > 0): ?>
                        <div class="bar-chart-vertical">
                            <div class="bar-v-item">
                                <div class="bar-v-label">✅ Pago</div>
                                <div class="bar-v-track">
                                    <div class="bar-v-fill bar-green" style="height: <?= round(($pagoTotal / $maxReceita) * 100) ?>%"></div>
                                </div>
                                <div class="bar-v-value"><?= money_br($pagoTotal) ?></div>
                            </div>
                            <div class="bar-v-item">
                                <div class="bar-v-label">⏳ Pendente</div>
                                <div class="bar-v-track">
                                    <div class="bar-v-fill bar-yellow" style="height: <?= round(($pendTotal / $maxReceita) * 100) ?>%"></div>
                                </div>
                                <div class="bar-v-value"><?= money_br($pendTotal) ?></div>
                            </div>
                            <div class="bar-v-item">
                                <div class="bar-v-label">❌ Cancelado</div>
                                <div class="bar-v-track">
                                    <div class="bar-v-fill bar-red" style="height: <?= round(($cancelTotal / $maxReceita) * 100) ?>%"></div>
                                </div>
                                <div class="bar-v-value"><?= money_br($cancelTotal) ?></div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="empty">Nenhuma receita registrada.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Tabela de sessões -->
            <div class="panel">
                <div class="split-header">
                    <h2>🎬 Sessões ativas</h2>
                    <a class="button small" href="<?= e(app_path('admin/index.php?acao=sessoes')) ?>">Gerenciar</a>
                </div>
                <?php if (!$sessoes): ?>
                    <div class="empty">Nenhuma sessão cadastrada.</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Filme</th>
                                    <th>Data</th>
                                    <th>Vendas</th>
                                    <th>Ocupação</th>
                                    <th>Receita</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($sessoes, 0, 5) as $s): ?>
                                    <?php
                                    $cap = capacidade_sessao($s['capacidade']);
                                    $res = (int) $s['reservados'];
                                    $pen = (int) $s['pendentes'];
                                    $pc = $cap > 0 ? round(($res / $cap) * 100) : 0;
                                    ?>
                                    <tr>
                                        <td><strong><?= e($s['filme']) ?></strong></td>
                                        <td><?= date_br($s['data']) ?><br><span class="muted"><?= time_br($s['horario_inicio']) ?></span></td>
                                        <td><strong><?= $res ?></strong> / <?= $cap ?></td>
                                        <td>
                                            <div class="mini-bar">
                                                <div class="mini-bar-fill" style="width: <?= min(100, $pc) ?>%"></div>
                                            </div>
                                            <small class="muted"><?= $pc ?>%</small>
                                        </td>
                                        <td><?= money_br($res * (float) $s['preco']) ?></td>
                                        <td><?= (int) $s['ativo'] === 1 ? '<span class="badge badge-success">Ativa</span>' : '<span class="badge badge-muted">Pausada</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Últimos pedidos -->
            <div class="panel">
                <div class="split-header">
                    <h2>📋 Últimos pedidos</h2>
                    <a class="button small" href="<?= e(app_path('admin/index.php?acao=pedidos')) ?>">Ver todos</a>
                </div>
                <?php if (!$pedidos): ?>
                    <div class="empty">Nenhum pedido realizado.</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Comprador</th>
                                    <th>Filme</th>
                                    <th>Assentos</th>
                                    <th>Valor</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($pedidos, 0, 6) as $p): ?>
                                    <tr>
                                        <td><strong><?= e($p['comprador_nome'] ?: ($p['email'] ?? 'N/A')) ?></strong></td>
                                        <td><?= e($p['filme']) ?></td>
                                        <td><?= e(assentos_texto($p['assentos'] ?? null)) ?></td>
                                        <td><?= money_br($p['valor_total']) ?></td>
                                        <td><span class="<?= e(status_class($p['status'])) ?>"><?= e(status_nome($p['status'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        <?php elseif ($acao === 'sessoes'): ?>
            <?php include __DIR__ . '/sessoes.php'; ?>
        <?php elseif ($acao === 'pagamentos'): ?>
            <?php include __DIR__ . '/pagamentos.php'; ?>
        <?php elseif ($acao === 'pedidos'): ?>
            <?php include __DIR__ . '/pedidos.php'; ?>
        <?php elseif ($acao === 'mapa-assentos'): ?>
            <?php include __DIR__ . '/mapa-assentos.php'; ?>
        <?php elseif ($acao === 'usuarios'): ?>
            <?php include __DIR__ . '/usuarios.php'; ?>
        <?php elseif ($acao === 'webhook'): ?>
            <?php include __DIR__ . '/webhook.php'; ?>
        <?php elseif ($acao === 'whatsapp'): ?>
            <?php include __DIR__ . '/whatsapp.php'; ?>
        <?php endif; ?>
    </main>
</section>

<?php include __DIR__ . '/../footer.php'; ?>