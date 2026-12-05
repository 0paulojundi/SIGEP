<?php
declare(strict_types=1);

namespace Sigep\Database;

use Sigep\Core\Env;

/**
 * Conexão PDO — só é aberta quando STORAGE_DRIVER=pdo.
 * Credenciais vêm do .env (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS), nunca do código.
 * Para testar a conexão: php backend/bin/db-check.php
 */
final class Connection
{
    private const DRIVERS = ['mysql'];

    private ?\PDO $pdo = null;

    public function pdo(): \PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        $cfg = require __DIR__ . '/../../config/database.php';
        if (!in_array($cfg['driver'], self::DRIVERS, true)) {
            throw new \RuntimeException("DB_DRIVER '{$cfg['driver']}' não suportado (use: " . implode(', ', self::DRIVERS) . ').');
        }
        if (!extension_loaded('pdo_' . $cfg['driver'])) {
            throw new \RuntimeException("Falta a extensão PHP 'pdo_{$cfg['driver']}'. Ative-a no php.ini.");
        }
        if ($cfg['name'] === '' || $cfg['user'] === '') {
            throw new \RuntimeException('Banco não configurado: preencha DB_NAME, DB_USER e DB_PASS no .env.');
        }
        $dsn = sprintf('%s:host=%s;port=%d;dbname=%s;charset=%s', $cfg['driver'], $cfg['host'], $cfg['port'], $cfg['name'], $cfg['charset']);
        $opcoes = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false, // prepared statements reais: proteção contra SQL Injection
            \PDO::ATTR_TIMEOUT => max(1, Env::int('DB_TIMEOUT', 10)),
        ];
        // Bancos em nuvem (TiDB, Aiven, PlanetScale...) exigem TLS (DB_SSL=true).
        // Certificado: DB_SSL_CA (caminho relativo à raiz do projeto ou absoluto) ou, se vazio, certs/cacert.pem (conjunto de
        // autoridades da Mozilla, já incluído no projeto), com os certificados do sistema como último recurso.
        // DB_SSL_VERIFY=false desliga a conferência do certificado (não recomendado).
        if (Env::bool('DB_SSL', false)) {
            $raiz = dirname(__DIR__, 3);
            $ca = (string) Env::get('DB_SSL_CA', '');
            if ($ca !== '' && !preg_match('#^([A-Za-z]:[\\/]|/)#', $ca)) {
                $ca = $raiz . '/' . $ca;
            }
            $candidatos = $ca !== '' ? [$ca] : [$raiz . '/certs/cacert.pem', '/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt'];
            foreach ($candidatos as $caminho) {
                if (is_file($caminho)) {
                    $opcoes[\PDO::MYSQL_ATTR_SSL_CA] = $caminho;
                    break;
                }
            }
            if (!isset($opcoes[\PDO::MYSQL_ATTR_SSL_CA])) {
                // Sem nenhum certificado o PHP abriria a conexão SEM criptografia: melhor falhar com um aviso claro.
                throw new \RuntimeException('DB_SSL=true, mas nenhum certificado foi encontrado (procurei em: ' . implode(', ', $candidatos) . '). Confira DB_SSL_CA ou se a pasta certs/ foi enviada.');
            }
            $opcoes[\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = Env::bool('DB_SSL_VERIFY', true);
        }
        try {
            $this->pdo = new \PDO($dsn, $cfg['user'], $cfg['pass'], $opcoes);
        } catch (\PDOException $e) {
            // Relança sem a pilha original, que traria usuário/senha como argumentos do construtor.
            throw new \RuntimeException("Falha ao conectar em {$cfg['host']}:{$cfg['port']}/{$cfg['name']}: " . $e->getMessage(), (int) $e->getCode());
        }
        return $this->pdo;
    }
}
