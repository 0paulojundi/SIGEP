<?php
declare(strict_types=1);

namespace Sigep\Support;

use Sigep\Core\Env;
use Sigep\Database\Connection;

/**
 * Diagnóstico de instalação (banco, variáveis de ambiente, tabelas, URL recebida).
 * Só responde com DIAGNOSTICO_TOKEN definido (12+ caracteres) e informado em ?diagnostico=TOKEN.
 * Nunca mostra a senha do banco. Use para descobrir por que o banco não conecta na hospedagem e REMOVA a variável depois.
 */
final class Diagnostico
{
    private const TABELAS = ['usuarios', 'alunos', 'instituicao', 'disponibilidades', 'agendamentos', 'reunioes', 'notificacoes', 'auditoria', 'password_resets', 'login_attempts', 'sessions', 'locks'];

    public static function permitido(string $informado): bool
    {
        $token = (string) Env::get('DIAGNOSTICO_TOKEN', '');
        return strlen($token) >= 12 && hash_equals($token, $informado);
    }

    /** @return array<string,mixed> */
    public static function executar(): array
    {
        return [
            'ok' => true,
            'aviso' => 'Diagnóstico ativo. Remova DIAGNOSTICO_TOKEN das variáveis de ambiente quando terminar.',
            'php' => [
                'versao' => PHP_VERSION,
                'sapi' => PHP_SAPI,
                'extensoes' => array_combine(['pdo_mysql', 'mbstring', 'openssl', 'ctype', 'session', 'json'], array_map('extension_loaded', ['pdo_mysql', 'mbstring', 'openssl', 'ctype', 'session', 'json'])),
                'disco_gravavel' => is_dir(dirname(__DIR__, 2) . '/storage') && is_writable(dirname(__DIR__, 2) . '/storage'),
            ],
            'requisicao' => self::requisicao(),
            'ambiente' => self::ambiente(),
            'banco' => self::banco(),
        ];
    }

