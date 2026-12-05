<?php
require_once __DIR__ . '/config.php';

$usuario = require_login();

$stmt = db()->prepare(
    "SELECT p.*, s.filme, s.nome_evento, s.data, s.horario_inicio, s.local,
        (
            SELECT GROUP_CONCAT(pa.assento_numero ORDER BY pa.assento_numero SEPARATOR ',')
            FROM pedido_assentos pa
            WHERE pa.pedido_id = p.id
        ) AS assentos
     FROM pedidos_ingresso p
     INNER JOIN sessao_filme s ON s.id = p.sessao_id
     WHERE p.usuario_id = ?
     ORDER BY p.created_at DESC"
);
$stmt->execute([(int) $usuario['id']]);
$pedidos = $stmt->fetchAll();

include __DIR__ . '/header.php';
?>

<section class="split-header">
    <div class="page-title">
        <h1>Meus ingressos</h1>
        <p>Acompanhe seus pedidos e a confirmação do Pix.</p>
    </div>
    <a class="button" href="index.php">Comprar outro</a>
</section>

<?php if (!$pedidos): ?>
    <div class="empty">Você ainda não comprou ingressos.</div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Filme</th>
                    <th>Sessão</th>
                    <th>Assentos</th>
                    <th>Ingressos</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Pix</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pedidos as $pedido): ?>
                    <tr>
                        <td><strong><?= e($pedido['filme']) ?></strong></td>
                        <td><?= date_br($pedido['data']) ?> às <?= time_br($pedido['horario_inicio']) ?><br><span class="muted"><?= e($pedido['local']) ?></span></td>
                        <td><?= e(assentos_texto($pedido['assentos'] ?? null)) ?></td>
                        <td><?= (int) $pedido['quantidade'] ?></td>
                        <td><?= money_br($pedido['valor_total']) ?></td>
                        <td>
                            <span class="<?= e(status_class($pedido['status'])) ?>"><?= e(status_nome($pedido['status'])) ?></span>
                            <?php if ($pedido['status'] === 'pendente'): ?><br><span class="muted">Ainda não garantido</span><?php endif; ?>
                        </td>
                        <td><?= e($pedido['pix_codigo']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
