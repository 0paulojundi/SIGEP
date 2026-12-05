<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Repositories\Contracts\AlunoRepositoryInterface;

/** Tabela `alunos`. A lista de responsáveis fica dentro do JSON (responsaveisIds) e é filtrada no PHP. */
final class PdoAlunoRepository extends PdoRepository implements AlunoRepositoryInterface
{
    protected string $table = 'alunos';
    protected string $prefix = 'X';

    public function byResponsavel(string $responsavelId): array
    {
        return array_values(array_filter(
            $this->all(),
            fn (array $a) => in_array($responsavelId, $a['responsaveisIds'] ?? [], true)
        ));
    }
}
