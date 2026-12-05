<?php
require_once __DIR__ . '/config.php';

$pdo = db();
$stmt = $pdo->query(
    "SELECT s.*,
        COALESCE(SUM(CASE WHEN p.status = 'pago' THEN p.quantidade ELSE 0 END), 0) AS reservados
     FROM sessao_filme s
     LEFT JOIN pedidos_ingresso p ON p.sessao_id = s.id
     WHERE s.ativo = 1
     GROUP BY s.id
     ORDER BY s.data ASC, s.horario_inicio ASC"
);
$sessoes = $stmt->fetchAll();

$totalSessoes = count($sessoes);
$totalVagas = 0;
foreach ($sessoes as $sessao) {
    $totalVagas += max(0, capacidade_sessao($sessao['capacidade']) - (int) $sessao['reservados']);
}

include __DIR__ . '/header.php';
?>

<section class="hero">
    <div>
        <h1>CineEtec</h1>
        <p>Veja as próximas sessões, escolha seus assentos e pague com Pix copia e cola para confirmar com a equipe.</p>
        <div class="actions">
            <a class="button" href="#filmes">Escolher sessão</a>
            <a class="button secondary" href="pedido.php">Consultar pedido</a>
            <a class="button secondary" href="login.php">Área admin</a>
        </div>
    </div>
    <div class="hero-stats">
        <div class="stat">
            <strong><?= $totalSessoes ?></strong>
            <span>sessões abertas</span>
        </div>
        <div class="stat">
            <strong><?= $totalVagas ?></strong>
            <span>vagas disponíveis</span>
        </div>
    </div>
</section>

<div class="split-header">
    <div id="filmes" class="page-title">
        <h1>Filmes em cartaz</h1>
        <p>O assento só fica garantido depois que o pagamento for confirmado como pago.</p>
    </div>
</div>

<?php if (!$sessoes): ?>
    <div class="empty">Nenhuma sessão cadastrada no momento.</div>
<?php else: ?>
    <section class="grid">
        <?php foreach ($sessoes as $sessao): ?>
            <?php
            $vagas = max(0, capacidade_sessao($sessao['capacidade']) - (int) $sessao['reservados']);
            $esgotado = $vagas <= 0;
            ?>
            <article class="movie-card">
                <div class="poster">
                    <?php if (!empty($sessao['cartaz_url'])): ?>
                        <img src="<?= e($sessao['cartaz_url']) ?>" alt="Cartaz do filme <?= e($sessao['filme']) ?>">
                    <?php else: ?>
                        <span class="poster-fallback"><?= e(mb_strtoupper(mb_substr($sessao['filme'], 0, 1))) ?></span>
                    <?php endif; ?>
                </div>
                <div class="movie-body">
                    <div>
                        <h2><?= e($sessao['filme']) ?></h2>
                        <p class="muted"><?= e($sessao['nome_evento']) ?> · <?= date_br($sessao['data']) ?> às <?= time_br($sessao['horario_inicio']) ?></p>
                    </div>
                    <div class="meta">
                        <?php if ($sessao['genero']): ?><span class="pill"><?= e($sessao['genero']) ?></span><?php endif; ?>
                        <?php if ($sessao['classificacao']): ?><span class="pill"><?= e($sessao['classificacao']) ?></span><?php endif; ?>
                        <?php if ($sessao['duracao']): ?><span class="pill"><?= e($sessao['duracao']) ?></span><?php endif; ?>
                    </div>
                    <?php if (!empty($sessao['descricao'])): ?>
                        <p><?= e($sessao['descricao']) ?></p>
                    <?php endif; ?>
                    <p class="muted"><?= e($sessao['local'] ?: 'Local a definir') ?> · <?= $vagas ?> vaga<?= $vagas === 1 ? '' : 's' ?></p>
                    <div class="card-footer">
                        <span class="price"><?= money_br($sessao['preco']) ?></span>
                        <?php if ($esgotado): ?>
                            <span class="button" aria-disabled="true">Esgotado</span>
                        <?php else: ?>
                            <a class="button" href="comprar.php?sessao=<?= (int) $sessao['id'] ?>">Escolher assento</a>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
