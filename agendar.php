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

function cpf_digits(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?: '';
}

function valid_cpf(string $value): bool
{
    $cpf = cpf_digits($value);

    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }

    for ($digit = 9; $digit < 11; $digit++) {
        $sum = 0;

        for ($index = 0; $index < $digit; $index++) {
            $sum += (int)$cpf[$index] * (($digit + 1) - $index);
        }

        $remainder = (($sum * 10) % 11) % 10;

        if ((int)$cpf[$digit] !== $remainder) {
            return false;
        }
    }

    return true;
}

function guest_count(string $value): int
{
    $count = (int)preg_replace('/\D+/', '', $value);

    return max(1, min(20, $count));
}

function date_diff_days(string $start, string $end): int
{
    $startDate = new DateTimeImmutable($start);
    $endDate = new DateTimeImmutable($end);

    return (int)$startDate->diff($endDate)->days;
}


function format_br_date(string $date): string
{
    $timestamp = strtotime($date);

    return $timestamp ? date('d/m/Y', $timestamp) : $date;
}

function send_reservation_email(string $to, string $subject, string $body): array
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

function update_email_status($conn, string $codigo, bool $hotelSent, bool $clientSent, string $error): void
{
    $hotelValue = $hotelSent ? 1 : 0;
    $clientValue = $clientSent ? 1 : 0;
    $sentAt = ($hotelSent || $clientSent) ? date('Y-m-d H:i:s') : null;

    $stmt = mysqli_prepare(
        $conn,
        'UPDATE reservas
         SET email_hotel_enviado = ?, email_cliente_enviado = ?, email_enviado_em = ?, email_erro = ?, atualizado_em = NOW()
         WHERE codigo = ?'
    );

    if (!$stmt) {
        return;
    }

    mysqli_stmt_bind_param($stmt, 'iisss', $hotelValue, $clientValue, $sentAt, $error, $codigo);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function create_pix_payment(string $codigo, string $nome, string $email, string $cpf, float $amount): array
{
    if (MERCADO_PAGO_ACCESS_TOKEN === '') {
        return create_manual_pix_payment($codigo, $amount);
    }

    if (!function_exists('curl_init')) {
        return [
            'created' => false,
            'error' => 'Extensão cURL do PHP não está habilitada.',
        ];
    }

    $nameParts = preg_split('/\s+/', trim($nome));
    $firstName = $nameParts[0] ?? $nome;
    $lastName = count($nameParts) > 1 ? implode(' ', array_slice($nameParts, 1)) : '-';
    $payload = [
        'transaction_amount' => $amount,
        'description' => HOTEL_NAME . ' - Reserva ' . $codigo,
        'payment_method_id' => MERCADO_PAGO_PAYMENT_METHOD,
        'external_reference' => $codigo,
        'payer' => [
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'identification' => [
                'type' => 'CPF',
                'number' => cpf_digits($cpf),
            ],
        ],
    ];

    $curl = curl_init('https://api.mercadopago.com/v1/payments');
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . MERCADO_PAGO_ACCESS_TOKEN,
            'X-Idempotency-Key: ' . $codigo,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => 25,
    ]);

    $rawResponse = curl_exec($curl);
    $curlError = curl_error($curl);
    $statusCode = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($rawResponse === false) {
        return [
            'created' => false,
            'error' => 'Erro cURL: ' . $curlError,
        ];
    }

    $response = json_decode((string)$rawResponse, true);

    if (!is_array($response)) {
        return [
            'created' => false,
            'error' => 'Resposta inválida do Mercado Pago.',
        ];
    }

    if ($statusCode < 200 || $statusCode >= 300) {
        $message = $response['message'] ?? $response['error'] ?? 'Erro ao criar pagamento Pix.';

        return [
            'created' => false,
            'error' => $message,
            'raw' => $response,
        ];
    }

    $transactionData = $response['point_of_interaction']['transaction_data'] ?? [];

    return [
        'created' => true,
        'id' => (string)($response['id'] ?? ''),
        'status' => (string)($response['status'] ?? ''),
        'qr_code' => (string)($transactionData['qr_code'] ?? ''),
        'qr_code_base64' => (string)($transactionData['qr_code_base64'] ?? ''),
        'ticket_url' => (string)($transactionData['ticket_url'] ?? ''),
        'raw' => $response,
    ];
}

function emv_field(string $id, string $value): string
{
    return $id . str_pad((string)strlen($value), 2, '0', STR_PAD_LEFT) . $value;
}

