<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Repositories\Contracts\NotificacaoRepositoryInterface;

/** Tabela `notificacoes`. */
final class PdoNotificacaoRepository extends PdoRepository implements NotificacaoRepositoryInterface
{
    protected string $table = 'notificacoes';
    protected string $prefix = 'N';
    protected int $pad = 6;
    protected array $indices = ['usuario_id' => 'usuarioId', 'lida' => 'lida'];

    public function doUsuario(string $usuarioId): array
    {
        return $this->selecionar('usuario_id = :u', ['u' => $usuarioId]);
    }

    public function marcarTodasComoLidas(string $usuarioId): int
    {
        $n = 0;
        foreach ($this->doUsuario($usuarioId) as $row) {
            if (!$row['lida']) {
                $this->update($row['id'], ['lida' => true]);
                $n++;
            }
        }
        return $n;
    }
}
