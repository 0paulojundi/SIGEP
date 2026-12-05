<?php
declare(strict_types=1);

/**
 * Carrega os dados de demonstração NO BANCO (STORAGE_DRIVER=pdo): php backend/bin/seed-pdo.php
 * Só grava se o banco ainda não tem usuários. Usa DEMO_PASSWORD do .env.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../bootstrap.php';

use Sigep\Core\Env;
use Sigep\Database\Connection;
use Sigep\Seed\DemoData;
use Sigep\Seed\PdoStore;

if (Env::get('STORAGE_DRIVER') !== 'pdo') {
    fwrite(STDERR, "Defina STORAGE_DRIVER=pdo no .env para usar este script.\n");
    exit(2);
}

$store = new PdoStore(new Connection());
if ($store->all('usuarios')) {
    echo "O banco já tem usuários: nada foi alterado. Para recarregar, apague as tabelas e rode o schema de novo.\n";
    exit(0);
}
DemoData::semear($store, (string) Env::get('DEMO_PASSWORD', ''));
echo "Dados de demonstração gravados no banco.\n";
