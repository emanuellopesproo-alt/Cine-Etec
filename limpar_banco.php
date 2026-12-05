<?php
/**
 * SCRIPT TEMPORÁRIO - Execute uma vez e depois DELETE este arquivo!
 * Limpa todas as tabelas do banco de dados remoto.
 */

$dbHost = 'sql311.infinityfree.com';
$dbName = 'if0_41772938_cine';
$dbUser = 'if0_41772938';
$dbPass = 'mysterbr77';

try {
    $pdo = new PDO(
        "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // Listar tabelas
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    if (empty($tables)) {
        echo "✅ Banco de dados já está vazio!<br><br>";
    } else {
        echo "📋 Tabelas encontradas: " . count($tables) . "<br><br>";

        // Desabilitar verificação de chaves estrangeiras
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

        foreach ($tables as $table) {
            $pdo->exec("DROP TABLE IF EXISTS `$table`");
            echo "🗑️ Tabela '$table' removida.<br>";
        }

        // Reabilitar verificação de chaves estrangeiras
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

        echo "<br><br>✅ Todas as tabelas foram removidas com sucesso!<br>";
        echo "📌 Agora faça o upload dos arquivos atualizados e acesse o site.<br>";
        echo "🔧 O sistema irá recriar as tabelas automaticamente.<br><br>";
    }

    // Listar tabelas restantes (deve estar vazio)
    $tablesAfter = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    echo "📊 Tabelas restantes: " . count($tablesAfter) . "<br>";

} catch (PDOException $e) {
    echo "❌ Erro de conexão: " . $e->getMessage() . "<br>";
    echo "<br>Verifique se o servidor MySQL da InfinityFree está aceitando conexões remotas.";
}

echo "<br><br><strong>⚠️ IMPORTANTE: DELETE este arquivo depois de usar!</strong>";
?>