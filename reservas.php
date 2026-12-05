<?php
declare(strict_types=1);

session_start();

require __DIR__ . '/db.php';

const PANEL_PASSWORD = 'caelis123';

$allowedStatuses = ['nova', 'em atendimento', 'confirmada', 'cancelada'];
$allowedServices = ['Café da manhã', 'Almoço', 'Jantar'];

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function selected_attr(string $current, string $expected): string
{
    return $current === $expected ? 'selected' : '';
}

function format_br_date(?string $date): string
{
    if (!$date) {
        return '-';
    }

    $timestamp = strtotime($date);

    return $timestamp ? date('d/m/Y', $timestamp) : $date;
}

function format_created(?string $date): string
{
    if (!$date) {
        return '-';
    }

    $timestamp = strtotime($date);

    return $timestamp ? date('d/m/Y H:i', $timestamp) : $date;
}

function format_money(mixed $value): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    return 'R$ ' . number_format((float)$value, 2, ',', '.');
}

function money_input_value(mixed $value): string
{
    if ($value === null || $value === '') {
        return '';
    }

    return number_format((float)$value, 2, ',', '.');
}

function parse_money_input(string $value): array
{
    $value = trim($value);

    if ($value === '') {
        return [true, null];
    }

    $value = preg_replace('/[^\d,.]/', '', $value);

    if ($value === null || $value === '') {
        return [false, null];
    }

    if (str_contains($value, ',') && str_contains($value, '.')) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    } elseif (str_contains($value, ',')) {
        $value = str_replace(',', '.', $value);
    }

    if (!is_numeric($value)) {
        return [false, null];
    }

    return [true, number_format((float)$value, 2, '.', '')];
}

function normalize_filter_date(string $date): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return '';
    }

    $timestamp = strtotime($date);

    return $timestamp !== false && date('Y-m-d', $timestamp) === $date ? $date : '';
}

function decode_interests(?string $value): array
{
    if (!$value) {
        return [];
    }

    $decoded = json_decode($value, true);

    if (is_array($decoded)) {
        return array_values(array_filter(array_map('strval', $decoded)));
    }

    return array_values(array_filter(array_map('trim', explode(',', $value))));
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'confirmada' => 'success',
        'cancelada' => 'danger',
        'em atendimento' => 'attention',
        default => '',
    };
}

function hotel_whatsapp_url(array $reservation): string
{
    $phone = preg_replace('/\D+/', '', (string)($reservation['telefone'] ?? ''));
    $interesses = decode_interests($reservation['interesses'] ?? '');
    $interessesTexto = $interesses !== [] ? implode(', ', $interesses) : 'A definir';
    $observacoes = trim((string)($reservation['observacoes'] ?? ''));
    $observacoesOrcamento = trim((string)($reservation['orcamento_observacoes'] ?? ''));
    $valorPrincipal = ($reservation['valor_orcamento'] ?? '') !== ''
        ? $reservation['valor_orcamento']
        : ($reservation['valor_total'] ?? null);

    $messageLines = [
        'Olá, ' . (($reservation['nome'] ?? '') !== '' ? $reservation['nome'] : 'tudo bem') . '! Aqui é do Caeli Pars Hotel Fazenda.',
        'Recebemos sua solicitação de hospedagem. Segue o resumo:',
        'Reserva: ' . ($reservation['codigo'] ?? '-'),
        'Check-in: ' . format_br_date($reservation['checkin'] ?? ''),
        'Check-out: ' . format_br_date($reservation['checkout'] ?? ''),
        'Diárias: ' . (($reservation['diarias'] ?? '') !== '' ? $reservation['diarias'] : '-'),
        'Hóspedes: ' . (($reservation['hospedes'] ?? '') !== '' ? $reservation['hospedes'] : (($reservation['hospedes_qtd'] ?? '') !== '' ? $reservation['hospedes_qtd'] : '-')),
        'Tipo de estadia: ' . (($reservation['tipo'] ?? '') !== '' ? $reservation['tipo'] : '-'),
        'Interesses: ' . $interessesTexto,
        'Valor estimado: ' . format_money($valorPrincipal),
        'Observações do cliente: ' . ($observacoes !== '' ? $observacoes : 'Nenhuma'),
    ];

    if ($observacoesOrcamento !== '') {
        $messageLines[] = 'Observações do orçamento: ' . $observacoesOrcamento;
    }

    $messageLines[] = 'Podemos confirmar disponibilidade e forma de pagamento por aqui?';
    $message = implode("\n", $messageLines);

    return $phone === ''
        ? 'https://wa.me/?text=' . rawurlencode($message)
        : 'https://wa.me/' . $phone . '?text=' . rawurlencode($message);
}

