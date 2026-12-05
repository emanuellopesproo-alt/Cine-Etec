<?php
require_once __DIR__ . '/../config.php';
require_admin();

$whatsappUrl = app_path('admin/index.php?acao=whatsapp');

$pedidosComTelefone = db()->query(
    "SELECT p.id, p.comprador_nome, p.comprador_telefone, p.valor_total, p.status, p.codigo_acesso, p.created_at,
            s.filme, s.data, s.horario_inicio,
            (
                SELECT GROUP_CONCAT(pa.assento_numero ORDER BY pa.assento_numero SEPARATOR ',')
                FROM pedido_assentos pa
                WHERE pa.pedido_id = p.id
            ) AS assentos
     FROM pedidos_ingresso p
     INNER JOIN sessao_filme s ON s.id = p.sessao_id
     WHERE p.comprador_telefone IS NOT NULL AND p.comprador_telefone != ''
     ORDER BY p.created_at DESC
     LIMIT 20"
)->fetchAll();
?>

<section class="split-header">
    <div class="page-title">
        <h1>WhatsApp</h1>
        <p>Clique no botão para abrir o WhatsApp Web ou o app no celular com a mensagem pronta.</p>
    </div>
</section>

<div class="admin-layout-inner">
    <div class="panel">
        <h2>📱 Enviar mensagem para comprador</h2>
        <p class="muted">O botão abre o WhatsApp Web (PC) ou o aplicativo (celular) com a mensagem já preenchida.</p>

        <?php if (!$pedidosComTelefone): ?>
            <div class="empty">Nenhum pedido com telefone cadastrado.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Comprador</th>
                            <th>Telefone</th>
                            <th>Filme</th>
                            <th>Status</th>
                            <th>Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pedidosComTelefone as $pedido): ?>
                            <?php
                            $mensagem = whatsapp_mensagem_pedido($pedido);
                            $link = whatsapp_web_url($pedido['comprador_telefone'], $mensagem);
                            ?>
                            <tr>
                                <td><strong><?= e($pedido['comprador_nome'] ?: 'N/A') ?></strong></td>
                                <td>📞 <?= e(telefone_formatado($pedido['comprador_telefone'])) ?></td>
                                <td><?= e($pedido['filme']) ?><br><span class="muted"><?= date_br($pedido['data']) ?></span></td>
                                <td><span class="<?= e(status_class($pedido['status'])) ?>"><?= e(status_nome($pedido['status'])) ?></span></td>
                                <td>
                                    <a class="button" href="<?= e($link) ?>" target="_blank" title="Abrir WhatsApp com a mensagem pronta">
                                        💬 Enviar WhatsApp
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h2>✏️ Envio manual</h2>
        <p class="muted">Digite o telefone e a mensagem. O botão abre o WhatsApp Web (PC) ou o app (celular).</p>

        <form method="get" action="" id="manual-whatsapp">
            <label>
                Telefone (com DDD, ex: 11999999999)
                <input type="tel" id="manual-telefone" placeholder="11999999999" required>
            </label>
            <label>
                Mensagem
                <textarea id="manual-mensagem" rows="4" placeholder="Digite sua mensagem..." required></textarea>
            </label>
            <div class="actions">
                <button type="button" class="button" id="manual-whatsapp-btn">💬 Abrir WhatsApp</button>
            </div>
        </form>
    </div>

    <div class="panel">
        <h2>💡 Sobre o WhatsApp</h2>
        <div class="summary-line">
            <span>📱 No celular</span>
            <strong>O link abre direto no app do WhatsApp</strong>
        </div>
        <div class="summary-line">
            <span>💻 No PC</span>
            <strong>Abre o WhatsApp Web no navegador</strong>
        </div>
        <div class="summary-line">
            <span>🔒 Mensagem automática</span>
            <strong>Já vem preenchida com os dados do pedido</strong>
        </div>
        <p class="muted mt-22">O envio automático via API foi removido — agora o botão amarelo abre o WhatsApp diretamente, mais simples e confiável.</p>
    </div>
</div>

<script>
document.getElementById('manual-whatsapp-btn')?.addEventListener('click', function() {
    const tel = document.getElementById('manual-telefone').value.replace(/\D/g, '');
    const msg = encodeURIComponent(document.getElementById('manual-mensagem').value.trim());
    if (tel && msg) {
        window.open('https://wa.me/55' + tel + '?text=' + msg, '_blank');
    } else {
        alert('Preencha o telefone e a mensagem.');
    }
});
</script>