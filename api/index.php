<?php
declare(strict_types=1);

/**
 * Entrada da API na Vercel (runtime vercel-php). O vercel.json reescreve /api/<caminho> para esta função
 * com o caminho em ?__path=<caminho>; aqui reconstruímos a URL original para o roteador do SIGEP, em vez de
 * depender de como a plataforma preenche REQUEST_URI.
 * Fora da Vercel (Apache, servidor local) esta pasta não é usada: a API é atendida por backend/index.php.
 */
$restante = isset($_GET['__path']) ? trim((string) $_GET['__path'], '/') : '';
unset($_GET['__path']);
$consulta = http_build_query($_GET);

$_SERVER['REQUEST_URI'] = '/api' . ($restante !== '' ? '/' . $restante : '') . ($consulta !== '' ? '?' . $consulta : '');
$_SERVER['QUERY_STRING'] = $consulta;
$_SERVER['SCRIPT_NAME'] = '/index.php'; // faz o roteador manter o caminho completo (/api/...)

require __DIR__ . '/../backend/index.php';
