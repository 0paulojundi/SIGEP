<?php
declare(strict_types=1);

/**
 * Entrada da API na Vercel (runtime vercel-php). Neste runtime, ESTE arquivo é o roteador do servidor embutido do PHP:
 * toda requisição para /api/... chega aqui (vercel.json → "routes") e segue para o roteador do SIGEP.
 *
 * O caminho vem de REQUEST_URI, como o navegador pediu (/api/auth/login). Como segurança extra, se a plataforma
 * entregar a requisição reescrita para /api/index.php?__path=<caminho>, o caminho original é reconstruído daqui.
 * Fora da Vercel (Apache, servidor local) esta pasta não é usada: a API é atendida por backend/index.php.
 */
if (isset($_GET['__path'])) {
    $restante = trim((string) $_GET['__path'], '/');
    unset($_GET['__path']);
    $consulta = http_build_query($_GET);
    $_SERVER['REQUEST_URI'] = '/api' . ($restante !== '' ? '/' . $restante : '') . ($consulta !== '' ? '?' . $consulta : '');
    $_SERVER['QUERY_STRING'] = $consulta;
}
$_SERVER['SCRIPT_NAME'] = '/index.php'; // o roteador não deve deduzir a pasta pelo nome do script

require __DIR__ . '/../backend/index.php';
