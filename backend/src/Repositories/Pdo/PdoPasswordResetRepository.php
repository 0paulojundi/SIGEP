<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Repositories\Contracts\PasswordResetRepositoryInterface;

/** Tabela `password_resets`. Só o hash do token é gravado. */
final class PdoPasswordResetRepository extends PdoRepository implements PasswordResetRepositoryInterface
{
    protected string $table = 'password_resets';
    protected string $prefix = 'T';
    protected int $pad = 6;
    protected array $indices = ['usuario_id' => 'usuarioId', 'token_hash' => 'tokenHash'];

    public function findByHash(string $tokenHash): ?array
    {
        return $this->selecionar('token_hash = :h', ['h' => $tokenHash])[0] ?? null;
    }

    public function invalidarDoUsuario(string $usuarioId): void
    {
        foreach ($this->selecionar('usuario_id = :u', ['u' => $usuarioId]) as $t) {
            if (empty($t['usadoEm'])) {
                $this->update($t['id'], ['usadoEm' => date('c')]);
            }
        }
    }
}
