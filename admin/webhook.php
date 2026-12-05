<?php
require_once __DIR__ . '/../config.php';
require_admin();

$webhookUrl = is_local_environment() ? '' : (is_https_request() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/pix-webhook.php';
$tokenAtual = env_value('CINE_PIX_WEBHOOK_TOKEN', PIX_WEBHOOK_TOKEN);

// Gerar token se vazio
if ($tokenAtual === '' && !is_local_environment()) {
    $tokenAtual = bin2hex(random_bytes(24));
}

// Simular webhook para teste
$resultadoTeste = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'testar_webhook') {
    $testTxid = trim((string) ($_POST['test_txid'] ?? ''));
    if ($testTxid !== '') {
        $ch = curl_init($webhookUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'txid' => $testTxid,
                'status' => 'pago',
                'e2e' => 'E2E' . date('Ymd') . bin2hex(random_bytes(8)),
                'valor' => (float) ($_POST['test_valor'] ?? 0),
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-CineEtec-Token: ' . $tokenAtual,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            $resultadoTeste = ['ok' => false, 'message' => 'Erro de conexão: ' . $error];
        } else {
            $data = json_decode($response, true);
            $resultadoTeste = [
                'ok' => $httpCode >= 200 && $httpCode < 300,
                'message' => 'HTTP ' . $httpCode . ': ' . ($data['message'] ?? $data['error'] ?? $response),
                'raw' => $response,
            ];
        }
    }
}

// Estatísticas de pedidos
$pagosAuto = db()->query(
    "SELECT COUNT(*) FROM pedidos_ingresso WHERE status = 'pago' AND updated_at > created_at"
)->fetchColumn();

$pendentes = db()->query(
    "SELECT COUNT(*) FROM pedidos_ingresso WHERE status = 'pendente'"
)->fetchColumn();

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
                <li><a href="<?= e(app_path('admin/index.php')) ?>">📊 Voltar ao Painel</a></li>
            </ul>
        </nav>
    </aside>

    <main class="admin-content">
        <section class="split-header">
            <div class="page-title">
                <h1>🔗 Webhook Pix</h1>
                <p>Configure a notificação automática de pagamentos.</p>
            </div>
        </section>

        <!-- Cards de status -->
        <section class="summary-grid">
            <article class="summary-card accent-success">
                <span>✅ Pagos</span>
                <strong><?= (int) $pagosAuto ?></strong>
                <small>confirmados automaticamente</small>
            </article>
            <article class="summary-card accent-warning">
                <span>⏳ Pendentes</span>
                <strong><?= (int) $pendentes ?></strong>
                <small>aguardando confirmação</small>
            </article>
            <article class="summary-card <?= $tokenAtual !== '' ? 'accent-success' : 'accent-warning' ?>">
                <span>🔑 Token</span>
                <strong><?= $tokenAtual !== '' ? 'Configurado' : 'Não configurado' ?></strong>
                <small>protege o webhook contra acesso não autorizado</small>
            </article>
        </section>

        <!-- Configuração -->
        <div class="panel">
            <h2>⚙️ Configuração do Webhook</h2>
            <?php if (is_local_environment()): ?>
                <div class="flash warning">
                    ⚠️ Ambiente local detectado. O webhook só funcionará em produção ou com ferramentas como <strong>ngrok</strong>.
                </div>
            <?php endif; ?>

            <div class="summary-line">
                <span>URL do Webhook</span>
                <strong><code><?= e($webhookUrl ?: 'Indisponível em ambiente local') ?></code></strong>
            </div>
            <div class="summary-line">
                <span>Método</span>
                <strong>POST</strong>
            </div>
            <div class="summary-line">
                <span>Token de autenticação</span>
                <strong><code><?= e($tokenAtual ?: 'Vazio - configure em config.php') ?></code></strong>
            </div>

            <p class="mt-22"><strong>Como configurar:</strong></p>
            <ol style="display:grid;gap:8px;margin:8px 0 0;padding-left:20px;line-height:1.6">
                <li>Defina o token no arquivo <strong>config.php</strong>: <code>const PIX_WEBHOOK_TOKEN = '<?= bin2hex(random_bytes(12)) ?>';</code> (gere um token único)</li>
                <li>Configure no seu sistema de Pix (Mercado Pago, PagSeguro, etc) a URL do webhook acima</li>
                <li>O webhook receberá notificações POST e confirmará os pagamentos automaticamente</li>
                <li>Você também pode chamar o webhook manualmente pelo botão abaixo para testar</li>
            </ol>
        </div>

        <!-- Teste manual do webhook -->
        <div class="panel" id="teste">
            <h2>🧪 Testar Webhook</h2>
            <p class="muted">Simule uma notificação de pagamento para testar se o webhook está funcionando.</p>

            <?php if ($resultadoTeste): ?>
                <div class="flash <?= $resultadoTeste['ok'] ? 'success' : 'warning' ?>">
                    <strong><?= $resultadoTeste['ok'] ? '✅ Webhook respondeu OK!' : '❌ Falha no teste' ?></strong><br>
                    <?= e($resultadoTeste['message']) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(app_path('admin/index.php?acao=webhook')) ?>#teste">
                <?= csrf_field() ?>
                <input type="hidden" name="acao" value="testar_webhook">
                <div class="form-row">
                    <label>
                        TXID / Código do Pedido *
                        <input type="text" name="test_txid" placeholder="Ex: CINE-ABC123" required>
                    </label>
                    <label>
                        Valor (opcional)
                        <input type="text" name="test_valor" placeholder="Ex: 25.00">
                    </label>
                </div>
                <div class="actions">
                    <button type="submit">🔬 Testar Webhook</button>
                </div>
            </form>
        </div>

        <!-- Como integrar -->
        <div class="panel">
            <h2>📖 Exemplo de integração</h2>
            <p class="muted">Exemplo de como notificar o webhook via cURL ou qualquer sistema:</p>
            <pre style="background:#1a1a2e;color:#b8e6c8;padding:16px;border-radius:8px;overflow-x:auto;font-size:0.85rem;line-height:1.5">
<code>curl -X POST "<?= e($webhookUrl ?: 'https://seudominio.com/pix-webhook.php') ?>" \
  -H "Content-Type: application/json" \
  -H "X-CineEtec-Token: <?= e($tokenAtual ?: 'SEU_TOKEN') ?>" \
  -d '{
    "txid": "CINE-ABC123",
    "status": "pago",
    "e2e": "E2E2025010112345678",
    "valor": 25.00
  }'</code>
            </pre>
        </div>
    </main>
</section>

<?php include __DIR__ . '/../footer.php'; ?>