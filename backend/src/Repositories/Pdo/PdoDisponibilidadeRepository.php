<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Repositories\Contracts\DisponibilidadeRepositoryInterface;

/** Tabela `disponibilidades`. */
final class PdoDisponibilidadeRepository extends PdoRepository implements DisponibilidadeRepositoryInterface
{
    protected string $table = 'disponibilidades';
    protected string $prefix = 'D';
    protected array $indices = ['orientador_id' => 'orientadorId'];

    public function byOrientador(string $orientadorId): array
    {
        return $this->selecionar('orientador_id = :o', ['o' => $orientadorId]);
    }
}