function restaurant_whatsapp_url(array $reservation): string
{
    $phone = preg_replace('/\D+/', '', (string)($reservation['telefone'] ?? ''));
    $observacoes = trim((string)($reservation['observacoes'] ?? ''));
    $message = implode("\n", [
        'Olá, ' . (($reservation['nome'] ?? '') !== '' ? $reservation['nome'] : 'tudo bem') . '! Aqui é do restaurante do Caeli Pars.',
        'Recebemos sua solicitação de mesa:',
        'Reserva: ' . ($reservation['codigo'] ?? '-'),
        'Data: ' . format_br_date($reservation['data_reserva'] ?? ''),
        'Serviço: ' . ($reservation['servico'] ?? '-'),
        'Pessoas: ' . ($reservation['pessoas_qtd'] ?? '-'),
        'Total estimado: ' . (($reservation['valor_total'] ?? null) === null ? 'A apurar pelo consumo' : format_money($reservation['valor_total'])),
        'Observações: ' . ($observacoes !== '' ? $observacoes : 'Nenhuma'),
        'Podemos confirmar o horário e a disponibilidade por aqui?',
    ]);

    return $phone === ''
        ? 'https://wa.me/?text=' . rawurlencode($message)
        : 'https://wa.me/' . $phone . '?text=' . rawurlencode($message);
}

function load_hotel_counts($conn, array $allowedStatuses): array
{
    $counts = ['total' => 0, 'nova' => 0, 'em atendimento' => 0, 'confirmada' => 0, 'cancelada' => 0];
    $totalResult = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM reservas');

    if ($totalResult) {
        $row = mysqli_fetch_assoc($totalResult);
        $counts['total'] = (int)($row['total'] ?? 0);
        mysqli_free_result($totalResult);
    }

    $statusResult = mysqli_query($conn, 'SELECT status, COUNT(*) AS total FROM reservas GROUP BY status');

    if ($statusResult) {
        while ($row = mysqli_fetch_assoc($statusResult)) {
            $status = (string)($row['status'] ?? '');

            if (in_array($status, $allowedStatuses, true)) {
                $counts[$status] = (int)($row['total'] ?? 0);
            }
        }

        mysqli_free_result($statusResult);
    }

    return $counts;
}

function load_restaurant_counts($conn, array $allowedStatuses): array
{
    $counts = ['total' => 0, 'nova' => 0, 'em atendimento' => 0, 'confirmada' => 0, 'cancelada' => 0];
    $totalResult = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM reservas_restaurante');

    if ($totalResult) {
        $row = mysqli_fetch_assoc($totalResult);
        $counts['total'] = (int)($row['total'] ?? 0);
        mysqli_free_result($totalResult);
    }

    $statusResult = mysqli_query($conn, 'SELECT status, COUNT(*) AS total FROM reservas_restaurante GROUP BY status');

    if ($statusResult) {
        while ($row = mysqli_fetch_assoc($statusResult)) {
            $status = (string)($row['status'] ?? '');

            if (in_array($status, $allowedStatuses, true)) {
                $counts[$status] = (int)($row['total'] ?? 0);
            }
        }

        mysqli_free_result($statusResult);
    }

    return $counts;
}

function load_hotel_reservations($conn, string $statusFilter, string $dateFrom, string $dateTo, array $allowedStatuses): array
{
    $sql = '
        SELECT codigo, status, nome, telefone, email, cpf, checkin, checkout,
               diarias, hospedes_qtd, hospedes, tipo, interesses, observacoes,
               valor_orcamento, valor_diarias, valor_atividades, valor_total, atividades_qtd,
               orcamento_observacoes, orcamento_enviado, orcamento_enviado_em,
               pagamento_provedor, pagamento_id, pagamento_status, pagamento_url, pagamento_erro, pagamento_criado_em,
               email_hotel_enviado, email_cliente_enviado, email_enviado_em, email_erro,
               criado_em, atualizado_em
        FROM reservas
    ';
    $where = [];

    if ($statusFilter !== 'todas' && in_array($statusFilter, $allowedStatuses, true)) {
        $where[] = "status = '" . mysqli_real_escape_string($conn, $statusFilter) . "'";
    }

    if ($dateFrom !== '') {
        $where[] = "checkin >= '" . mysqli_real_escape_string($conn, $dateFrom) . "'";
    }

    if ($dateTo !== '') {
        $where[] = "checkin <= '" . mysqli_real_escape_string($conn, $dateTo) . "'";
    }

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY criado_em DESC, id DESC';
    $result = mysqli_query($conn, $sql);
    $reservations = [];

    if (!$result) {
        return $reservations;
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $reservations[] = $row;
    }

    mysqli_free_result($result);

    return $reservations;
}

function load_restaurant_reservations($conn, string $statusFilter, string $serviceFilter, string $dateFrom, string $dateTo, array $allowedStatuses, array $allowedServices): array
{
    $sql = '
        SELECT codigo, status, nome, telefone, data_reserva, servico, pessoas_qtd,
               valor_por_pessoa, valor_total, observacoes, criado_em, atualizado_em
        FROM reservas_restaurante
    ';
    $where = [];

    if ($statusFilter !== 'todas' && in_array($statusFilter, $allowedStatuses, true)) {
        $where[] = "status = '" . mysqli_real_escape_string($conn, $statusFilter) . "'";
    }

    if ($serviceFilter !== 'todos' && in_array($serviceFilter, $allowedServices, true)) {
        $where[] = "servico = '" . mysqli_real_escape_string($conn, $serviceFilter) . "'";
    }

    if ($dateFrom !== '') {
        $where[] = "data_reserva >= '" . mysqli_real_escape_string($conn, $dateFrom) . "'";
    }

    if ($dateTo !== '') {
        $where[] = "data_reserva <= '" . mysqli_real_escape_string($conn, $dateTo) . "'";
    }

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY data_reserva ASC, criado_em DESC, id DESC';
    $result = mysqli_query($conn, $sql);
    $reservations = [];

    if (!$result) {
        return $reservations;
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $reservations[] = $row;
    }

    mysqli_free_result($result);

    return $reservations;
}

