<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Repositories\Contracts\AuditoriaRepositoryInterface;

/** Tabela `auditoria`. Mais recentes primeiro, como na versão temporária. */
final class PdoAuditoriaRepository extends PdoRepository implements AuditoriaRepositoryInterface
{
    protected string $table = 'auditoria';
    protected string $prefix = 'L';
    protected int $pad = 6;
    protected array $indices = ['usuario_id' => 'usuarioId', 'cat' => 'cat', 'quando' => 'quando'];

    public function registrar(array $registro): array
    {
        return $this->create($registro);
    }

    public function buscar(array $f): array
    {
        $condicoes = ['1 = 1'];
        $params = [];
        if (!empty($f['usuarioId'])) {
            $condicoes[] = 'usuario_id = :usuario';
            $params['usuario'] = $f['usuarioId'];
        }
        if (!empty($f['cat'])) {
            $condicoes[] = 'cat = :cat';
            $params['cat'] = $f['cat'];
        }
        if (!empty($f['de'])) {
            $condicoes[] = 'LEFT(quando, 10) >= :de';
            $params['de'] = $f['de'];
        }
        if (!empty($f['ate'])) {
            $condicoes[] = 'LEFT(quando, 10) <= :ate';
            $params['ate'] = $f['ate'];
        }
        return $this->selecionar(implode(' AND ', $condicoes), $params, 'ORDER BY quando DESC, id DESC');
    }
}
