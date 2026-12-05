<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

function webhook_response(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    webhook_response(405, ['ok' => false, 'error' => 'Método não permitido.']);
}

$expectedToken = env_value('CINE_PIX_WEBHOOK_TOKEN', PIX_WEBHOOK_TOKEN);
if ($expectedToken !== '') {
    $receivedToken = (string) ($_SERVER['HTTP_X_CINEETEC_TOKEN'] ?? $_POST['token'] ?? '');
    if (!hash_equals($expectedToken, $receivedToken)) {
        webhook_response(401, ['ok' => false, 'error' => 'Token inválido.']);
    }
} elseif (!is_local_environment()) {
    webhook_response(503, ['ok' => false, 'error' => 'Configure CINE_PIX_WEBHOOK_TOKEN para ativar o webhook em produção.']);
}

$raw = file_get_contents('php://input') ?: '';
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$txid = strtoupper(trim((string) (
    $data['txid']
    ?? $data['pix_txid']
    ?? $data['codigo_acesso']
    ?? $data['reference']
    ?? ''
)));
$status = strtolower(trim((string) ($data['status'] ?? $data['situacao'] ?? $data['state'] ?? '')));
$endToEndId = trim((string) ($data['endToEndId'] ?? $data['e2e'] ?? $data['e2e_id'] ?? ''));
$valorRecebido = parse_money((string) ($data['valor'] ?? $data['amount'] ?? $data['value'] ?? '0'));
$statusPago = in_array($status, ['pago', 'paid', 'confirmed', 'confirmado', 'concluida', 'concluída', 'completed'], true)
    || $endToEndId !== '';

if ($txid === '') {
    webhook_response(422, ['ok' => false, 'error' => 'TXID/código do pedido não informado.']);
}

if (!$statusPago) {
    webhook_response(202, ['ok' => true, 'message' => 'Evento recebido, mas ainda não representa pagamento confirmado.']);
}

$pdo = db();

try {
    $pdo->beginTransaction();

    $pedidoStmt = $pdo->prepare(
        'SELECT p.*, s.capacidade
         FROM pedidos_ingresso p
         INNER JOIN sessao_filme s ON s.id = p.sessao_id
         WHERE p.pix_txid = ? OR p.codigo_acesso = ?
         LIMIT 1
         FOR UPDATE'
    );
    $pedidoStmt->execute([$txid, $txid]);
    $pedido = $pedidoStmt->fetch();

    if (!$pedido) {
        throw new RuntimeException('Pedido não encontrado para o TXID informado.');
    }

    if ($pedido['status'] === 'pago') {
        $pdo->commit();
        webhook_response(200, ['ok' => true, 'message' => 'Pedido já estava pago.']);
    }

    if ($pedido['status'] === 'cancelado') {
        throw new RuntimeException('Pedido cancelado não pode ser confirmado automaticamente.');
    }

    if ($valorRecebido > 0 && $valorRecebido + 0.001 < (float) $pedido['valor_total']) {
        throw new RuntimeException('Valor recebido menor que o total do pedido.');
    }

    $sessaoLock = $pdo->prepare('SELECT id FROM sessao_filme WHERE id = ? FOR UPDATE');
    $sessaoLock->execute([(int) $pedido['sessao_id']]);

    $reservadosStmt = $pdo->prepare("SELECT COALESCE(SUM(quantidade), 0) FROM pedidos_ingresso WHERE sessao_id = ? AND id <> ? AND status = 'pago'");
    $reservadosStmt->execute([(int) $pedido['sessao_id'], (int) $pedido['id']]);
    $reservados = (int) $reservadosStmt->fetchColumn();

    if ($reservados + (int) $pedido['quantidade'] > capacidade_sessao($pedido['capacidade'])) {
        throw new RuntimeException('Sessão sem vagas suficientes para confirmar esse pedido.');
    }

    $assentos = assentos_pedido((int) $pedido['id']);
    if (!$assentos) {
        throw new RuntimeException('Pedido sem assentos escolhidos.');
    }

    $bloqueados = assentos_bloqueados_na_lista((int) $pedido['sessao_id'], $assentos);
    if ($bloqueados) {
        throw new RuntimeException('Assento(s) bloqueado(s) pela organizacao: ' . implode(', ', array_map('assento_label', $bloqueados)) . '.');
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
    $assentosStmt->execute([(int) $pedido['sessao_id'], (int) $pedido['id'], ...$assentos]);
    $conflitos = $assentosStmt->fetchAll(PDO::FETCH_COLUMN);

    if ($conflitos) {
        throw new RuntimeException('Assento(s) já pago(s): ' . implode(', ', array_map('assento_label', $conflitos)) . '.');
    }

    $codigoPix = $endToEndId !== '' ? $endToEndId : (string) $pedido['pix_codigo'];
    $update = $pdo->prepare('UPDATE pedidos_ingresso SET status = ?, pix_codigo = ? WHERE id = ?');
    $update->execute(['pago', $codigoPix, (int) $pedido['id']]);

    $pdo->commit();
    webhook_response(200, ['ok' => true, 'message' => 'Pagamento confirmado automaticamente.', 'pedido_id' => (int) $pedido['id']]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    webhook_response(422, ['ok' => false, 'error' => $exception->getMessage()]);
}