function update_hotel_status($conn, string $codigo, string $status, array $allowedStatuses): bool
{
    if ($codigo === '' || !in_array($status, $allowedStatuses, true)) {
        return false;
    }

    $stmt = mysqli_prepare($conn, 'UPDATE reservas SET status = ?, atualizado_em = NOW() WHERE codigo = ?');

    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, 'ss', $status, $codigo);
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $success;
}

function update_restaurant_status($conn, string $codigo, string $status, array $allowedStatuses): bool
{
    if ($codigo === '' || !in_array($status, $allowedStatuses, true)) {
        return false;
    }

    $stmt = mysqli_prepare($conn, 'UPDATE reservas_restaurante SET status = ?, atualizado_em = NOW() WHERE codigo = ?');

    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, 'ss', $status, $codigo);
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $success;
}

function update_budget($conn, string $codigo, ?string $valor, string $observacoes, int $enviado): bool
{
    if ($codigo === '') {
        return false;
    }

    $sentAt = $enviado === 1 ? date('Y-m-d H:i:s') : null;
    $stmt = mysqli_prepare(
        $conn,
        'UPDATE reservas
         SET valor_orcamento = ?, orcamento_observacoes = ?, orcamento_enviado = ?,
             orcamento_enviado_em = ?, atualizado_em = NOW()
         WHERE codigo = ?'
    );

    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, 'ssiss', $valor, $observacoes, $enviado, $sentAt, $codigo);
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $success;
}

function delete_hotel_reservation($conn, string $codigo): bool
{
    if ($codigo === '') {
        return false;
    }

    $stmt = mysqli_prepare($conn, 'DELETE FROM reservas WHERE codigo = ? LIMIT 1');

    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, 's', $codigo);
    $success = mysqli_stmt_execute($stmt);
    $affectedRows = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    return $success && $affectedRows > 0;
}

function delete_restaurant_reservation($conn, string $codigo): bool
{
    if ($codigo === '') {
        return false;
    }

    $stmt = mysqli_prepare($conn, 'DELETE FROM reservas_restaurante WHERE codigo = ? LIMIT 1');

    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, 's', $codigo);
    $success = mysqli_stmt_execute($stmt);
    $affectedRows = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    return $success && $affectedRows > 0;
}

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: reservas.php');
    exit;
}

$loginError = '';

if (($_POST['action'] ?? '') === 'login') {
    if (hash_equals(PANEL_PASSWORD, (string)($_POST['password'] ?? ''))) {
        $_SESSION['caelis_panel_authenticated'] = true;
        header('Location: reservas.php');
        exit;
    }

    $loginError = 'Senha incorreta.';
}

$authenticated = (bool)($_SESSION['caelis_panel_authenticated'] ?? false);

if (!$authenticated) {
    ?>
    <!DOCTYPE html>
    <html lang="pt-BR">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Painel de reservas - Caeli Pars</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@700&amp;family=Manrope:wght@400;600;800&amp;display=swap" rel="stylesheet">
        <style>
            :root {
                --forest: #505928;
                --linen: #f4f2e7;
                --earth: #845612;
                --ink: #272715;
                --white: #fffdf5;
            }

            * {
                box-sizing: border-box;
            }

            body {
                display: grid;
                min-height: 100vh;
                margin: 0;
                place-items: center;
                color: var(--ink);
                background: linear-gradient(135deg, rgba(80, 89, 40, 0.18), rgba(244, 242, 231, 0.92)), var(--linen);
                font-family: "Manrope", sans-serif;
            }

            main {
                width: min(440px, calc(100vw - 32px));
                padding: 30px;
                border-radius: 8px;
                background: var(--white);
                box-shadow: 0 24px 70px rgba(39, 39, 21, 0.18);
            }

            h1 {
                margin: 0 0 8px;
                color: var(--forest);
                font-family: "Cormorant Garamond", serif;
                font-size: 3.8rem;
                line-height: 0.9;
            }

            p {
                color: rgba(39, 39, 21, 0.7);
            }

            form,
            label {
                display: grid;
                gap: 12px;
            }

            input,
            button {
                min-height: 48px;
                border-radius: 8px;
                font: inherit;
            }

            input {
                padding: 12px;
                border: 1px solid rgba(80, 89, 40, 0.22);
                background: var(--white);
            }

            button {
                border: 0;
                color: var(--white);
                background: var(--earth);
                font-weight: 800;
                cursor: pointer;
            }

            a {
                color: var(--forest);
                font-weight: 800;
                text-decoration: none;
            }

            .error {
                margin: 0;
                padding: 12px;
                border-radius: 8px;
                color: var(--earth);
                background: rgba(132, 86, 18, 0.14);
                font-weight: 800;
            }
        </style>
    </head>
    <body>
        <main>
            <h1>Reservas</h1>
            <p>Entre para consultar hospedagens e reservas do restaurante.</p>
            <form method="post">
                <input type="hidden" name="action" value="login">
                <label>
                    Senha do painel
                    <input type="password" name="password" autocomplete="current-password" required autofocus>
                </label>
                <?php if ($loginError !== ''): ?>
                    <p class="error"><?= e($loginError) ?></p>
                <?php endif; ?>
                <button type="submit">Entrar</button>
                <a href="index.html">Voltar ao site</a>
            </form>
        </main>
    </body>
    </html>
    <?php
    exit;
}

