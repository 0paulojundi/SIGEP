<?php
declare(strict_types=1);

/** Ponto de entrada da API. Servidor local: php -S localhost:8000 -t backend backend/index.php */
require __DIR__ . '/bootstrap.php';

use Sigep\Core\HttpException;
use Sigep\Core\Request;
use Sigep\Core\Response;
use Sigep\Support\Diagnostico;

// Diagnóstico de instalação: /api/qualquer-coisa?diagnostico=TOKEN (só com DIAGNOSTICO_TOKEN definido).
// Fica ANTES do roteador de propósito: funciona mesmo quando o caminho da API chega errado à função.
if (isset($_GET['diagnostico'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!Diagnostico::permitido((string) $_GET['diagnostico'])) {
        http_response_code(404); // igual a uma rota inexistente: não revela que o diagnóstico existe
        echo json_encode(['ok' => false, 'error' => ['code' => 'nao_encontrado', 'message' => 'Rota não encontrada.']]);
        exit;
    }
    echo json_encode(Diagnostico::executar(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

try {
    $kernel = Sigep\App::create();
    $kernel->handle(Request::capture())->send();
} catch (HttpException $e) {
    Response::error($e->status, $e->errorCode, $e->getMessage())->send();
} catch (Throwable $e) {
    error_log('[SIGEP] ' . get_class($e) . ': ' . $e->getMessage());
    Response::error(500, 'erro_interno', 'Erro interno do servidor.')->send();
}