function pix_text(string $value, int $maxLength): string
{
    $normalized = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    $normalized = $normalized === false ? $value : $normalized;
    $normalized = strtoupper(preg_replace('/[^A-Z0-9 $%*+\-.\/:]/', '', $normalized) ?? '');

    return substr($normalized, 0, $maxLength);
}

function pix_crc16(string $payload): string
{
    $crc = 0xFFFF;
    $length = strlen($payload);

    for ($index = 0; $index < $length; $index++) {
        $crc ^= ord($payload[$index]) << 8;

        for ($bit = 0; $bit < 8; $bit++) {
            if (($crc & 0x8000) !== 0) {
                $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
            } else {
                $crc = ($crc << 1) & 0xFFFF;
            }
        }
    }

    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

function create_manual_pix_payload(string $codigo, float $amount): string
{
    $merchantAccountInfo = emv_field('00', 'BR.GOV.BCB.PIX')
        . emv_field('01', trim(MANUAL_PIX_KEY))
        . emv_field('02', 'Reserva ' . $codigo);
    $txid = pix_text(str_replace('-', '', $codigo), 25);
    $additionalData = emv_field('05', $txid);
    $payload = emv_field('00', '01')
        . emv_field('01', '11')
        . emv_field('26', $merchantAccountInfo)
        . emv_field('52', '0000')
        . emv_field('53', '986')
        . emv_field('54', number_format($amount, 2, '.', ''))
        . emv_field('58', 'BR')
        . emv_field('59', pix_text(MANUAL_PIX_RECEIVER_NAME, 25))
        . emv_field('60', pix_text(MANUAL_PIX_RECEIVER_CITY, 15))
        . emv_field('62', $additionalData)
        . '6304';

    return $payload . pix_crc16($payload);
}

function create_manual_pix_payment(string $codigo, float $amount): array
{
    if (MANUAL_PIX_KEY === '') {
        return [
            'created' => false,
            'provider' => 'manual_pix',
            'error' => 'Chave Pix manual não configurada em config.php.',
        ];
    }

    $payload = create_manual_pix_payload($codigo, $amount);

    return [
        'created' => true,
        'provider' => 'manual_pix',
        'id' => $codigo,
        'status' => 'manual_aguardando_pagamento',
        'qr_code' => $payload,
        'qr_code_base64' => '',
        'ticket_url' => '',
        'error' => '',
    ];
}

function update_payment_status($conn, string $codigo, array $payment): void
{
    $provider = (string)($payment['provider'] ?? 'mercado_pago');
    $paymentId = (string)($payment['id'] ?? '');
    $status = (string)($payment['status'] ?? '');
    $qrCode = (string)($payment['qr_code'] ?? '');
    $qrCodeBase64 = (string)($payment['qr_code_base64'] ?? '');
    $ticketUrl = (string)($payment['ticket_url'] ?? '');
    $error = (string)($payment['error'] ?? '');
    $createdAt = !empty($payment['created']) ? date('Y-m-d H:i:s') : null;

    $stmt = mysqli_prepare(
        $conn,
        'UPDATE reservas
         SET pagamento_provedor = ?, pagamento_id = ?, pagamento_status = ?,
             pagamento_qr_code = ?, pagamento_qr_code_base64 = ?, pagamento_url = ?,
             pagamento_erro = ?, pagamento_criado_em = ?, atualizado_em = NOW()
         WHERE codigo = ?'
    );

    if (!$stmt) {
        return;
    }

    mysqli_stmt_bind_param(
        $stmt,
        'sssssssss',
        $provider,
        $paymentId,
        $status,
        $qrCode,
        $qrCodeBase64,
        $ticketUrl,
        $error,
        $createdAt,
        $codigo
    );
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, [
        'ok' => false,
        'message' => 'Use POST para enviar uma solicitação de reserva.',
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
$email = clean_text(field($data, 'email'));
$cpf = clean_text(field($data, 'cpf'));
$checkin = field($data, 'checkin');
$checkout = field($data, 'checkout');
$hospedesQtd = (int)field($data, 'hospedes');
$hospedes = $hospedesQtd === 1 ? '1 hóspede' : $hospedesQtd . ' hóspedes';
$tipo = clean_text(field($data, 'tipo'));
$observacoes = clean_text(field($data, 'observacoes'));
$interesses = $data['interesses'] ?? ($data['interesses[]'] ?? []);

if (is_string($interesses)) {
    $interesses = [$interesses];
}

if (!is_array($interesses)) {
    $interesses = [];
}

$interesses = array_values(array_filter(array_map(
    static fn($item): string => clean_text((string)$item),
    $interesses
)));

$required = [
    'nome' => $nome,
    'telefone' => $telefone,
    'email' => $email,
    'cpf' => $cpf,
    'checkin' => $checkin,
    'checkout' => $checkout,
    'hospedes' => $hospedes,
    'tipo' => $tipo,
];

foreach ($required as $label => $value) {
    if ($value === '') {
        respond(422, [
            'ok' => false,
            'message' => "Preencha o campo obrigatório: {$label}.",
        ]);
    }
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, [
        'ok' => false,
        'message' => 'Informe um e-mail válido.',
    ]);
}

if (!valid_cpf($cpf)) {
    respond(422, [
        'ok' => false,
        'message' => 'Informe um CPF válido para gerar o pagamento.',
    ]);
}

if (!valid_date($checkin) || !valid_date($checkout)) {
    respond(422, [
        'ok' => false,
        'message' => 'Informe datas válidas para check-in e check-out.',
    ]);
}

if ($checkin < date('Y-m-d')) {
    respond(422, [
        'ok' => false,
        'message' => 'O check-in precisa ser hoje ou uma data futura.',
    ]);
}

$today = new DateTimeImmutable('today');
$nextYear = (int)$today->format('Y') + 1;
$month = (int)$today->format('m');
$lastDay = (int)$today->setDate($nextYear, $month, 1)->format('t');
$bookingLimit = $today->setDate($nextYear, $month, min((int)$today->format('d'), $lastDay))->format('Y-m-d');
if ($checkin > $bookingLimit) {
    respond(422, [
        'ok' => false,
        'message' => 'A entrada pode ser reservada com até 1 ano de antecedência, até ' . format_br_date($bookingLimit) . '.',
    ]);
}

if ($checkout < $checkin || ($checkout === $checkin && $tipo !== 'Sem hospedagem')) {
    respond(422, [
        'ok' => false,
        'message' => 'O check-out precisa ser posterior ao check-in.',
    ]);
}

$diarias = date_diff_days($checkin, $checkout);
try {
    $quantidades = $data['quantidades'] ?? [];
    if (!is_array($quantidades)) throw new InvalidArgumentException('Quantidades inválidas.');
    if ($interesses && !$quantidades) throw new InvalidArgumentException('Atualize a página e selecione os serviços na tabela atual.');
    $orcamento = calcular_reserva($tipo, $hospedesQtd, $diarias, $quantidades);
} catch (InvalidArgumentException $error) {
    respond(422, ['ok' => false, 'message' => $error->getMessage()]);
}
$interesses = $orcamento['itens'];
$atividadesQtd = array_sum(array_map('intval', $quantidades));
$valorDiarias = $orcamento['estadia'];
$valorAtividades = $orcamento['servicos'];
$valorTotal = $orcamento['total'];
$valorOrcamento = $valorTotal;
$orcamentoObservacoes = $tipo . '; ' . $diarias . ' noite(s). Hospedagem por acomodação; serviços conforme quantidades selecionadas. ' . implode('; ', $interesses);
if ($orcamento['consulta']) $orcamentoObservacoes .= ' Proposta sujeita à confirmação de capacidade, duração e disponibilidade; sem cobrança automática.';

$conn = db_connect();

if (!$conn) {
    respond(500, [
        'ok' => false,
        'message' => db_error_message($conn),
    ]);
}

$codigo = 'CP-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
$status = 'nova';
$criadoEm = date('Y-m-d H:i:s');
$interessesJson = json_encode($interesses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$sql = "
    INSERT INTO reservas (
        codigo, status, nome, telefone, email, cpf, checkin, checkout,
        diarias, hospedes_qtd, hospedes, tipo, interesses, observacoes,
        valor_orcamento, valor_diarias, valor_atividades, valor_total,
        atividades_qtd, orcamento_observacoes, criado_em
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    $message = db_error_message($conn);
    mysqli_close($conn);
    respond(500, [
        'ok' => false,
        'message' => 'Erro ao preparar a reserva: ' . $message,
    ]);
}

mysqli_stmt_bind_param(
    $stmt,
    'ssssssssiissssddddiss',
    $codigo,
    $status,
    $nome,
    $telefone,
    $email,
    $cpf,
    $checkin,
    $checkout,
    $diarias,
    $hospedesQtd,
    $hospedes,
    $tipo,
    $interessesJson,
    $observacoes,
    $valorOrcamento,
    $valorDiarias,
    $valorAtividades,
    $valorTotal,
    $atividadesQtd,
    $orcamentoObservacoes,
    $criadoEm
);

if (!mysqli_stmt_execute($stmt)) {
    $message = mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);
    mysqli_close($conn);
    respond(500, [
        'ok' => false,
        'message' => 'Erro ao salvar a reserva: ' . $message,
    ]);
}

mysqli_stmt_close($stmt);

$paymentResult = $orcamento['consulta']
    ? ['created' => false, 'status' => 'aguardando_orcamento', 'error' => 'A equipe confirmará as condições antes do pagamento.']
    : create_pix_payment($codigo, $nome, $email, $cpf, (float)$valorTotal);
update_payment_status($conn, $codigo, $paymentResult);

$interestText = $interesses === [] ? 'A definir' : implode(', ', $interesses);

$hotelBody = implode("\n", [
    'Nova solicitação de reserva recebida pelo site.',
    '',
    'Código: ' . $codigo,
    'Nome: ' . $nome,
    'Telefone: ' . $telefone,
    'E-mail: ' . ($email !== '' ? $email : 'Não informado'),
    'Check-in: ' . format_br_date($checkin),
    'Check-out: ' . format_br_date($checkout),
    'Hóspedes: ' . $hospedes,
    'Tipo de estadia: ' . $tipo,
    'Interesses: ' . $interestText,
    'Diárias: ' . $diarias,
    'Atividades cobradas: ' . $atividadesQtd,
    'Valor das diárias: R$ ' . number_format($valorDiarias, 2, ',', '.'),
    'Valor das atividades: R$ ' . number_format($valorAtividades, 2, ',', '.'),
    'Valor total: R$ ' . number_format($valorTotal, 2, ',', '.'),
    'Pagamento Pix: ' . (!empty($paymentResult['created']) ? 'gerado' : 'não gerado'),
    'Status do pagamento: ' . ($paymentResult['status'] ?? 'sem status'),
    'Observações: ' . ($observacoes !== '' ? $observacoes : 'Nenhuma'),
]);

$clientBody = implode("\n", [
    'Olá, ' . $nome . '!',
    '',
    'Recebemos sua solicitação de reserva no ' . HOTEL_NAME . '.',
    '',
    'Código: ' . $codigo,
    'Check-in: ' . format_br_date($checkin),
    'Check-out: ' . format_br_date($checkout),
    'Hóspedes: ' . $hospedes,
    'Interesses: ' . $interestText,
    'Valor total estimado: R$ ' . number_format($valorTotal, 2, ',', '.'),
    '',
    'Nossa equipe vai analisar a disponibilidade e retornar com os próximos passos.',
]);

$hotelEmailResult = send_reservation_email(HOTEL_EMAIL, 'Nova reserva - ' . $codigo, $hotelBody);
$clientEmailResult = ['sent' => false, 'error' => 'Cliente não informou e-mail.'];

if ($email !== '') {
    $clientEmailResult = send_reservation_email($email, 'Recebemos sua solicitação - ' . HOTEL_NAME, $clientBody);
}

$emailErrors = array_values(array_filter([
    $hotelEmailResult['sent'] ? '' : 'Hotel: ' . $hotelEmailResult['error'],
    $clientEmailResult['sent'] ? '' : 'Cliente: ' . $clientEmailResult['error'],
]));

update_email_status(
    $conn,
    $codigo,
    (bool)$hotelEmailResult['sent'],
    (bool)$clientEmailResult['sent'],
    implode(' | ', $emailErrors)
);

mysqli_close($conn);

respond(201, [
    'ok' => true,
    'message' => 'Solicitação de reserva recebida.',
    'reserva' => [
        'id' => $codigo,
        'status' => $status,
        'diarias' => $diarias,
        'hospedes_qtd' => $hospedesQtd,
        'atividades_qtd' => $atividadesQtd,
        'valor_diarias' => $valorDiarias,
        'valor_atividades' => $valorAtividades,
        'valor_total' => $valorTotal,
    ],
    'payment' => [
        'created' => (bool)($paymentResult['created'] ?? false),
        'id' => $paymentResult['id'] ?? '',
        'status' => $paymentResult['status'] ?? '',
        'qr_code' => $paymentResult['qr_code'] ?? '',
        'qr_code_base64' => $paymentResult['qr_code_base64'] ?? '',
        'ticket_url' => $paymentResult['ticket_url'] ?? '',
        'error' => $paymentResult['error'] ?? '',
    ],
]);
