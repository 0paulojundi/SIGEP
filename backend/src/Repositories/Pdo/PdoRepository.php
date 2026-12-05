<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Database\Connection;
use Sigep\Repositories\Contracts\RepositoryInterface;

/**
 * Base da persistência em MySQL/MariaDB (PDO). Esquema em database/schema.sql.
 *
 * Cada tabela tem: `id` (texto), colunas de consulta ($indices: coluna => campo do registro)
 * e `dados` (JSON com o registro completo). Os filtros usam as colunas; o restante vem do JSON.
 *
 * Segurança: todo valor vai por prepared statement (ATTR_EMULATE_PREPARES=false). Nomes de tabela e
 * de coluna vêm de propriedades fixas no código, nunca de entrada do usuário.
 *
 * Limitação conhecida: o próximo id é calculado com MAX() antes do INSERT. Com gravações simultâneas
 * dois registros podem receber o mesmo id e a segunda gravação falha (erro, sem perda silenciosa).
 * Para produção de alto volume, use AUTO_INCREMENT ou uma sequência.
 */
abstract class PdoRepository implements RepositoryInterface
{
    protected string $table = '';
    /** @var array<string,string> coluna => campo do registro (ex.: 'orientador_id' => 'orientadorId') */
    protected array $indices = [];
    protected string $prefix = 'X';
    protected int $pad = 3;

    public function __construct(protected Connection $db) {}

    public function all(): array
    {
        return $this->selecionar();
    }

    public function find(string $id): ?array
    {
        return $this->selecionar('id = :id', ['id' => $id])[0] ?? null;
    }

    public function create(array $row): array
    {
        if (empty($row['id'])) {
            $row['id'] = $this->proximoId();
        }
        $colunas = $this->colunasDe($row);
        $this->executar(
            sprintf(
                'INSERT INTO %s (%s) VALUES (%s)',
                $this->table,
                implode(', ', array_keys($colunas)),
                implode(', ', array_map(fn ($c) => ':' . $c, array_keys($colunas)))
            ),
            $colunas
        );
        return $row;
    }

    public function update(string $id, array $changes): ?array
    {
        unset($changes['id']);
        $atual = $this->find($id);
        if ($atual === null) {
            return null;
        }
        $novo = array_merge($atual, $changes);
        $colunas = $this->colunasDe($novo);
        unset($colunas['id']);
        $set = implode(', ', array_map(fn ($c) => "$c = :$c", array_keys($colunas)));
        $this->executar("UPDATE {$this->table} SET $set WHERE id = :__id", $colunas + ['__id' => $id]);
        return $novo;
    }

    public function delete(string $id): bool
    {
        return $this->executar("DELETE FROM {$this->table} WHERE id = :id", ['id' => $id]) > 0;
    }

    /** Colunas a gravar: id, JSON completo e os índices extraídos do registro. */
    protected function colunasDe(array $row): array
    {
        $out = [
            'id' => (string) $row['id'],
            'dados' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];
        foreach ($this->indices as $coluna => $campo) {
            $v = $row[$campo] ?? null;
            if (is_array($v)) {
                throw new \LogicException("O campo '$campo' é uma lista e não pode ser índice de consulta.");
            }
            $out[$coluna] = is_bool($v) ? (string) (int) $v : ($v === null ? null : (string) $v);
        }
        return $out;
    }

    /** Lê registros completos (decodifica a coluna dados). $where usa placeholders nomeados. */
    protected function selecionar(string $where = '1 = 1', array $params = [], string $ordem = ''): array
    {
        $st = $this->db->pdo()->prepare("SELECT dados FROM {$this->table} WHERE $where $ordem");
        $st->execute($params);
        return array_map(
            fn (array $linha) => json_decode((string) $linha['dados'], true, 512, JSON_THROW_ON_ERROR),
            $st->fetchAll()
        );
    }

    protected function executar(string $sql, array $params = []): int
    {
        $st = $this->db->pdo()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    /** Próximo id no formato prefixo + número com zeros (ex.: U004). Ver limitação de concorrência acima. */
    protected function proximoId(): string
    {
        $st = $this->db->pdo()->prepare("SELECT id FROM {$this->table} WHERE id LIKE :p");
        $st->execute(['p' => $this->prefix . '%']);
        $max = 0;
        foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $max = max($max, (int) substr((string) $id, strlen($this->prefix)));
        }
        return $this->prefix . str_pad((string) ($max + 1), $this->pad, '0', STR_PAD_LEFT);
    }
}
