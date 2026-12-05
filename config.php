<?php
declare(strict_types=1);

const APP_DEBUG = false;
const ADMIN_SETUP_CODE = 'cineetec-316b82e4';
const DEFAULT_PIX_COPIA_COLA = '+5516997232232';
const PIX_WEBHOOK_TOKEN = 'cineetec_webhook_4f8a9b271c3d050e7f6a';
const SEAT_BLOCK_ROWS = [
    'A' => 16,
    'B' => 16,
    'C' => 17,
];
const SEAT_COLUMNS_PER_ROW = 5;
const WHATSAPP_GRAPH_VERSION = 'v19.0';
const WHATSAPP_PHONE_NUMBER_ID = '';
const WHATSAPP_API_TOKEN = '';

const DB_LOCAL_HOST = '127.0.0.1';
const DB_LOCAL_NAME = 'cine';
const DB_LOCAL_USER = 'root';
const DB_LOCAL_PASS = '';

const DB_HOSTED_HOST = 'sql311.infinityfree.com';
const DB_HOSTED_NAME = 'if0_41772938_cine';
const DB_HOSTED_USER = 'if0_41772938';
const DB_HOSTED_PASS = 'mysterbr77';

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

function is_https_request(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) === '443');
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; style-src 'self'; script-src 'self'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'");
}

send_security_headers();

session_name('cineetec_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => is_https_request(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
if (is_https_request()) {
    ini_set('session.cookie_secure', '1');
}
session_start();

$pdo = null;
$dbError = null;

foreach (db_connection_candidates() as $candidate) {
    try {
        $pdo = connect_database($candidate);
        ensure_app_schema($pdo);
        break;
    } catch (Throwable $exception) {
        error_log('CineEtec DB error [' . $candidate['label'] . ']: ' . $exception->getMessage());
        $pdo = null;
        $dbError = '[' . $candidate['label'] . '] ' . $exception->getMessage();
    }
}

function db(): PDO
{
    global $pdo, $dbError;

    if (!$pdo) {
        http_response_code(500);
        $detail = $dbError ? '<p class="muted">Ultima tentativa: ' . e($dbError) . '</p>' : '';
        echo '<!doctype html><html lang="pt-br"><head><meta charset="utf-8"><title>CineEtec</title><link rel="stylesheet" href="style.css"></head><body><main class="container narrow"><section class="panel"><h1>Banco de dados nao conectado</h1><p>No XAMPP, ligue o MySQL e recarregue a pagina. O sistema tenta criar o banco <strong>cine</strong> automaticamente quando estiver local.</p><p>Na hospedagem, confira host, nome do banco, usuario e senha em <strong>config.php</strong>.</p>' . $detail . '</section></main></body></html>';
        exit;
    }

    return $pdo;
}

function env_value(string $key, string $fallback = ''): string
{
    $value = getenv($key);

    return ($value === false || $value === '') ? $fallback : $value;
}

function is_local_environment(): bool
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));

    return PHP_SAPI === 'cli'
        || str_contains($host, 'localhost')
        || str_starts_with($host, '127.0.0.1')
        || str_starts_with($host, '::1');
}

function db_connection_candidates(): array
{
    $localHosts = getenv('CINE_DB_LOCAL_HOST') ? [env_value('CINE_DB_LOCAL_HOST', DB_LOCAL_HOST)] : [DB_LOCAL_HOST, 'localhost'];
    $locals = [];
    foreach (array_unique($localHosts) as $host) {
        $locals[] = [
            'label' => 'local ' . $host,
            'host' => $host,
            'name' => env_value('CINE_DB_LOCAL_NAME', DB_LOCAL_NAME),
            'user' => env_value('CINE_DB_LOCAL_USER', DB_LOCAL_USER),
            'pass' => env_value('CINE_DB_LOCAL_PASS', DB_LOCAL_PASS),
            'auto_create' => true,
        ];
    }

    $hosted = [
        'label' => 'hospedado',
        'host' => env_value('CINE_DB_HOSTED_HOST', DB_HOSTED_HOST),
        'name' => env_value('CINE_DB_HOSTED_NAME', DB_HOSTED_NAME),
        'user' => env_value('CINE_DB_HOSTED_USER', DB_HOSTED_USER),
        'pass' => env_value('CINE_DB_HOSTED_PASS', DB_HOSTED_PASS),
        'auto_create' => false,
    ];

    return is_local_environment() ? [...$locals, $hosted] : [$hosted, ...$locals];
}

