<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Repositories\Contracts\ReuniaoRepositoryInterface;

/** Tabela `reunioes`. Participantes ficam no JSON (lista de ids) e são filtrados no PHP. */
final class PdoReuniaoRepository extends PdoRepository implements ReuniaoRepositoryInterface
{
    protected string $table = 'reunioes';
    protected string $prefix = 'M';
    protected array $indices = ['criado_por' => 'criadoPor'];

    public function paraUsuario(string $usuarioId): array
    {
        return array_values(array_filter(
            $this->all(),
            fn (array $r) => $r['criadoPor'] === $usuarioId || in_array($usuarioId, $r['participantes'] ?? [], true)
        ));
    }
}
