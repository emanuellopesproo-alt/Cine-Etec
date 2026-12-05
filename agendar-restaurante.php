<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/config.php';
require __DIR__ . '/vendor/phpmailer/phpmailer/src/Exception.php';
require __DIR__ . '/vendor/phpmailer/phpmailer/src/PHPMailer.php';
require __DIR__ . '/vendor/phpmailer/phpmailer/src/SMTP.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function field(array $data, string $key): string
{
    return trim((string)($data[$key] ?? ''));
}

function clean_text(string $value): string
{
    return trim(strip_tags($value));
}

function valid_date(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $timestamp = strtotime($date);

    return $timestamp !== false && date('Y-m-d', $timestamp) === $date;
}

function format_br_date(string $date): string
{
    $timestamp = strtotime($date);

    return $timestamp ? date('d/m/Y', $timestamp) : $date;
}

function people_count(string $value): int
{
    $count = (int)preg_replace('/\D+/', '', $value);

    return max(0, min(80, $count));
}

function send_restaurant_email(string $to, string $subject, string $body): array
{
    if (!ENABLE_EMAILS) {
        return [
            'sent' => false,
            'error' => 'Envio de e-mail desativado em config.php.',
        ];
    }

    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return [
            'sent' => false,
            'error' => 'Destinatário de e-mail inválido: ' . $to,
        ];
    }

    if (SMTP_HOST === '' || SMTP_USERNAME === '' || SMTP_PASSWORD === '') {
        return [
            'sent' => false,
            'error' => 'SMTP não configurado em config.php.',
        ];
    }

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->Port = SMTP_PORT;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->CharSet = 'UTF-8';

        if (SMTP_SECURE !== '') {
            $mail->SMTPSecure = SMTP_SECURE;
        }

        $mail->setFrom(MAIL_FROM, HOTEL_NAME);
        $mail->addAddress($to);
        $mail->addReplyTo(HOTEL_EMAIL, HOTEL_NAME);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->AltBody = $body;
        $mail->send();

        return [
            'sent' => true,
            'error' => '',
        ];
    } catch (Throwable $exception) {
        return [
            'sent' => false,
            'error' => $exception->getMessage(),
        ];
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, [
        'ok' => false,
        'message' => 'Use POST para enviar uma reserva do restaurante.',
    ]);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$rawInput = file_get_contents('php://input') ?: '';

if (stripos($contentType, 'application/json') !== false) {
    $data = json_decode($rawInput, true);

    if (!is_array($data)) {
        respond(400, [
            'ok' => false,
            'message' => 'Os dados enviados não estão em JSON válido.',
        ]);
    }
} else {
    $data = $_POST;
}

$nome = clean_text(field($data, 'nome'));
$telefone = clean_text(field($data, 'telefone'));
$dataReserva = field($data, 'data_reserva');
$servico = clean_text(field($data, 'servico'));
$pessoasQtd = (int)field($data, 'pessoas_qtd');
$observacoes = clean_text(field($data, 'observacoes'));
$allowedServices = ['Café da manhã', 'Almoço', 'Jantar'];

if ($nome === '' || $telefone === '' || $dataReserva === '' || $servico === '') {
    respond(422, [
        'ok' => false,
        'message' => 'Preencha nome, telefone, data e serviço.',
    ]);
}

if (!valid_date($dataReserva)) {
    respond(422, [
        'ok' => false,
        'message' => 'Informe uma data válida para o restaurante.',
    ]);
}

if ($dataReserva < date('Y-m-d')) {
    respond(422, [
        'ok' => false,
        'message' => 'A reserva do restaurante precisa ser para hoje ou uma data futura.',
    ]);
}

if (!in_array($servico, $allowedServices, true)) {
    respond(422, [
        'ok' => false,
        'message' => 'Escolha café da manhã, almoço ou jantar.',
    ]);
}

if ($pessoasQtd <= 0) {
    respond(422, [
        'ok' => false,
        'message' => 'Informe a quantidade de pessoas.',
    ]);
}

try {
    $orcamento = calcular_restaurante($servico, $pessoasQtd);
} catch (InvalidArgumentException $error) {
    respond(422, ['ok' => false, 'message' => $error->getMessage()]);
}
$valorPorPessoa = $orcamento['unidade'] === 'pessoa' ? $orcamento['preco'] : null;
$valorTotal = $orcamento['total'];
$observacoes = 'Tarifa: R$ ' . number_format($orcamento['preco'], 2, ',', '.') . '/' . $orcamento['unidade'] . '. ' . ($valorTotal === null ? 'Total a apurar pelo peso consumido. ' : '') . $observacoes;
$codigo = 'CR-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
$status = 'nova';
$criadoEm = date('Y-m-d H:i:s');
$conn = db_connect();

if (!$conn) {
    respond(500, [
        'ok' => false,
        'message' => db_error_message($conn),
    ]);
}

$stmt = mysqli_prepare(
    $conn,
    'INSERT INTO reservas_restaurante
        (codigo, status, nome, telefone, data_reserva, servico, pessoas_qtd, valor_por_pessoa, valor_total, observacoes, criado_em)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);

if (!$stmt) {
    $message = db_error_message($conn);
    mysqli_close($conn);
    respond(500, [
        'ok' => false,
        'message' => 'Erro ao preparar a reserva do restaurante: ' . $message,
    ]);
}

mysqli_stmt_bind_param(
    $stmt,
    'ssssssiddss',
    $codigo,
    $status,
    $nome,
    $telefone,
    $dataReserva,
    $servico,
    $pessoasQtd,
    $valorPorPessoa,
    $valorTotal,
    $observacoes,
    $criadoEm
);

if (!mysqli_stmt_execute($stmt)) {
    $message = mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);
    mysqli_close($conn);
    respond(500, [
        'ok' => false,
        'message' => 'Erro ao salvar a reserva do restaurante: ' . $message,
    ]);
}

mysqli_stmt_close($stmt);

$emailBody = implode("\n", [
    'Nova reserva do restaurante recebida pelo site.',
    '',
    'Código: ' . $codigo,
    'Nome: ' . $nome,
    'Telefone: ' . $telefone,
    'Data: ' . format_br_date($dataReserva),
    'Serviço: ' . $servico,
    'Pessoas: ' . $pessoasQtd,
    'Tarifa: R$ ' . number_format($orcamento['preco'], 2, ',', '.') . '/' . $orcamento['unidade'],
    'Valor total: ' . ($valorTotal === null ? 'A apurar pelo consumo' : 'R$ ' . number_format($valorTotal, 2, ',', '.')),
    'Observações: ' . ($observacoes !== '' ? $observacoes : 'Nenhuma'),
]);

$emailResult = send_restaurant_email(HOTEL_EMAIL, 'Nova reserva do restaurante - ' . $codigo, $emailBody);

mysqli_close($conn);

respond(201, [
    'ok' => true,
    'message' => 'Reserva do restaurante recebida.',
    'reserva' => [
        'id' => $codigo,
        'status' => $status,
        'nome' => $nome,
        'telefone' => $telefone,
        'data_reserva' => $dataReserva,
        'servico' => $servico,
        'pessoas_qtd' => $pessoasQtd,
        'valor_por_pessoa' => $valorPorPessoa,
        'valor_total' => $valorTotal,
    ],
    'email' => [
        'sent' => (bool)$emailResult['sent'],
        'error' => $emailResult['error'] ?? '',
    ],
]);
