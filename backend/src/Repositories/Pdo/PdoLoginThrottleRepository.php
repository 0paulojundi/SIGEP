<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Database\Connection;
use Sigep\Repositories\Contracts\LoginThrottleRepositoryInterface;

/** Tabela `login_attempts`: conta tentativas de login por chave (e-mail + IP). */
final class PdoLoginThrottleRepository implements LoginThrottleRepositoryInterface
{
    protected string $table = 'login_attempts';

    public function __construct(private Connection $db) {}

    public function tentativasRecentes(string $chave, int $janelaSeg): int
    {
        $st = $this->db->pdo()->prepare('SELECT COUNT(*) FROM login_attempts WHERE chave = :c AND quando >= :l');
        $st->execute(['c' => $chave, 'l' => time() - $janelaSeg]);
        return (int) $st->fetchColumn();
    }

    public function registrar(string $chave): void
    {
        $this->db->pdo()->prepare('INSERT INTO login_attempts (chave, quando) VALUES (:c, :q)')
            ->execute(['c' => $chave, 'q' => time()]);
    }

    public function limpar(string $chave): void
    {
        $this->db->pdo()->prepare('DELETE FROM login_attempts WHERE chave = :c')->execute(['c' => $chave]);
    }
}