function pdo_options(): array
{
    return [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
}

function connect_database(array $candidate): PDO
{
    try {
        return new PDO(
            'mysql:host=' . $candidate['host'] . ';dbname=' . $candidate['name'] . ';charset=utf8mb4',
            $candidate['user'],
            $candidate['pass'],
            pdo_options()
        );
    } catch (Throwable $exception) {
        if (empty($candidate['auto_create'])) {
            throw $exception;
        }

        $server = new PDO(
            'mysql:host=' . $candidate['host'] . ';charset=utf8mb4',
            $candidate['user'],
            $candidate['pass'],
            pdo_options()
        );
        $database = str_replace('`', '``', $candidate['name']);
        $server->exec("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

        return new PDO(
            'mysql:host=' . $candidate['host'] . ';dbname=' . $candidate['name'] . ';charset=utf8mb4',
            $candidate['user'],
            $candidate['pass'],
            pdo_options()
        );
    }
}

function db_column_exists(PDO $connection, string $table, string $column): bool
{
    $stmt = $connection->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);

    return (int) $stmt->fetchColumn() > 0;
}

function db_table_exists(PDO $connection, string $table): bool
{
    $stmt = $connection->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);

    return (int) $stmt->fetchColumn() > 0;
}

function ensure_app_schema(PDO $connection): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $connection->exec(
        "CREATE TABLE IF NOT EXISTS usuarios (
            id int(11) NOT NULL AUTO_INCREMENT,
            email varchar(160) NOT NULL,
            telefone varchar(20) DEFAULT NULL,
            senha_hash varchar(255) NOT NULL,
            curso enum('info','adm','quimica','alimentos','enfermagem') NOT NULL,
            ano tinyint unsigned NOT NULL DEFAULT 1,
            tipo enum('usuario','admin') NOT NULL DEFAULT 'usuario',
            created_at timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id),
            UNIQUE KEY usuarios_email_unique (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $connection->exec(
        "CREATE TABLE IF NOT EXISTS sessao_filme (
            id int(11) NOT NULL AUTO_INCREMENT,
            nome_evento varchar(100) NOT NULL,
            data date NOT NULL,
            horario_inicio time NOT NULL,
            horario_termino time NOT NULL,
            local varchar(100) DEFAULT NULL,
            filme varchar(150) NOT NULL,
            genero varchar(50) DEFAULT NULL,
            classificacao varchar(10) DEFAULT NULL,
            duracao varchar(20) DEFAULT NULL,
            responsavel varchar(100) DEFAULT NULL,
            equipamentos text DEFAULT NULL,
            capacidade int(11) NOT NULL DEFAULT 245,
            preco decimal(10,2) NOT NULL DEFAULT 0.00,
            pix_chave varchar(140) DEFAULT NULL,
            pix_titular varchar(120) DEFAULT NULL,
            descricao text DEFAULT NULL,
            cartaz_url varchar(255) DEFAULT NULL,
            ativo tinyint(1) NOT NULL DEFAULT 1,
            created_at timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $connection->exec(
        "CREATE TABLE IF NOT EXISTS pedidos_ingresso (
            id int(11) NOT NULL AUTO_INCREMENT,
            usuario_id int(11) NULL,
            sessao_id int(11) NOT NULL,
            comprador_nome varchar(120) DEFAULT NULL,
            comprador_telefone varchar(20) DEFAULT NULL,
            comprador_curso enum('info','adm','quimica','alimentos','enfermagem') DEFAULT NULL,
            comprador_ano tinyint unsigned DEFAULT NULL,
            quantidade int(11) NOT NULL,
            valor_total decimal(10,2) NOT NULL DEFAULT 0.00,
            pix_codigo varchar(180) NOT NULL,
            codigo_acesso varchar(32) DEFAULT NULL,
            pix_txid varchar(35) DEFAULT NULL,
            status enum('pendente','pago','cancelado') NOT NULL DEFAULT 'pendente',
            created_at timestamp NOT NULL DEFAULT current_timestamp(),
            updated_at timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
            PRIMARY KEY (id),
            KEY pedidos_usuario_idx (usuario_id),
            KEY pedidos_sessao_idx (sessao_id),
            UNIQUE KEY pedidos_codigo_acesso_unique (codigo_acesso),
            CONSTRAINT pedidos_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL,
            CONSTRAINT pedidos_sessao_fk FOREIGN KEY (sessao_id) REFERENCES sessao_filme (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    if (!db_column_exists($connection, 'usuarios', 'ano')) {
        $connection->exec('ALTER TABLE usuarios ADD ano tinyint unsigned NOT NULL DEFAULT 1 AFTER curso');
    }

    if (!db_column_exists($connection, 'usuarios', 'telefone')) {
        $connection->exec('ALTER TABLE usuarios ADD telefone varchar(20) DEFAULT NULL AFTER email');
    }

    if (!db_column_exists($connection, 'pedidos_ingresso', 'comprador_nome')) {
        $connection->exec('ALTER TABLE pedidos_ingresso ADD comprador_nome varchar(120) DEFAULT NULL AFTER sessao_id');
    }

    if (!db_column_exists($connection, 'pedidos_ingresso', 'comprador_telefone')) {
        $connection->exec('ALTER TABLE pedidos_ingresso ADD comprador_telefone varchar(20) DEFAULT NULL AFTER comprador_nome');
    }

    if (!db_column_exists($connection, 'pedidos_ingresso', 'comprador_curso')) {
        $connection->exec("ALTER TABLE pedidos_ingresso ADD comprador_curso enum('info','adm','quimica','alimentos','enfermagem') DEFAULT NULL AFTER comprador_nome");
    }

    if (!db_column_exists($connection, 'pedidos_ingresso', 'comprador_ano')) {
        $connection->exec('ALTER TABLE pedidos_ingresso ADD comprador_ano tinyint unsigned DEFAULT NULL AFTER comprador_curso');
    }

    if (!db_column_exists($connection, 'pedidos_ingresso', 'codigo_acesso')) {
        $connection->exec('ALTER TABLE pedidos_ingresso ADD codigo_acesso varchar(32) DEFAULT NULL AFTER pix_codigo');
        try {
            $connection->exec('ALTER TABLE pedidos_ingresso ADD UNIQUE KEY pedidos_codigo_acesso_unique (codigo_acesso)');
        } catch (Throwable $exception) {
            error_log('CineEtec schema warning: ' . $exception->getMessage());
        }
    }

    if (!db_column_exists($connection, 'pedidos_ingresso', 'pix_txid')) {
        $connection->exec('ALTER TABLE pedidos_ingresso ADD pix_txid varchar(35) DEFAULT NULL AFTER codigo_acesso');
    }

    try {
        $connection->exec('ALTER TABLE pedidos_ingresso MODIFY usuario_id int(11) NULL');
    } catch (Throwable $exception) {
        error_log('CineEtec schema warning: ' . $exception->getMessage());
    }

    $connection->exec(
        "CREATE TABLE IF NOT EXISTS pedido_assentos (
            id int(11) NOT NULL AUTO_INCREMENT,
            pedido_id int(11) NOT NULL,
            sessao_id int(11) NOT NULL,
            assento_numero int(11) NOT NULL,
            created_at timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id),
            KEY pedido_assentos_pedido_idx (pedido_id),
            KEY pedido_assentos_sessao_idx (sessao_id, assento_numero),
            CONSTRAINT pedido_assentos_pedido_fk FOREIGN KEY (pedido_id) REFERENCES pedidos_ingresso (id) ON DELETE CASCADE,
            CONSTRAINT pedido_assentos_sessao_fk FOREIGN KEY (sessao_id) REFERENCES sessao_filme (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $connection->exec(
        "CREATE TABLE IF NOT EXISTS assentos_bloqueados (
            id int(11) NOT NULL AUTO_INCREMENT,
            sessao_id int(11) NOT NULL,
            assento_numero int(11) NOT NULL,
            motivo varchar(180) DEFAULT NULL,
            criado_por int(11) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id),
            UNIQUE KEY assentos_bloqueados_unique (sessao_id, assento_numero),
            KEY assentos_bloqueados_usuario_idx (criado_por),
            CONSTRAINT assentos_bloqueados_sessao_fk FOREIGN KEY (sessao_id) REFERENCES sessao_filme (id) ON DELETE CASCADE,
            CONSTRAINT assentos_bloqueados_usuario_fk FOREIGN KEY (criado_por) REFERENCES usuarios (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $connection->exec(
        "CREATE TABLE IF NOT EXISTS whatsapp_logs (
            id int(11) NOT NULL AUTO_INCREMENT,
            pedido_id int(11) DEFAULT NULL,
            telefone varchar(20) NOT NULL,
            mensagem text NOT NULL,
            status enum('enviado','falhou') NOT NULL,
            resposta text DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id),
            KEY whatsapp_logs_pedido_idx (pedido_id),
            CONSTRAINT whatsapp_logs_pedido_fk FOREIGN KEY (pedido_id) REFERENCES pedidos_ingresso (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $totalSessoes = (int) $connection->query('SELECT COUNT(*) FROM sessao_filme')->fetchColumn();
    if ($totalSessoes === 0) {
        $seed = $connection->prepare(
            'INSERT INTO sessao_filme
                (nome_evento, data, horario_inicio, horario_termino, local, filme, genero, classificacao, duracao, responsavel, equipamentos, capacidade, preco, pix_chave, pix_titular, descricao, ativo)
             VALUES
                (?, DATE_ADD(CURDATE(), INTERVAL 7 DAY), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $seed->execute([
            'CineEtec',
            '14:00:00',
            '16:00:00',
            'Auditório',
            'Sessão de estreia',
            'Drama',
            'Livre',
            '120 min',
            'Coordenação',
            'Projetor, som e telão',
            total_assentos_sala(),
            5.00,
            DEFAULT_PIX_COPIA_COLA,
            'CineEtec',
            'Filme de exemplo para testar a venda de ingressos.',
        ]);
    }

    $ensured = true;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function app_path(string $path = ''): string
{
    if ($path === '') {
        return '/';
    }

    if (preg_match('#^(https?:)?//#', $path) || str_starts_with($path, '/')) {
        return $path;
    }

    return '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . app_path($path));
    exit;
}

function cursos(): array
{
    return [
        'info' => 'Informática (INFO)',
        'adm' => 'Administração',
        'quimica' => 'Química',
        'alimentos' => 'Alimentos',
        'enfermagem' => 'Enfermagem',
    ];
}

function anos_curso(): array
{
    return [
        1 => '1º ano',
        2 => '2º ano',
        3 => '3º ano',
    ];
}

function curso_nome(string $curso): string
{
    $cursos = cursos();
    return $cursos[$curso] ?? $curso;
}

function ano_nome(int|string|null $ano): string
{
    $anos = anos_curso();
    $ano = (int) $ano;

    return $anos[$ano] ?? ($ano > 0 ? $ano . 'º ano' : 'Ano nao informado');
}

function current_user(): ?array
{
    if (empty($_SESSION['usuario_id'])) {
        return null;
    }

    static $usuario = null;
    if ($usuario !== null) {
        return $usuario;
    }

    $stmt = db()->prepare('SELECT * FROM usuarios WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['usuario_id']]);
    $usuario = $stmt->fetch() ?: null;

    if (!$usuario) {
        unset($_SESSION['usuario_id']);
    }

    return $usuario;
}

function require_login(): array
{
    $usuario = current_user();
    if (!$usuario) {
        set_flash('Entre na sua conta para continuar.', 'warning');
        redirect('login.php');
    }

    return $usuario;
}

function require_admin(): array
{
    $usuario = require_login();
    if (($usuario['tipo'] ?? '') !== 'admin') {
        http_response_code(403);
        include __DIR__ . '/header.php';
        echo '<section class="panel"><h1>Acesso restrito</h1><p>Essa área é somente para administradores.</p></section>';
        include __DIR__ . '/footer.php';
        exit;
    }

    return $usuario;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        exit('Sessão expirada. Volte e tente novamente.');
    }
}

function set_flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [
        'message' => $message,
        'type' => $type,
    ];
}

function flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function money_br(float|string|int $value): string
{
    return 'R$ ' . number_format((float) $value, 2, ',', '.');
}

function date_br(?string $date): string
{
    if (!$date) {
        return '';
    }

    return date('d/m/Y', strtotime($date));
}

function time_br(?string $time): string
{
    if (!$time) {
        return '';
    }

    return substr($time, 0, 5);
}

function status_nome(string $status): string
{
    return [
        'pendente' => 'Aguardando confirmação',
        'pago' => 'Pago',
        'cancelado' => 'Cancelado',
    ][$status] ?? $status;
}

function status_class(string $status): string
{
    return [
        'pendente' => 'badge badge-warning',
        'pago' => 'badge badge-success',
        'cancelado' => 'badge badge-muted',
    ][$status] ?? 'badge';
}

function total_assentos_sala(): int
{
    return array_sum(SEAT_BLOCK_ROWS) * SEAT_COLUMNS_PER_ROW;
}

function capacidade_sessao(int|string|null $capacidade): int
{
    return max(1, min(total_assentos_sala(), (int) $capacidade));
}

function blocos_assentos(): array
{
    return SEAT_BLOCK_ROWS;
}

function assentos_sala(): array
{
    $assentos = [];
    $numero = 1;

    foreach (SEAT_BLOCK_ROWS as $bloco => $fileiras) {
        for ($fileira = 1; $fileira <= $fileiras; $fileira++) {
            for ($banco = 1; $banco <= SEAT_COLUMNS_PER_ROW; $banco++) {
                $assentos[] = [
                    'numero' => $numero,
                    'label' => str_pad((string) $numero, 3, '0', STR_PAD_LEFT),
                    'bloco' => $bloco,
                    'fileira' => $fileira,
                    'banco' => $banco,
                ];
                $numero++;
            }
        }
    }

    return $assentos;
}

function assentos_por_bloco(): array
{
    $porBloco = [];

    foreach (assentos_sala() as $assento) {
        $porBloco[$assento['bloco']][] = $assento;
    }

    return $porBloco;
}

function assento_info(int|string $numero): ?array
{
    $numero = (int) $numero;

    foreach (assentos_sala() as $assento) {
        if ((int) $assento['numero'] === $numero) {
            return $assento;
        }
    }

    return null;
}

function assento_label(int|string $numero): string
{
    return str_pad((string) (int) $numero, 3, '0', STR_PAD_LEFT);
}

function assento_descricao(int|string $numero): string
{
    $assento = assento_info($numero);

    if (!$assento) {
        return 'Assento ' . assento_label($numero);
    }

    return 'Bloco ' . $assento['bloco']
        . ', fileira ' . str_pad((string) $assento['fileira'], 2, '0', STR_PAD_LEFT)
        . ', banco ' . $assento['banco']
        . ' (' . assento_label($numero) . ')';
}

function assentos_bloqueados(int $sessaoId): array
{
    $stmt = db()->prepare('SELECT * FROM assentos_bloqueados WHERE sessao_id = ? ORDER BY assento_numero');
    $stmt->execute([$sessaoId]);

    $assentos = [];
    foreach ($stmt->fetchAll() as $row) {
        $assentos[(int) $row['assento_numero']] = $row;
    }

    return $assentos;
}

function assentos_indisponiveis(int $sessaoId): array
{
    $stmt = db()->prepare(
        "SELECT pa.assento_numero
         FROM pedido_assentos pa
         INNER JOIN pedidos_ingresso p ON p.id = pa.pedido_id
         WHERE pa.sessao_id = ? AND p.status IN ('pago', 'pendente')"
    );
    $stmt->execute([$sessaoId]);

    $assentos = [];
    foreach ($stmt->fetchAll() as $row) {
        $assentos[(int) $row['assento_numero']] = true;
    }

    foreach (assentos_bloqueados($sessaoId) as $numero => $bloqueio) {
        $assentos[$numero] = true;
    }

    return $assentos;
}

function assentos_bloqueados_na_lista(int $sessaoId, array $assentos): array
{
    $assentos = array_values(array_unique(array_map('intval', $assentos)));
    if (!$assentos) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($assentos), '?'));
    $stmt = db()->prepare(
        "SELECT assento_numero
         FROM assentos_bloqueados
         WHERE sessao_id = ?
           AND assento_numero IN ($placeholders)"
    );
    $stmt->execute([$sessaoId, ...$assentos]);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function assentos_ocupacao(int $sessaoId): array
{
    $ocupacao = [];

    foreach (assentos_bloqueados($sessaoId) as $numero => $bloqueio) {
        $ocupacao[$numero] = [
            'status' => 'bloqueado',
            'pedidos' => [],
            'bloqueio' => $bloqueio,
        ];
    }

    $stmt = db()->prepare(
        "SELECT pa.assento_numero, p.id, p.comprador_nome, p.comprador_telefone, p.comprador_curso,
                p.comprador_ano, p.codigo_acesso, p.pix_codigo, p.status, p.created_at
         FROM pedido_assentos pa
         INNER JOIN pedidos_ingresso p ON p.id = pa.pedido_id
         WHERE pa.sessao_id = ?
           AND p.status IN ('pendente', 'pago')
         ORDER BY FIELD(p.status, 'pago', 'pendente'), p.created_at ASC"
    );
    $stmt->execute([$sessaoId]);

    foreach ($stmt->fetchAll() as $pedido) {
        $numero = (int) $pedido['assento_numero'];
        $status = (string) $pedido['status'];

        if (!isset($ocupacao[$numero])) {
            $ocupacao[$numero] = [
                'status' => $status,
                'pedidos' => [],
                'bloqueio' => null,
            ];
        }

        if ($status === 'pago') {
            $ocupacao[$numero]['status'] = 'pago';
        } elseif ($ocupacao[$numero]['status'] === 'livre') {
            $ocupacao[$numero]['status'] = 'pendente';
        }

        $ocupacao[$numero]['pedidos'][] = $pedido;
    }

    return $ocupacao;
}

function assentos_pedido(int $pedidoId): array
{
    $stmt = db()->prepare('SELECT assento_numero FROM pedido_assentos WHERE pedido_id = ? ORDER BY assento_numero');
    $stmt->execute([$pedidoId]);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function assentos_texto(?string $assentos): string
{
    if (!$assentos) {
        return 'Nao informado';
    }

    return implode(', ', array_map('assento_label', array_filter(array_map('trim', explode(',', $assentos)))));
}

function pix_copia_cola(?array $sessao = null): string
{
    $pix = trim((string) ($sessao['pix_chave'] ?? ''));

    return $pix !== '' ? $pix : DEFAULT_PIX_COPIA_COLA;
}

function pix_emv_field(string $id, string $value): string
{
    return $id . str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT) . $value;
}

function pix_ascii(string $value, int $limit): string
{
    $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
    $value = strtoupper(preg_replace('/[^A-Z0-9 ]/', '', $value) ?? $value);
    $value = trim(preg_replace('/\s+/', ' ', $value) ?? $value);

    return substr($value, 0, $limit);
}

function pix_crc16(string $payload): string
{
    $crc = 0xFFFF;
    $length = strlen($payload);

    for ($offset = 0; $offset < $length; $offset++) {
        $crc ^= ord($payload[$offset]) << 8;

        for ($bit = 0; $bit < 8; $bit++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
            $crc &= 0xFFFF;
        }
    }

    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

function pix_payload(string $pixKey, string $merchantName = 'CineEtec', float $amount = 0.0, string $txid = 'CINEETEC'): string
{
    $merchant = pix_ascii($merchantName ?: 'CineEtec', 25) ?: 'CINEETEC';
    $city = 'SAO PAULO';
    $txid = pix_ascii($txid, 25) ?: 'CINEETEC';

    $merchantAccount = pix_emv_field('00', 'BR.GOV.BCB.PIX') . pix_emv_field('01', $pixKey);
    $payload = pix_emv_field('00', '01')
        . pix_emv_field('26', $merchantAccount)
        . pix_emv_field('52', '0000')
        . pix_emv_field('53', '986');

    if ($amount > 0) {
        $payload .= pix_emv_field('54', number_format($amount, 2, '.', ''));
    }

    $payload .= pix_emv_field('58', 'BR')
        . pix_emv_field('59', $merchant)
        . pix_emv_field('60', $city)
        . pix_emv_field('62', pix_emv_field('05', $txid))
        . '6304';

    return $payload . pix_crc16($payload);
}

function pix_qr_url(string $payload, int $size = 240): string
{
    return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&margin=12&data=' . rawurlencode($payload);
}

function novo_codigo_acesso(): string
{
    return strtoupper(bin2hex(random_bytes(5)));
}

function vagas_disponiveis(int $sessaoId, ?int $capacidade = null): int
{
    $pdo = db();

    if ($capacidade === null) {
        $stmt = $pdo->prepare('SELECT capacidade FROM sessao_filme WHERE id = ?');
        $stmt->execute([$sessaoId]);
        $capacidade = (int) ($stmt->fetchColumn() ?: 0);
    }

    $capacidade = capacidade_sessao($capacidade);

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(quantidade), 0) FROM pedidos_ingresso WHERE sessao_id = ? AND status = 'pago'");
    $stmt->execute([$sessaoId]);
    $reservados = (int) $stmt->fetchColumn();
    $bloqueados = count(array_filter(
        array_keys(assentos_bloqueados($sessaoId)),
        static fn (int $assento): bool => $assento <= $capacidade
    ));

    return max(0, $capacidade - $reservados - $bloqueados);
}

function parse_money(string $value): float
{
    $normalized = str_replace(['.', ','], ['', '.'], trim($value));
    return max(0, (float) $normalized);
}

function apenas_digitos(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

function telefone_normalizado(string $telefone): string
{
    $digits = apenas_digitos($telefone);

    if (strlen($digits) === 10 || strlen($digits) === 11) {
        $digits = '55' . $digits;
    }

    return $digits;
}

function telefone_valido(string $telefone): bool
{
    $digits = telefone_normalizado($telefone);

    if (!preg_match('/^55[1-9][1-9][2-9][0-9]{7,8}$/', $digits)) {
        return false;
    }

    $semPais = substr($digits, 2);
    return !preg_match('/^(\d)\1+$/', $semPais);
}

function telefone_formatado(?string $telefone): string
{
    $digits = telefone_normalizado((string) $telefone);
    if (!telefone_valido($digits)) {
        return trim((string) $telefone) !== '' ? (string) $telefone : 'Nao informado';
    }

    $semPais = substr($digits, 2);
    $ddd = substr($semPais, 0, 2);
    $numero = substr($semPais, 2);

    if (strlen($numero) === 9) {
        return '+55 (' . $ddd . ') ' . substr($numero, 0, 5) . '-' . substr($numero, 5);
    }

    return '+55 (' . $ddd . ') ' . substr($numero, 0, 4) . '-' . substr($numero, 4);
}

function whatsapp_api_configurada(): bool
{
    return env_value('CINE_WHATSAPP_PHONE_NUMBER_ID', WHATSAPP_PHONE_NUMBER_ID) !== ''
        && env_value('CINE_WHATSAPP_API_TOKEN', WHATSAPP_API_TOKEN) !== '';
}

function whatsapp_mensagem_pedido(array $pedido): string
{
    $assentos = assentos_texto($pedido['assentos'] ?? null);
    $codigo = (string) ($pedido['codigo_acesso'] ?? '');

    return "Ola, " . ($pedido['comprador_nome'] ?: 'tudo bem?') . "!\n"
        . "Seu pedido do CineEtec foi registrado.\n"
        . "Filme: " . ($pedido['filme'] ?? '') . "\n"
        . "Sessao: " . date_br($pedido['data'] ?? '') . " as " . time_br($pedido['horario_inicio'] ?? '') . "\n"
        . "Assento(s): " . $assentos . "\n"
        . "Codigo para consultar: " . $codigo . "\n"
        . "Status: " . status_nome((string) ($pedido['status'] ?? 'pendente')) . "\n"
        . "Guarde esse codigo para acompanhar o pagamento.";
}

function whatsapp_web_url(string $telefone, string $mensagem): string
{
    return 'https://wa.me/' . telefone_normalizado($telefone) . '?text=' . rawurlencode($mensagem);
}

function registrar_whatsapp_log(?int $pedidoId, string $telefone, string $mensagem, string $status, string $resposta = ''): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO whatsapp_logs (pedido_id, telefone, mensagem, status, resposta)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$pedidoId, telefone_normalizado($telefone), $mensagem, $status, $resposta]);
    } catch (Throwable $exception) {
        error_log('CineEtec WhatsApp log warning: ' . $exception->getMessage());
    }
}

function enviar_whatsapp_api(int $pedidoId, string $telefone, string $mensagem): array
{
    if (!telefone_valido($telefone)) {
        return ['ok' => false, 'message' => 'Telefone invalido para WhatsApp.'];
    }

    if (!whatsapp_api_configurada()) {
        return ['ok' => false, 'message' => 'Configure CINE_WHATSAPP_PHONE_NUMBER_ID e CINE_WHATSAPP_API_TOKEN para envio automatico.'];
    }

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'message' => 'A extensao cURL do PHP precisa estar ativa para enviar pela API.'];
    }

    $version = env_value('CINE_WHATSAPP_GRAPH_VERSION', WHATSAPP_GRAPH_VERSION);
    $phoneNumberId = env_value('CINE_WHATSAPP_PHONE_NUMBER_ID', WHATSAPP_PHONE_NUMBER_ID);
    $token = env_value('CINE_WHATSAPP_API_TOKEN', WHATSAPP_API_TOKEN);
    $url = 'https://graph.facebook.com/' . rawurlencode($version) . '/' . rawurlencode($phoneNumberId) . '/messages';
    $payload = json_encode([
        'messaging_product' => 'whatsapp',
        'to' => telefone_normalizado($telefone),
        'type' => 'text',
        'text' => [
            'preview_url' => false,
            'body' => $mensagem,
        ],
    ], JSON_UNESCAPED_UNICODE);

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($curl);
    $error = curl_error($curl);
    $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($response === false || $statusCode < 200 || $statusCode >= 300) {
        $message = $error !== '' ? $error : ('Resposta HTTP ' . $statusCode . ': ' . (string) $response);
        registrar_whatsapp_log($pedidoId, $telefone, $mensagem, 'falhou', $message);
        return ['ok' => false, 'message' => 'Falha no envio automatico: ' . $message];
    }

    registrar_whatsapp_log($pedidoId, $telefone, $mensagem, 'enviado', (string) $response);
    return ['ok' => true, 'message' => 'Mensagem enviada pelo WhatsApp API.'];
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function ensure_login_attempts_table(): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    db()->exec(
        "CREATE TABLE IF NOT EXISTS login_tentativas (
            id int(11) NOT NULL AUTO_INCREMENT,
            email varchar(160) NOT NULL,
            ip varchar(45) NOT NULL,
            sucesso tinyint(1) NOT NULL DEFAULT 0,
            created_at timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id),
            KEY login_tentativas_busca_idx (email, ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $ensured = true;
}

function login_blocked(string $email): bool
{
    ensure_login_attempts_table();
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_tentativas
         WHERE email = ? AND ip = ? AND sucesso = 0
         AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
    );
    $stmt->execute([$email, client_ip()]);

    return (int) $stmt->fetchColumn() >= 5;
}

function record_login_attempt(string $email, bool $success): void
{
    ensure_login_attempts_table();

    if ($success) {
        $stmt = db()->prepare('DELETE FROM login_tentativas WHERE email = ? AND ip = ?');
        $stmt->execute([$email, client_ip()]);
        return;
    }

    $stmt = db()->prepare('INSERT INTO login_tentativas (email, ip, sucesso) VALUES (?, ?, 0)');
    $stmt->execute([$email, client_ip()]);

    db()->exec('DELETE FROM login_tentativas WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
}