    /** @return array<string,mixed> */
    private static function requisicao(): array
    {
        $x = [];
        foreach ($_SERVER as $k => $v) {
            if (is_string($v) && str_starts_with($k, 'HTTP_X_') ) {
                $x[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
            }
        }
        return [
            'metodo' => $_SERVER['REQUEST_METHOD'] ?? null,
            'request_uri' => $_SERVER['REQUEST_URI'] ?? null,
            'script_name' => $_SERVER['SCRIPT_NAME'] ?? null,
            'host' => $_SERVER['HTTP_HOST'] ?? null,
            'parametros_get' => array_keys($_GET),
            'cabecalhos_x' => $x,
        ];
    }

    /** @return array<string,string> */
    private static function ambiente(): array
    {
        $out = [];
        foreach (['STORAGE_DRIVER', 'DB_DRIVER', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_SSL', 'DB_SSL_CA', 'DB_SSL_VERIFY', 'APP_ENV', 'APP_URL', 'SEED_DEMO', 'MAIL_DRIVER'] as $k) {
            $v = Env::get($k);
            $out[$k] = ($v === null || $v === '') ? '(não definida)' : $v;
        }
        $senha = (string) Env::get('DB_PASS', '');
        $out['DB_PASS'] = $senha === '' ? '(NÃO DEFINIDA)' : 'definida (' . strlen($senha) . ' caracteres)';
        $out['VERCEL'] = getenv('VERCEL') !== false && getenv('VERCEL') !== '' ? (string) getenv('VERCEL') : '(não definida)';
        return $out;
    }

    /** @return array<string,mixed> */
    private static function banco(): array
    {
        if (strtolower((string) Env::get('STORAGE_DRIVER', 'file')) !== 'pdo') {
            return ['conectou' => false, 'erro' => 'STORAGE_DRIVER não é "pdo": o sistema está usando arquivos, não o banco.', 'dica' => 'Defina STORAGE_DRIVER=pdo nas variáveis de ambiente e faça um novo deploy.'];
        }
        $t0 = microtime(true);
        try {
            $pdo = (new Connection())->pdo();
        } catch (\Throwable $e) {
            $msg = self::sanear($e->getMessage());
            return ['conectou' => false, 'erro' => $msg, 'dica' => self::dica($msg), 'tempo_ms' => (int) round((microtime(true) - $t0) * 1000)];
        }
        $out = ['conectou' => true, 'tempo_ms' => (int) round((microtime(true) - $t0) * 1000)];
        try {
            $out['servidor'] = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $out['banco'] = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
            $tls = $pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(\PDO::FETCH_NUM);
            $out['tls'] = ($tls && $tls[1] !== '') ? 'sim (' . $tls[1] . ')' : 'não (conexão sem criptografia)';
            $existentes = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
            $faltam = array_values(array_diff(self::TABELAS, $existentes));
            $out['tabelas_faltando'] = $faltam;
            if (!in_array('usuarios', $faltam, true)) {
                $out['usuarios_cadastrados'] = (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
            }
            if ($faltam) {
                $out['dica'] = 'Importe database/schema.sql no banco (faltam: ' . implode(', ', $faltam) . ').';
            } elseif (($out['usuarios_cadastrados'] ?? 0) === 0) {
                $out['dica'] = 'Banco conectado, mas sem usuários: rode database/primeiro-admin.sql para criar o primeiro administrador.';
            }
        } catch (\Throwable $e) {
            $out['erro_ao_consultar'] = self::sanear($e->getMessage());
        }
        return $out;
    }

    private static function sanear(string $msg): string
    {
        $senha = (string) Env::get('DB_PASS', '');
        if ($senha !== '') {
            $msg = str_replace($senha, '***', $msg);
        }
        // Mensagens do sistema operacional podem vir fora de UTF-8 (ex.: Windows em português) e quebrariam o JSON.
        return mb_convert_encoding($msg, 'UTF-8', 'UTF-8, ISO-8859-1');
    }

    private static function dica(string $m): string
    {
        $m = strtolower($m);
        return match (true) {
            str_contains($m, 'banco não configurado') => 'Faltam DB_NAME e/ou DB_USER nas variáveis de ambiente (confira os nomes: exatamente DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS). Depois de criar/alterar variáveis na Vercel é preciso fazer um NOVO deploy.',
            str_contains($m, 'pdo_mysql') => 'A extensão pdo_mysql não está carregada no PHP desta hospedagem.',
            str_contains($m, 'getaddrinfo'), str_contains($m, 'nenhum host'), str_contains($m, 'name or service not known'), str_contains($m, 'php_network_getaddresses') => 'O servidor DB_HOST não foi encontrado: confira o endereço (use o host público do provedor, nunca 127.0.0.1/localhost).',
            str_contains($m, 'authentication method'), str_contains($m, 'auth_gssapi'), str_contains($m, 'caching_sha2'), str_contains($m, 'mysql_native_password') => 'O método de login do usuário não é aceito pelo PHP: recrie o usuário no banco com mysql_native_password (ou caching_sha2_password com DB_SSL=true).',
            str_contains($m, 'access denied') => 'Usuário ou senha do banco incorretos, ou o usuário não pode entrar a partir da Vercel (alguns provedores exigem liberar o IP; na Vercel o IP muda, então libere todos ou use a conexão pública do provedor).',
            str_contains($m, 'unknown database') => 'O banco informado em DB_NAME não existe nesse servidor: crie-o ou corrija o nome.',
            str_contains($m, 'insecure transport'), str_contains($m, 'ssl is required'), str_contains($m, 'require_secure_transport'), str_contains($m, 'must use ssl') => 'O banco exige TLS: defina DB_SSL=true.',
            str_contains($m, 'cannot connect to mysql using ssl'), str_contains($m, 'ssl connection error') => 'Não foi possível abrir a conexão TLS: se o banco NÃO usa TLS, deixe DB_SSL=false; se usa, confira DB_SSL_CA e DB_SSL_VERIFY (certificado do provedor).',
            str_contains($m, 'certificate verify failed'), str_contains($m, 'ssl operation failed'), str_contains($m, 'self signed') => 'Falha na verificação do certificado TLS: use o certificado do provedor (DB_SSL_CA=certs/arquivo.pem) ou, só para testar, DB_SSL_VERIFY=false.',
            str_contains($m, 'timed out'), str_contains($m, 'timeout') => 'Tempo esgotado ao conectar: confira DB_PORT e se o banco aceita conexões de fora (firewall / lista de IPs permitidos).',
            str_contains($m, 'connection refused'), str_contains($m, 'recusou') => 'Conexão recusada: porta errada ou o banco não aceita conexões externas.',
            default => 'Veja a mensagem de erro acima e os logs da função na Vercel (Deployments → Functions → Logs).',
        };
    }
}
