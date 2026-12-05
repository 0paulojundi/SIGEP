<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Repositories\Contracts\UsuarioRepositoryInterface;

/** Tabela `usuarios` (database/schema.sql). E-mail guardado em minúsculas, para busca sem diferença de caixa. */
final class PdoUsuarioRepository extends PdoRepository implements UsuarioRepositoryInterface
{
    protected string $table = 'usuarios';
    protected string $prefix = 'U';
    protected array $indices = ['email' => 'email', 'cpf' => 'cpf', 'perfil' => 'perfil'];

    protected function colunasDe(array $row): array
    {
        $colunas = parent::colunasDe($row);
        if (isset($colunas['email'])) {
            $colunas['email'] = mb_strtolower(trim($colunas['email']));
        }
        return $colunas;
    }

    public function findByEmail(string $email): ?array
    {
        return $this->selecionar('email = :e', ['e' => mb_strtolower(trim($email))])[0] ?? null;
    }

    public function findByCpf(string $cpf): ?array
    {
        return $cpf === '' ? null : ($this->selecionar('cpf = :c', ['c' => $cpf])[0] ?? null);
    }

    public function byPerfil(string $perfil): array
    {
        return $this->selecionar('perfil = :p', ['p' => $perfil]);
    }
}
