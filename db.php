<?php
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

function db_env(string $name, string $default = ''): string
{
    $value = getenv($name);

    return $value === false ? $default : (string)$value;
}

function db_is_local_environment(): bool
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host) ?? $host;

    if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        return true;
    }

    $documentRoot = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');

    if (stripos($documentRoot, 'xampp') !== false) {
        return true;
    }

    return PHP_SAPI === 'cli' && stripos((string)getcwd(), 'xampp') !== false;
}

function db_config(): array
{
    $hasEnvConfig = db_env('DB_HOST') !== ''
        || db_env('MYSQL_HOST') !== ''
        || db_env('DB_NAME') !== ''
        || db_env('MYSQL_DATABASE') !== '';

    if ($hasEnvConfig) {
        return [
            'host' => db_env('DB_HOST', db_env('MYSQL_HOST', '127.0.0.1')),
            'user' => db_env('DB_USER', db_env('MYSQL_USER', 'root')),
            'pass' => db_env('DB_PASS', db_env('MYSQL_PASSWORD', '')),
            'name' => db_env('DB_NAME', db_env('MYSQL_DATABASE', 'caeli_pars')),
            'port' => (int)db_env('DB_PORT', db_env('MYSQL_PORT', '3306')),
        ];
    }

    if (db_is_local_environment()) {
        return [
            'host' => '127.0.0.1',
            'user' => 'root',
            'pass' => '',
            'name' => 'caeli_pars',
            'port' => 3306,
        ];
    }

    return [
        'host' => 'sql103.infinityfree.com',
        'user' => 'if0_43344971',
        'pass' => 'p369W68J5LZS',
        'name' => 'if0_43344971_caelis',
        'port' => 3306,
    ];
}

function db_can_create_database(string $host): bool
{
    return in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true);
}

