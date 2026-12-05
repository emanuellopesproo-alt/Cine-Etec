<?php
require_once __DIR__ . '/config.php';

$codigo = strtoupper(trim((string) ($_GET['codigo'] ?? $_POST['codigo'] ?? '')));
$pedido = null;
$erroConsulta = '';

if ($codigo !== '') {
    $stmt = db()->prepare(
        "SELECT p.*, s.filme, s.nome_evento, s.data, s.horario_inicio, s.horario_termino, s.local,
            (
                SELECT GROUP_CONCAT(pa.assento_numero ORDER BY pa.assento_numero SEPARATOR ',')
                FROM pedido_assentos pa
                WHERE pa.pedido_id = p.id
            ) AS assentos
         FROM pedidos_ingresso p
         INNER JOIN sessao_filme s ON s.id = p.sessao_id
         WHERE p.codigo_acesso = ?
         LIMIT 1"
    );
    $stmt->execute([$codigo]);
    $pedido = $stmt->fetch() ?: null;

    if (!$pedido) {
        $erroConsulta = 'Pedido não encontrado. Confira o código e tente novamente.';
    }
}

include __DIR__ . '/header.php';
?>

<?php if (!$pedido): ?>
    <section class="auth-layout">
        <div class="panel lookup-card">
            <h1>Consultar pedido</h1>
            <p class="muted">Digite o código recebido depois da compra para acompanhar o status do pagamento.</p>

            <?php if ($erroConsulta): ?>
                <div class="flash warning"><?= e($erroConsulta) ?></div>
            <?php endif; ?>

            <form method="get">
                <label>
                    Código do pedido
                    <input name="codigo" value="<?= e($codigo) ?>" placeholder="Ex: A1B2C3D4E5" required autocomplete="off">
                </label>
                <button type="submit">Consultar</button>
            </form>
        </div>

        <aside class="panel">
            <h2>Onde encontro?</h2>
            <p class="muted">O código aparece na tela logo depois que você envia o pagamento para verificação.</p>
            <a class="button secondary" href="index.php">Ver sessões</a>
        </aside>
    </section>
<?php else: ?>
<section class="auth-layout">
    <div class="panel">
        <h1>Status do pedido</h1>
        <p class="muted">Acompanhe aqui a confirmação do pagamento e a garantia dos assentos.</p>

        <div class="summary-line"><span>Código</span><strong><?= e($pedido['codigo_acesso']) ?></strong></div>
        <div class="summary-line"><span>Status</span><strong><span class="<?= e(status_class($pedido['status'])) ?>"><?= e(status_nome($pedido['status'])) ?></span></strong></div>
        <div class="summary-line"><span>Nome</span><strong><?= e($pedido['comprador_nome'] ?: 'Nao informado') ?></strong></div>
        <div class="summary-line"><span>Telefone</span><strong><?= e(telefone_formatado($pedido['comprador_telefone'] ?? '')) ?></strong></div>
        <div class="summary-line"><span>Curso</span><strong><?= e(curso_nome((string) $pedido['comprador_curso'])) ?></strong></div>
        <div class="summary-line"><span>Ano</span><strong><?= e(ano_nome($pedido['comprador_ano'] ?? null)) ?></strong></div>
        <div class="summary-line"><span>Filme</span><strong><?= e($pedido['filme']) ?></strong></div>
        <div class="summary-line"><span>Sessão</span><strong><?= date_br($pedido['data']) ?> às <?= time_br($pedido['horario_inicio']) ?></strong></div>
        <div class="summary-line"><span>Assentos</span><strong><?= e(assentos_texto($pedido['assentos'] ?? null)) ?></strong></div>
        <div class="summary-line"><span>Total</span><strong><?= money_br($pedido['valor_total']) ?></strong></div>
        <div class="summary-line"><span>TXID Pix</span><strong><?= e($pedido['pix_txid'] ?: ($pedido['codigo_acesso'] ?? '')) ?></strong></div>

        <?php if ($pedido['status'] === 'pendente'): ?>
            <p class="muted">Importante: esse pedido ainda não garante os assentos. A garantia acontece quando o admin conferir o Pix e marcar como pago.</p>
        <?php elseif ($pedido['status'] === 'pago'): ?>
            <p class="muted">Pagamento confirmado. Seus assentos estão garantidos.</p>
        <?php else: ?>
            <p class="muted">Esse pedido foi cancelado. Fale com a organização se precisar revisar.</p>
        <?php endif; ?>
    </div>

    <aside class="panel">
        <h2>Acompanhar depois</h2>
        <p class="muted">Guarde este código para consultar o status do pedido.</p>
        <div class="pix-key"><?= e($pedido['codigo_acesso']) ?></div>
        <a class="button secondary" href="index.php">Ver outras sessões</a>
    </aside>
</section>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
