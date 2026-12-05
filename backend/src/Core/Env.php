<?php
declare(strict_types=1);

namespace Sigep\Core;

/**
 * Leitor de configuração. Nada sensível fica no código: tudo vem do ambiente.
 *
 * Ordem de prioridade (da maior para a menor):
 *   1. Env::set()        — usado pelos testes automatizados;
 *   2. variáveis de ambiente reais (painel da Vercel, Apache SetEnv, servidor) — getenv();
 *   3. arquivo .env      — conveniência para desenvolvimento local;
 *   4. valor padrão informado em get().
 * Assim, um .env esquecido no repositório ou no servidor NUNCA anula o que foi configurado no painel da hospedagem.
 */
final class Env
{
    /** @var array<string,string> definidos por Env::set (testes) */
    private static array $vars = [];
    /** @var array<string,string> lidos do arquivo .env */
    private static array $arquivo = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $v = trim($v);
            if ($v !== '' && ($v[0] === '"' || $v[0] === "'") && preg_match('/^(["\'])(.*?)\1(?:\s+#.*)?$/', $v, $m)) {
                $v = $m[2];                          // valor entre aspas (pode conter #)
            } else {
                $v = trim(preg_replace('/\s+#.*$/', '', $v) ?? $v); // remove comentário na mesma linha
            }
            self::$arquivo[trim($k)] = $v;
        }
    }

    public static function set(string $key, string $value): void
    {
        self::$vars[$key] = $value;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$vars)) {
            return self::$vars[$key];
        }
        $env = getenv($key);
        if ($env !== false) {
            return $env;
        }
        return self::$arquivo[$key] ?? $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        return $v === null || $v === '' ? $default : in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = self::get($key);
        return $v === null || $v === '' ? $default : (int) $v;
    }
}
