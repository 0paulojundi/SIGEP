<?php
declare(strict_types=1);

namespace Sigep\Seed;

use Sigep\Database\Connection;
use Sigep\Repositories\Pdo\PdoAgendamentoRepository;
use Sigep\Repositories\Pdo\PdoAlunoRepository;
use Sigep\Repositories\Pdo\PdoAuditoriaRepository;
use Sigep\Repositories\Pdo\PdoDisponibilidadeRepository;
use Sigep\Repositories\Pdo\PdoInstituicaoRepository;
use Sigep\Repositories\Pdo\PdoNotificacaoRepository;
use Sigep\Repositories\Pdo\PdoReuniaoRepository;
use Sigep\Repositories\Pdo\PdoUsuarioRepository;
use Sigep\Storage\Store;

/**
 * Adapta a interface Store (usada pelo seed de demonstração) aos repositórios PDO.
 * Só serve para carregar os dados de demonstração no banco: o sistema em produção usa os repositórios direto.
 */
final class PdoStore implements Store
{
    /** @var array<string,object> coleção => repositório */
    private array $repos;

    public function __construct(private Connection $db)
    {
        $this->repos = [
            'usuarios' => new PdoUsuarioRepository($db),
            'alunos' => new PdoAlunoRepository($db),
            'disponibilidades' => new PdoDisponibilidadeRepository($db),
            'agendamentos' => new PdoAgendamentoRepository($db),
            'reunioes' => new PdoReuniaoRepository($db),
            'notificacoes' => new PdoNotificacaoRepository($db),
            'auditoria' => new PdoAuditoriaRepository($db),
        ];
    }

    private function repo(string $collection): object
    {
        return $this->repos[$collection] ?? throw new \RuntimeException("Coleção sem repositório PDO: $collection");
    }

    public function all(string $collection): array
    {
        if ($collection === 'instituicao') {
            $linha = (new PdoInstituicaoRepository($this->db))->get();
            return $linha ? [$linha + ['id' => '1']] : [];
        }
        return $this->repo($collection)->all();
    }

    public function find(string $collection, string $id): ?array
    {
        if ($collection === 'instituicao') {
            return $id === '1' ? (new PdoInstituicaoRepository($this->db))->get() : null;
        }
        return $this->repo($collection)->find($id);
    }

    public function insert(string $collection, array $row): array
    {
        if ($collection === 'instituicao') {
            return (new PdoInstituicaoRepository($this->db))->save($row);
        }
        return $this->repo($collection)->create($row);
    }

    public function update(string $collection, string $id, array $changes): ?array
    {
        if ($collection === 'instituicao') {
            return (new PdoInstituicaoRepository($this->db))->save($changes + ['id' => '1']);
        }
        return $this->repo($collection)->update($id, $changes);
    }

    public function delete(string $collection, string $id): bool
    {
        return $this->repo($collection)->delete($id);
    }

    public function nextId(string $collection, string $prefix, int $pad = 3): string
    {
        $max = 0;
        foreach ($this->all($collection) as $linha) {
            if (str_starts_with((string) $linha['id'], $prefix)) {
                $max = max($max, (int) substr((string) $linha['id'], strlen($prefix)));
            }
        }
        return $prefix . str_pad((string) ($max + 1), $pad, '0', STR_PAD_LEFT);
    }
}
