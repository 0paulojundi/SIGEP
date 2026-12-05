<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Database\Connection;
use Sigep\Repositories\Contracts\InstituicaoRepositoryInterface;

/** Tabela `instituicao`: sempre uma única linha, com id '1'. */
final class PdoInstituicaoRepository implements InstituicaoRepositoryInterface
{
    protected string $table = 'instituicao';

    public function __construct(private Connection $db) {}

    public function get(): ?array
    {
        $st = $this->db->pdo()->prepare('SELECT dados FROM instituicao WHERE id = :id');
        $st->execute(['id' => '1']);
        $linha = $st->fetch();
        return $linha ? json_decode((string) $linha['dados'], true, 512, JSON_THROW_ON_ERROR) : null;
    }

    public function save(array $dados): array
    {
        $dados = array_merge($this->get() ?? [], $dados, ['id' => '1']);
        $this->db->pdo()->prepare(
            'INSERT INTO instituicao (id, dados) VALUES (:id, :dados) ON DUPLICATE KEY UPDATE dados = VALUES(dados)'
        )->execute([
            'id' => '1',
            'dados' => json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
        return $dados;
    }
}