function db_column_exists($conn, string $table, string $column): bool
{
    $tableEscaped = mysqli_real_escape_string($conn, $table);
    $columnEscaped = mysqli_real_escape_string($conn, $column);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$tableEscaped}` LIKE '{$columnEscaped}'");
    $exists = $result && mysqli_num_rows($result) > 0;

    if ($result) {
        mysqli_free_result($result);
    }

    return $exists;
}

function db_index_exists($conn, string $table, string $index): bool
{
    $tableEscaped = mysqli_real_escape_string($conn, $table);
    $indexEscaped = mysqli_real_escape_string($conn, $index);
    $result = mysqli_query($conn, "SHOW INDEX FROM `{$tableEscaped}` WHERE Key_name = '{$indexEscaped}'");
    $exists = $result && mysqli_num_rows($result) > 0;

    if ($result) {
        mysqli_free_result($result);
    }

    return $exists;
}

function db_ensure_columns($conn, string $table, array $columns): bool
{
    foreach ($columns as $column => $alterSql) {
        if (!db_column_exists($conn, $table, (string)$column) && !mysqli_query($conn, (string)$alterSql)) {
            return false;
        }
    }

    return true;
}

function db_ensure_indexes($conn, string $table, array $indexes): bool
{
    foreach ($indexes as $index => $createSql) {
        if (!db_index_exists($conn, $table, (string)$index) && !mysqli_query($conn, (string)$createSql)) {
            return false;
        }
    }

    return true;
}

function db_ensure_hotel_schema($conn): bool
{
    $tableSql = "
        CREATE TABLE IF NOT EXISTS reservas (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            codigo VARCHAR(32) NOT NULL UNIQUE,
            status ENUM('nova', 'em atendimento', 'confirmada', 'cancelada') NOT NULL DEFAULT 'nova',
            nome VARCHAR(120) NOT NULL,
            telefone VARCHAR(40) NOT NULL,
            email VARCHAR(160) DEFAULT NULL,
            cpf VARCHAR(14) DEFAULT NULL,
            checkin DATE NOT NULL,
            checkout DATE NOT NULL,
            diarias INT UNSIGNED NOT NULL DEFAULT 0,
            hospedes_qtd INT UNSIGNED NOT NULL DEFAULT 1,
            hospedes VARCHAR(50) NOT NULL,
            tipo VARCHAR(50) NOT NULL,
            interesses TEXT,
            observacoes TEXT,
            valor_orcamento DECIMAL(10,2) DEFAULT NULL,
            valor_diarias DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            valor_atividades DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            valor_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            atividades_qtd INT UNSIGNED NOT NULL DEFAULT 0,
            orcamento_observacoes TEXT,
            orcamento_enviado TINYINT(1) NOT NULL DEFAULT 0,
            orcamento_enviado_em DATETIME DEFAULT NULL,
            pagamento_provedor VARCHAR(40) DEFAULT NULL,
            pagamento_id VARCHAR(80) DEFAULT NULL,
            pagamento_status VARCHAR(40) DEFAULT NULL,
            pagamento_qr_code TEXT,
            pagamento_qr_code_base64 LONGTEXT,
            pagamento_url TEXT,
            pagamento_erro TEXT,
            pagamento_criado_em DATETIME DEFAULT NULL,
            email_hotel_enviado TINYINT(1) NOT NULL DEFAULT 0,
            email_cliente_enviado TINYINT(1) NOT NULL DEFAULT 0,
            email_enviado_em DATETIME DEFAULT NULL,
            email_erro TEXT,
            criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            atualizado_em DATETIME DEFAULT NULL,
            INDEX idx_status (status),
            INDEX idx_orcamento_enviado (orcamento_enviado),
            INDEX idx_pagamento_status (pagamento_status),
            INDEX idx_criado_em (criado_em),
            INDEX idx_periodo (checkin, checkout)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";

    if (!mysqli_query($conn, $tableSql)) {
        return false;
    }

    $columns = [
        'cpf' => 'ALTER TABLE reservas ADD COLUMN cpf VARCHAR(14) DEFAULT NULL AFTER email',
        'diarias' => 'ALTER TABLE reservas ADD COLUMN diarias INT UNSIGNED NOT NULL DEFAULT 0 AFTER checkout',
        'hospedes_qtd' => 'ALTER TABLE reservas ADD COLUMN hospedes_qtd INT UNSIGNED NOT NULL DEFAULT 1 AFTER diarias',
        'valor_orcamento' => 'ALTER TABLE reservas ADD COLUMN valor_orcamento DECIMAL(10,2) DEFAULT NULL AFTER observacoes',
        'valor_diarias' => 'ALTER TABLE reservas ADD COLUMN valor_diarias DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER valor_orcamento',
        'valor_atividades' => 'ALTER TABLE reservas ADD COLUMN valor_atividades DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER valor_diarias',
        'valor_total' => 'ALTER TABLE reservas ADD COLUMN valor_total DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER valor_atividades',
        'atividades_qtd' => 'ALTER TABLE reservas ADD COLUMN atividades_qtd INT UNSIGNED NOT NULL DEFAULT 0 AFTER valor_total',
        'orcamento_observacoes' => 'ALTER TABLE reservas ADD COLUMN orcamento_observacoes TEXT AFTER atividades_qtd',
        'orcamento_enviado' => 'ALTER TABLE reservas ADD COLUMN orcamento_enviado TINYINT(1) NOT NULL DEFAULT 0 AFTER orcamento_observacoes',
        'orcamento_enviado_em' => 'ALTER TABLE reservas ADD COLUMN orcamento_enviado_em DATETIME DEFAULT NULL AFTER orcamento_enviado',
        'pagamento_provedor' => 'ALTER TABLE reservas ADD COLUMN pagamento_provedor VARCHAR(40) DEFAULT NULL AFTER orcamento_enviado_em',
        'pagamento_id' => 'ALTER TABLE reservas ADD COLUMN pagamento_id VARCHAR(80) DEFAULT NULL AFTER pagamento_provedor',
        'pagamento_status' => 'ALTER TABLE reservas ADD COLUMN pagamento_status VARCHAR(40) DEFAULT NULL AFTER pagamento_id',
        'pagamento_qr_code' => 'ALTER TABLE reservas ADD COLUMN pagamento_qr_code TEXT AFTER pagamento_status',
        'pagamento_qr_code_base64' => 'ALTER TABLE reservas ADD COLUMN pagamento_qr_code_base64 LONGTEXT AFTER pagamento_qr_code',
        'pagamento_url' => 'ALTER TABLE reservas ADD COLUMN pagamento_url TEXT AFTER pagamento_qr_code_base64',
        'pagamento_erro' => 'ALTER TABLE reservas ADD COLUMN pagamento_erro TEXT AFTER pagamento_url',
        'pagamento_criado_em' => 'ALTER TABLE reservas ADD COLUMN pagamento_criado_em DATETIME DEFAULT NULL AFTER pagamento_erro',
        'email_hotel_enviado' => 'ALTER TABLE reservas ADD COLUMN email_hotel_enviado TINYINT(1) NOT NULL DEFAULT 0 AFTER orcamento_enviado_em',
        'email_cliente_enviado' => 'ALTER TABLE reservas ADD COLUMN email_cliente_enviado TINYINT(1) NOT NULL DEFAULT 0 AFTER email_hotel_enviado',
        'email_enviado_em' => 'ALTER TABLE reservas ADD COLUMN email_enviado_em DATETIME DEFAULT NULL AFTER email_cliente_enviado',
        'email_erro' => 'ALTER TABLE reservas ADD COLUMN email_erro TEXT AFTER email_enviado_em',
    ];

    if (!db_ensure_columns($conn, 'reservas', $columns)) {
        return false;
    }

    return db_ensure_indexes($conn, 'reservas', [
        'idx_orcamento_enviado' => 'CREATE INDEX idx_orcamento_enviado ON reservas (orcamento_enviado)',
        'idx_pagamento_status' => 'CREATE INDEX idx_pagamento_status ON reservas (pagamento_status)',
    ]);
}

function db_ensure_restaurant_schema($conn): bool
{
    $tableSql = "
        CREATE TABLE IF NOT EXISTS reservas_restaurante (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            codigo VARCHAR(32) NOT NULL UNIQUE,
            status ENUM('nova', 'em atendimento', 'confirmada', 'cancelada') NOT NULL DEFAULT 'nova',
            nome VARCHAR(120) NOT NULL,
            telefone VARCHAR(40) NOT NULL,
            data_reserva DATE NOT NULL,
            servico VARCHAR(40) NOT NULL,
            pessoas_qtd INT UNSIGNED NOT NULL DEFAULT 1,
            valor_por_pessoa DECIMAL(10,2) DEFAULT NULL,
            valor_total DECIMAL(10,2) DEFAULT NULL,
            observacoes TEXT,
            criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            atualizado_em DATETIME DEFAULT NULL,
            INDEX idx_rest_status (status),
            INDEX idx_rest_servico (servico),
            INDEX idx_rest_data (data_reserva),
            INDEX idx_rest_criado_em (criado_em)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";

    if (!mysqli_query($conn, $tableSql)) {
        return false;
    }

    $columns = [
        'telefone' => 'ALTER TABLE reservas_restaurante ADD COLUMN telefone VARCHAR(40) NOT NULL AFTER nome',
        'valor_por_pessoa' => 'ALTER TABLE reservas_restaurante ADD COLUMN valor_por_pessoa DECIMAL(10,2) DEFAULT NULL AFTER pessoas_qtd',
        'valor_total' => 'ALTER TABLE reservas_restaurante ADD COLUMN valor_total DECIMAL(10,2) DEFAULT NULL AFTER valor_por_pessoa',
        'observacoes' => 'ALTER TABLE reservas_restaurante ADD COLUMN observacoes TEXT AFTER valor_total',
        'atualizado_em' => 'ALTER TABLE reservas_restaurante ADD COLUMN atualizado_em DATETIME DEFAULT NULL AFTER criado_em',
    ];

    if (!db_ensure_columns($conn, 'reservas_restaurante', $columns)) {
        return false;
    }

    // Total desconhecido em refeições por quilo; preservar os valores históricos.
    foreach (['valor_por_pessoa', 'valor_total'] as $column) {
        $result = mysqli_query($conn, "SHOW COLUMNS FROM reservas_restaurante LIKE '$column'");
        if (!$result) return false;
        $definition = mysqli_fetch_assoc($result);
        mysqli_free_result($result);
        if ($definition && $definition['Null'] !== 'YES'
            && !mysqli_query($conn, "ALTER TABLE reservas_restaurante MODIFY $column DECIMAL(10,2) DEFAULT NULL")) {
            return false;
        }
    }

    return db_ensure_indexes($conn, 'reservas_restaurante', [
        'idx_rest_status' => 'CREATE INDEX idx_rest_status ON reservas_restaurante (status)',
        'idx_rest_servico' => 'CREATE INDEX idx_rest_servico ON reservas_restaurante (servico)',
        'idx_rest_data' => 'CREATE INDEX idx_rest_data ON reservas_restaurante (data_reserva)',
        'idx_rest_criado_em' => 'CREATE INDEX idx_rest_criado_em ON reservas_restaurante (criado_em)',
    ]);
}

function db_connect()
{
    mysqli_report(MYSQLI_REPORT_OFF);

    $config = db_config();
    $conn = mysqli_connect($config['host'], $config['user'], $config['pass'], '', $config['port']);

    if (!$conn) {
        return false;
    }

    mysqli_set_charset($conn, 'utf8mb4');

    if (db_can_create_database((string)$config['host'])) {
        $database = '`' . str_replace('`', '``', (string)$config['name']) . '`';

        if (!mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS {$database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
            mysqli_close($conn);
            return false;
        }
    }

    if (!mysqli_select_db($conn, (string)$config['name'])) {
        mysqli_close($conn);
        return false;
    }

    if (!db_ensure_hotel_schema($conn) || !db_ensure_restaurant_schema($conn)) {
        mysqli_close($conn);
        return false;
    }

    return $conn;
}

function db_error_message($conn): string
{
    if (!$conn) {
        return 'Não foi possível conectar ao MySQL. No XAMPP, confira se o MySQL está ligado. Na hospedagem, confira usuário, senha e nome do banco.';
    }

    return mysqli_error($conn) ?: 'Erro desconhecido no banco de dados.';
}
