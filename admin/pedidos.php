<?php
require_once __DIR__ . '/../config.php';
require_admin();

$filtroStatus = (string) ($_GET['status'] ?? '');
$filtroSessao = (int) ($_GET['sessao_id'] ?? 0);
$filtroBusca = trim((string) ($_GET['busca'] ?? ''));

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

$sessoes = db()->query(
    "SELECT s.* FROM sessao_filme s ORDER BY s.data DESC"
)->fetchAll();

$pedidosFiltrados = array_values(array_filter($pedidos, static function (array $p) use ($filtroStatus, $filtroSessao, $filtroBusca): bool {
    if ($filtroStatus !== '' && $p['status'] !== $filtroStatus) {
        return false;
    }
    if ($filtroSessao > 0 && (int) $p['sessao_id'] !== $filtroSessao) {
        return false;
    }
    if ($filtroBusca !== '') {
        $haystack = mb_strtolower(implode(' ', [
            $p['comprador_nome'] ?? '',
            $p['email'] ?? '',
            $p['filme'] ?? '',
            $p['pix_codigo'] ?? '',
            $p['codigo_acesso'] ?? '',
            $p['pix_txid'] ?? '',
            $p['assentos'] ?? '',
            assentos_texto($p['assentos'] ?? null),
        ]));
        if (!str_contains($haystack, mb_strtolower($filtroBusca))) {
            return false;
        }
    }
    return true;
}));
?>

<section class="split-header">
    <div class="page-title">
        <h1>Todos os Pedidos</h1>
        <p>Consulte todos os pedidos de ingressos.</p>
    </div>
</section>

<form class="filter-bar" method="get" action="admin/index.php">
    <input type="hidden" name="acao" value="pedidos">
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
            <?php foreach ($sessoes as $s): ?>
                <option value="<?= (int) $s['id'] ?>" <?= $filtroSessao === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['filme']) ?> - <?= date_br($s['data']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <div class="filter-actions">
        <button type="submit">Filtrar</button>
        <a class="button secondary" href="admin/index.php?acao=pedidos">Limpar</a>
    </div>
</form>

<div class="panel">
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
                        <th>Código</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pedidosFiltrados as $p): ?>
                        <?php
                        $nome = $p['comprador_nome'] ?: ($p['email'] ?? 'Comprador');
                        $curso = $p['comprador_curso'] ?: ($p['usuario_curso'] ?? '');
                        ?>
                        <tr>
                            <td><strong><?= e($nome) ?></strong><br><span class="muted"><?= e(curso_nome((string) $curso)) ?> - <?= e(ano_nome($p['comprador_ano'] ?? $p['ano'] ?? null)) ?></span></td>
                            <td><?= e($p['filme']) ?><br><span class="muted"><?= date_br($p['data']) ?> às <?= time_br($p['horario_inicio']) ?></span></td>
                            <td><?= e(assentos_texto($p['assentos'] ?? null)) ?></td>
                            <td><?= (int) $p['quantidade'] ?></td>
                            <td><?= money_br($p['valor_total']) ?></td>
                            <td><small><?= e($p['codigo_acesso'] ?? 'N/A') ?></small></td>
                            <td><span class="<?= e(status_class($p['status'])) ?>"><?= e(status_nome($p['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>