$conn = db_connect();
$dbError = '';
$flash = '';
$typeFilter = (string)($_GET['tipo'] ?? 'todas');
$statusFilter = (string)($_GET['status'] ?? 'todas');
$serviceFilter = (string)($_GET['servico'] ?? 'todos');
$dateFrom = normalize_filter_date((string)($_GET['de'] ?? ''));
$dateTo = normalize_filter_date((string)($_GET['ate'] ?? ''));

if (!in_array($typeFilter, ['todas', 'hotel', 'restaurante'], true)) {
    $typeFilter = 'todas';
}

if ($statusFilter !== 'todas' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'todas';
}

if ($serviceFilter !== 'todos' && !in_array($serviceFilter, $allowedServices, true)) {
    $serviceFilter = 'todos';
}

$hotelReservations = [];
$restaurantReservations = [];
$hotelCounts = ['total' => 0, 'nova' => 0, 'em atendimento' => 0, 'confirmada' => 0, 'cancelada' => 0];
$restaurantCounts = $hotelCounts;
$summary = [
    'total' => 0,
    'hotel' => 0,
    'restaurante' => 0,
    'nova' => 0,
    'em atendimento' => 0,
    'confirmada' => 0,
    'cancelada' => 0,
];

if (!$conn) {
    $dbError = db_error_message($conn);
} else {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'hotel_status' || $action === 'status') {
        $flash = update_hotel_status($conn, (string)($_POST['codigo'] ?? ''), (string)($_POST['status'] ?? ''), $allowedStatuses)
            ? 'Status da hospedagem atualizado.'
            : 'Não foi possível atualizar a hospedagem.';
    } elseif ($action === 'restaurant_status') {
        $flash = update_restaurant_status($conn, (string)($_POST['codigo'] ?? ''), (string)($_POST['status'] ?? ''), $allowedStatuses)
            ? 'Status da reserva do restaurante atualizado.'
            : 'Não foi possível atualizar a reserva do restaurante.';
    } elseif ($action === 'budget') {
        [$validMoney, $valor] = parse_money_input((string)($_POST['valor_orcamento'] ?? ''));
        $observacoes = trim(strip_tags((string)($_POST['orcamento_observacoes'] ?? '')));
        $enviado = isset($_POST['orcamento_enviado']) ? 1 : 0;

        if (!$validMoney) {
            $flash = 'Informe um valor de orçamento válido.';
        } else {
            $flash = update_budget($conn, (string)($_POST['codigo'] ?? ''), $valor, $observacoes, $enviado)
                ? 'Orçamento atualizado.'
                : 'Não foi possível atualizar o orçamento.';
        }
    } elseif ($action === 'hotel_delete' || $action === 'delete') {
        $flash = delete_hotel_reservation($conn, (string)($_POST['codigo'] ?? ''))
            ? 'Hospedagem apagada com sucesso.'
            : 'Não foi possível apagar a hospedagem.';
    } elseif ($action === 'restaurant_delete') {
        $flash = delete_restaurant_reservation($conn, (string)($_POST['codigo'] ?? ''))
            ? 'Reserva do restaurante apagada com sucesso.'
            : 'Não foi possível apagar a reserva do restaurante.';
    }

    $hotelCounts = load_hotel_counts($conn, $allowedStatuses);
    $restaurantCounts = load_restaurant_counts($conn, $allowedStatuses);
    $summary = [
        'total' => $hotelCounts['total'] + $restaurantCounts['total'],
        'hotel' => $hotelCounts['total'],
        'restaurante' => $restaurantCounts['total'],
        'nova' => $hotelCounts['nova'] + $restaurantCounts['nova'],
        'em atendimento' => $hotelCounts['em atendimento'] + $restaurantCounts['em atendimento'],
        'confirmada' => $hotelCounts['confirmada'] + $restaurantCounts['confirmada'],
        'cancelada' => $hotelCounts['cancelada'] + $restaurantCounts['cancelada'],
    ];

    if ($typeFilter !== 'restaurante') {
        $hotelReservations = load_hotel_reservations($conn, $statusFilter, $dateFrom, $dateTo, $allowedStatuses);
    }

    if ($typeFilter !== 'hotel') {
        $restaurantReservations = load_restaurant_reservations($conn, $statusFilter, $serviceFilter, $dateFrom, $dateTo, $allowedStatuses, $allowedServices);
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel de reservas - Caeli Pars</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@700&family=Manrope:wght@400;600;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --forest: #505928;
            --sage: #8fa068;
            --linen: #f4f2e7;
            --earth: #845612;
            --ink: #272715;
            --white: #fffdf5;
            --line: rgba(80, 89, 40, 0.16);
            --danger: #8d2f1b;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: var(--ink);
            background: var(--linen);
            font-family: "Manrope", sans-serif;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        .shell {
            width: min(1240px, calc(100vw - 32px));
            margin: 0 auto;
            padding: 32px 0 56px;
        }

        header,
        .section-title,
        .toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
        }

        header {
            margin-bottom: 24px;
        }

        h1,
        h2,
        h3 {
            margin: 0;
            color: var(--forest);
            font-family: "Cormorant Garamond", serif;
            line-height: 1;
        }

        h1 {
            font-size: clamp(3rem, 7vw, 5.6rem);
        }

        h2 {
            font-size: 2rem;
        }

        h3 {
            font-size: 1.55rem;
        }

        p {
            margin: 0;
        }

        .muted {
            color: rgba(39, 39, 21, 0.68);
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: flex-end;
        }

        .btn,
        button,
        select,
        input {
            min-height: 42px;
            border-radius: 8px;
            font: inherit;
        }

        .btn,
        button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 14px;
            border: 0;
            color: var(--white);
            background: var(--earth);
            font-weight: 800;
            cursor: pointer;
        }

        .btn.secondary {
            color: var(--forest);
            background: var(--white);
            border: 1px solid var(--line);
        }

        .btn.danger,
        button.danger {
            color: var(--white);
            background: var(--danger);
        }

        select,
        input,
        textarea {
            width: 100%;
            padding: 0 10px;
            color: var(--ink);
            background: var(--white);
            border: 1px solid var(--line);
            outline: none;
        }

        textarea {
            min-height: 82px;
            padding: 10px;
            border-radius: 8px;
            resize: vertical;
            font: inherit;
        }

        label {
            display: grid;
            gap: 6px;
            color: rgba(39, 39, 21, 0.68);
            font-size: 0.74rem;
            font-weight: 900;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(142px, 1fr));
            gap: 1px;
            margin-bottom: 20px;
            overflow: hidden;
            border: 1px solid var(--line);
            border-radius: 8px;
            background: var(--line);
        }

        .stat {
            padding: 18px;
            background: var(--white);
        }

        .stat strong {
            display: block;
            color: var(--earth);
            font-family: "Cormorant Garamond", serif;
            font-size: 2.5rem;
            line-height: 0.9;
        }

        .stat span {
            display: block;
            margin-top: 8px;
            color: rgba(39, 39, 21, 0.68);
            font-size: 0.74rem;
            font-weight: 900;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .toolbar,
        .flash,
        .empty,
        .reservation {
            border-radius: 8px;
            background: var(--white);
            box-shadow: 0 18px 46px rgba(39, 39, 21, 0.08);
        }

        .toolbar {
            align-items: end;
            margin-bottom: 18px;
            padding: 16px;
        }

        .filters {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr 150px 150px auto auto;
            gap: 10px;
            width: 100%;
        }

        .flash,
        .empty {
            margin-bottom: 16px;
            padding: 14px 16px;
            font-weight: 800;
        }

        .flash {
            color: var(--forest);
            background: rgba(143, 160, 104, 0.18);
        }

        .empty {
            color: rgba(39, 39, 21, 0.68);
        }

        .section-title {
            margin: 24px 0 12px;
        }

        .section-title span {
            padding: 6px 10px;
            border-radius: 999px;
            color: var(--forest);
            background: rgba(143, 160, 104, 0.18);
            font-size: 0.78rem;
            font-weight: 900;
            text-transform: uppercase;
        }

        .reservations {
            display: grid;
            gap: 14px;
        }

        .reservation {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(280px, 0.38fr);
            gap: 18px;
            padding: 18px;
            border-left: 5px solid var(--sage);
        }

        .reservation.restaurant {
            border-left-color: var(--earth);
        }

        .reservation-title {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 10px;
        }

        .badge {
            padding: 6px 10px;
            border-radius: 999px;
            color: var(--forest);
            background: rgba(143, 160, 104, 0.18);
            font-size: 0.74rem;
            font-weight: 900;
            text-transform: uppercase;
        }

        .badge.attention {
            color: #7a5610;
            background: rgba(132, 86, 18, 0.16);
        }

        .badge.success {
            color: var(--forest);
            background: rgba(80, 89, 40, 0.16);
        }

        .badge.danger {
            color: var(--danger);
            background: rgba(141, 47, 27, 0.12);
        }

        .details {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-top: 14px;
        }

        .detail {
            min-height: 72px;
            padding: 12px;
            border: 1px solid var(--line);
            border-radius: 8px;
        }

        .detail span {
            display: block;
            color: rgba(39, 39, 21, 0.56);
            font-size: 0.72rem;
            font-weight: 900;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .signal-list,
        .interest-list,
        .side,
        .status-form,
        .budget-form,
        .delete-form {
            display: grid;
            gap: 8px;
        }

        .signal-list {
            margin-top: 12px;
        }

        .signal {
            padding: 9px 10px;
            border-radius: 8px;
            background: rgba(143, 160, 104, 0.16);
            color: var(--forest);
            font-size: 0.82rem;
            font-weight: 800;
        }

        .signal.warning {
            background: rgba(132, 86, 18, 0.14);
            color: var(--earth);
        }

        .interest-list {
            display: flex;
            flex-wrap: wrap;
            margin-top: 12px;
        }

        .interest-list span {
            padding: 7px 9px;
            border-radius: 8px;
            color: var(--forest);
            background: rgba(143, 160, 104, 0.16);
            font-size: 0.82rem;
            font-weight: 800;
        }

        .status-form {
            grid-template-columns: 1fr auto;
        }

        .budget-form {
            padding: 12px;
            border: 1px solid var(--line);
            border-radius: 8px;
            background: rgba(244, 242, 231, 0.56);
        }

        .check-row {
            display: flex;
            align-items: center;
            gap: 8px;
            letter-spacing: 0;
            text-transform: none;
        }

        .check-row input {
            width: 18px;
            min-height: 18px;
        }

        @media (max-width: 1080px) {
            .filters {
                grid-template-columns: repeat(3, 1fr);
            }

            .details {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 760px) {
            .shell {
                width: min(100% - 24px, 1240px);
                padding: 22px 0 42px;
            }

            header,
            .section-title,
            .toolbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .filters,
            .reservation,
            .details,
            .status-form {
                grid-template-columns: 1fr;
            }

            .actions {
                justify-content: flex-start;
            }

            h1 {
                font-size: 3.3rem;
            }

            h2 {
                font-size: 1.8rem;
            }

            h3 {
                font-size: 1.35rem;
                line-height: 1.1;
            }

            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .stat {
                padding: 15px;
            }

            .stat strong {
                font-size: 2.15rem;
            }

            .toolbar,
            .reservation {
                padding: 14px;
            }

            .actions,
            .actions .btn,
            .filters button,
            .filters .btn,
            .side .btn,
            .side button {
                width: 100%;
            }

            .detail {
                min-height: auto;
            }

            .reservation-title {
                align-items: flex-start;
                flex-direction: column;
                gap: 8px;
            }

            .budget-form {
                padding: 10px;
            }
        }

        @media (max-width: 420px) {
            .shell {
                width: min(100% - 20px, 1240px);
            }

            h1 {
                font-size: 2.8rem;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .btn,
            button,
            select,
            input {
                min-height: 44px;
            }

            .reservation {
                gap: 14px;
            }

            .muted,
            .signal,
            .interest-list span {
                font-size: 0.84rem;
            }
        }
    </style>
</head>
<body>
    <main class="shell">
        <header>
            <div>
                <h1>Reservas</h1>
                <p class="muted">Hospedagens e restaurante em uma visão única para atendimento.</p>
            </div>
            <div class="actions">
                <a class="btn secondary" href="index.html">Voltar ao site</a>
                <a class="btn" href="reservas.php?logout=1">Sair</a>
            </div>
        </header>

        <?php if ($dbError !== ''): ?>
            <section class="empty"><?= e($dbError) ?></section>
        <?php else: ?>
            <section class="stats" aria-label="Resumo das reservas">
                <div class="stat"><strong><?= e($summary['total']) ?></strong><span>Total geral</span></div>
                <div class="stat"><strong><?= e($summary['hotel']) ?></strong><span>Hospedagem</span></div>
                <div class="stat"><strong><?= e($summary['restaurante']) ?></strong><span>Restaurante</span></div>
                <div class="stat"><strong><?= e($summary['nova']) ?></strong><span>Novas</span></div>
                <div class="stat"><strong><?= e($summary['em atendimento']) ?></strong><span>Em atendimento</span></div>
                <div class="stat"><strong><?= e($summary['confirmada']) ?></strong><span>Confirmadas</span></div>
                <div class="stat"><strong><?= e($summary['cancelada']) ?></strong><span>Canceladas</span></div>
            </section>

            <section class="toolbar">
                <form class="filters" method="get">
                    <label>
                        Tipo
                        <select name="tipo">
                            <option value="todas" <?= selected_attr($typeFilter, 'todas') ?>>Todas</option>
                            <option value="hotel" <?= selected_attr($typeFilter, 'hotel') ?>>Hospedagem</option>
                            <option value="restaurante" <?= selected_attr($typeFilter, 'restaurante') ?>>Restaurante</option>
                        </select>
                    </label>
                    <label>
                        Status
                        <select name="status">
                            <option value="todas" <?= selected_attr($statusFilter, 'todas') ?>>Todos</option>
                            <?php foreach ($allowedStatuses as $status): ?>
                                <option value="<?= e($status) ?>" <?= selected_attr($statusFilter, $status) ?>><?= e(ucfirst($status)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        Serviço
                        <select name="servico">
                            <option value="todos" <?= selected_attr($serviceFilter, 'todos') ?>>Todos</option>
                            <?php foreach ($allowedServices as $service): ?>
                                <option value="<?= e($service) ?>" <?= selected_attr($serviceFilter, $service) ?>><?= e($service) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        De
                        <input type="date" name="de" value="<?= e($dateFrom) ?>">
                    </label>
                    <label>
                        Até
                        <input type="date" name="ate" value="<?= e($dateTo) ?>">
                    </label>
                    <button type="submit">Filtrar</button>
                    <a class="btn secondary" href="reservas.php">Limpar</a>
                </form>
            </section>

            <?php if ($flash !== ''): ?>
                <div class="flash"><?= e($flash) ?></div>
            <?php endif; ?>

            <?php if ($hotelReservations === [] && $restaurantReservations === []): ?>
                <section class="empty">Nenhuma reserva encontrada para os filtros selecionados.</section>
            <?php endif; ?>

            <?php if ($hotelReservations !== []): ?>
                <div class="section-title">
                    <h2>Hospedagens</h2>
                    <span><?= e(count($hotelReservations)) ?> resultado(s)</span>
                </div>
                <section class="reservations">
                    <?php foreach ($hotelReservations as $reservation): ?>
                        <?php $interesses = decode_interests($reservation['interesses'] ?? ''); ?>
                        <?php $statusClass = status_badge_class((string)($reservation['status'] ?? 'nova')); ?>
                        <article class="reservation">
                            <div>
                                <div class="reservation-title">
                                    <h3><?= e($reservation['nome'] ?? 'Sem nome') ?></h3>
                                    <span class="badge <?= e($statusClass) ?>"><?= e($reservation['status'] ?? 'nova') ?></span>
                                    <span class="badge">Hospedagem</span>
                                </div>
                                <p class="muted"><strong>ID:</strong> <?= e($reservation['codigo'] ?? '-') ?> | <strong>Recebida:</strong> <?= e(format_created($reservation['criado_em'] ?? null)) ?></p>
                                <p class="muted"><strong>Contato:</strong> <?= e($reservation['telefone'] ?? '-') ?> <?= !empty($reservation['email']) ? ' | ' . e($reservation['email']) : '' ?></p>

                                <div class="details">
                                    <div class="detail"><span>Check-in</span><?= e(format_br_date($reservation['checkin'] ?? null)) ?></div>
                                    <div class="detail"><span>Check-out</span><?= e(format_br_date($reservation['checkout'] ?? null)) ?></div>
                                    <div class="detail"><span>Diárias</span><?= e($reservation['diarias'] ?? '-') ?></div>
                                    <div class="detail"><span>Hóspedes</span><?= e($reservation['hospedes'] ?? '-') ?></div>
                                    <div class="detail"><span>Tipo</span><?= e($reservation['tipo'] ?? '-') ?></div>
                                    <div class="detail"><span>Atividades</span><?= e($reservation['atividades_qtd'] ?? '0') ?></div>
                                    <div class="detail"><span>Orçamento</span><?= e(format_money($reservation['valor_orcamento'] ?? null)) ?></div>
                                    <div class="detail"><span>Total calculado</span><?= e($reservation['valor_total'] === null ? 'A apurar pelo consumo' : format_money($reservation['valor_total'])) ?></div>
                                </div>

                                <div class="signal-list">
                                    <div class="signal <?= !empty($reservation['email_hotel_enviado']) ? '' : 'warning' ?>">
                                        E-mail para o hotel: <?= !empty($reservation['email_hotel_enviado']) ? 'enviado' : 'não enviado' ?>
                                    </div>
                                    <div class="signal <?= !empty($reservation['email_cliente_enviado']) ? '' : 'warning' ?>">
                                        E-mail para o cliente: <?= !empty($reservation['email_cliente_enviado']) ? 'enviado' : 'não enviado' ?>
                                    </div>
                                    <?php if (!empty($reservation['email_erro'])): ?>
                                        <div class="signal warning">Erro de e-mail: <?= e($reservation['email_erro']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($reservation['pagamento_erro'])): ?>
                                        <div class="signal warning">Erro de pagamento: <?= e($reservation['pagamento_erro']) ?></div>
                                    <?php endif; ?>
                                </div>

                                <?php if ($interesses !== []): ?>
                                    <div class="interest-list">
                                        <?php foreach ($interesses as $interest): ?>
                                            <span><?= e($interest) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($reservation['observacoes'])): ?>
                                    <p class="muted" style="margin-top: 12px;"><strong>Observações:</strong> <?= e($reservation['observacoes']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="side">
                                <form class="status-form" method="post">
                                    <input type="hidden" name="action" value="hotel_status">
                                    <input type="hidden" name="codigo" value="<?= e($reservation['codigo'] ?? '') ?>">
                                    <select name="status" aria-label="Alterar status da hospedagem">
                                        <?php foreach ($allowedStatuses as $status): ?>
                                            <option value="<?= e($status) ?>" <?= selected_attr((string)($reservation['status'] ?? 'nova'), $status) ?>><?= e(ucfirst($status)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit">Salvar</button>
                                </form>

                                <form class="budget-form" method="post">
                                    <input type="hidden" name="action" value="budget">
                                    <input type="hidden" name="codigo" value="<?= e($reservation['codigo'] ?? '') ?>">
                                    <label>
                                        Valor do orçamento
                                        <input type="text" name="valor_orcamento" inputmode="decimal" placeholder="Ex.: 1.250,00" value="<?= e(money_input_value($reservation['valor_orcamento'] ?? null)) ?>">
                                    </label>
                                    <label>
                                        Observações do orçamento
                                        <textarea name="orcamento_observacoes" placeholder="Ex.: pacote com SPA incluso, pagamento em 2x..."><?= e($reservation['orcamento_observacoes'] ?? '') ?></textarea>
                                    </label>
                                    <label class="check-row">
                                        <input type="checkbox" name="orcamento_enviado" value="1" <?= !empty($reservation['orcamento_enviado']) ? 'checked' : '' ?>>
                                        Orçamento enviado
                                    </label>
                                    <button type="submit">Salvar orçamento</button>
                                </form>

                                <a class="btn" href="<?= e(hotel_whatsapp_url($reservation)) ?>" target="_blank" rel="noopener">Falar no WhatsApp</a>
                                <?php if (!empty($reservation['pagamento_url'])): ?>
                                    <a class="btn secondary" href="<?= e($reservation['pagamento_url']) ?>" target="_blank" rel="noopener">Abrir Pix</a>
                                <?php endif; ?>
                                <form class="delete-form" method="post" onsubmit="return confirm('Apagar esta hospedagem definitivamente?');">
                                    <input type="hidden" name="action" value="hotel_delete">
                                    <input type="hidden" name="codigo" value="<?= e($reservation['codigo'] ?? '') ?>">
                                    <button class="danger" type="submit">Apagar</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <?php if ($restaurantReservations !== []): ?>
                <div class="section-title">
                    <h2>Restaurante</h2>
                    <span><?= e(count($restaurantReservations)) ?> resultado(s)</span>
                </div>
                <section class="reservations">
                    <?php foreach ($restaurantReservations as $reservation): ?>
                        <?php $statusClass = status_badge_class((string)($reservation['status'] ?? 'nova')); ?>
                        <article class="reservation restaurant">
                            <div>
                                <div class="reservation-title">
                                    <h3><?= e($reservation['nome'] ?? 'Sem nome') ?></h3>
                                    <span class="badge <?= e($statusClass) ?>"><?= e($reservation['status'] ?? 'nova') ?></span>
                                    <span class="badge">Restaurante</span>
                                </div>
                                <p class="muted"><strong>ID:</strong> <?= e($reservation['codigo'] ?? '-') ?> | <strong>Recebida:</strong> <?= e(format_created($reservation['criado_em'] ?? null)) ?></p>
                                <p class="muted"><strong>Contato:</strong> <?= e($reservation['telefone'] ?? '-') ?></p>

                                <div class="details">
                                    <div class="detail"><span>Data</span><?= e(format_br_date($reservation['data_reserva'] ?? null)) ?></div>
                                    <div class="detail"><span>Serviço</span><?= e($reservation['servico'] ?? '-') ?></div>
                                    <div class="detail"><span>Pessoas</span><?= e($reservation['pessoas_qtd'] ?? '-') ?></div>
                                    <div class="detail"><span>Total</span><?= e($reservation['valor_total'] === null ? 'A apurar pelo consumo' : format_money($reservation['valor_total'])) ?></div>
                                </div>

                                <div class="signal-list">
                                    <div class="signal"><?= $reservation['valor_por_pessoa'] === null ? 'Cobrança por quilo; consulte a tarifa nas observações.' : 'Valor por pessoa: ' . e(format_money($reservation['valor_por_pessoa'])) ?></div>
                                    <?php if (!empty($reservation['atualizado_em'])): ?>
                                        <div class="signal">Atualizada em: <?= e(format_created($reservation['atualizado_em'] ?? null)) ?></div>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($reservation['observacoes'])): ?>
                                    <p class="muted" style="margin-top: 12px;"><strong>Observações:</strong> <?= e($reservation['observacoes']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="side">
                                <form class="status-form" method="post">
                                    <input type="hidden" name="action" value="restaurant_status">
                                    <input type="hidden" name="codigo" value="<?= e($reservation['codigo'] ?? '') ?>">
                                    <select name="status" aria-label="Alterar status da reserva do restaurante">
                                        <?php foreach ($allowedStatuses as $status): ?>
                                            <option value="<?= e($status) ?>" <?= selected_attr((string)($reservation['status'] ?? 'nova'), $status) ?>><?= e(ucfirst($status)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit">Salvar</button>
                                </form>

                                <a class="btn" href="<?= e(restaurant_whatsapp_url($reservation)) ?>" target="_blank" rel="noopener">Falar no WhatsApp</a>
                                <form class="delete-form" method="post" onsubmit="return confirm('Apagar esta reserva do restaurante definitivamente?');">
                                    <input type="hidden" name="action" value="restaurant_delete">
                                    <input type="hidden" name="codigo" value="<?= e($reservation['codigo'] ?? '') ?>">
                                    <button class="danger" type="submit">Apagar</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
<?php
if ($conn) {
    mysqli_close($conn);
}
