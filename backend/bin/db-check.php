<?php
declare(strict_types=1);

/**
 * Testa a conexão com o banco configurado no .env e confere as tabelas: php backend/bin/db-check.php
 * Não altera nada no banco (só SELECT / SHOW).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../bootstrap.php';

use Sigep\Database\Connection;

try {
    $pdo = (new Connection())->pdo();
} catch (Throwable $e) {
    fwrite(STDERR, "ERRO: " . $e->getMessage() . "\n");
    exit(1);
}

$versao = $pdo->query('SELECT VERSION()')->fetchColumn();
$banco = $pdo->query('SELECT DATABASE()')->fetchColumn();
echo "Conectado: $banco (servidor $versao)\n";

$tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo count($tabelas) . " tabela(s): " . implode(', ', $tabelas) . "\n";

// Tabelas que os repositórios PDO já existentes esperam encontrar.
$esperadas = [];
foreach (glob(__DIR__ . '/../src/Repositories/Pdo/Pdo*Repository.php') ?: [] as $arquivo) {
    $classe = 'Sigep\\Repositories\\Pdo\\' . basename($arquivo, '.php');
    $ref = new ReflectionClass($classe);
    if ($ref->isAbstract()) {
        continue;
    }
    $esperadas[$ref->getShortName()] = $ref->getProperty('table')->getDefaultValue();
}
$falhou = false;
foreach ($esperadas as $repo => $tabela) {
    $ok = in_array($tabela, $tabelas, true);
    $falhou = $falhou || !$ok;
    echo ($ok ? '  OK    ' : '  FALTA ') . "$repo → tabela `$tabela`\n";
}
// Tabelas de infraestrutura (sem repositório): sessões de login e trava da agenda.
foreach (['sessions' => 'sessões de login', 'locks' => 'trava da agenda'] as $tabela => $para) {
    $ok = in_array($tabela, $tabelas, true);
    $falhou = $falhou || !$ok;
    echo ($ok ? '  OK    ' : '  FALTA ') . "$para → tabela `$tabela`\n";
}
exit($falhou ? 2 : 0);
