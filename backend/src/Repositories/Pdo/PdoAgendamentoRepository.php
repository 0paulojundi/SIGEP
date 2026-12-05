<?php
declare(strict_types=1);

namespace Sigep\Repositories\Pdo;

use Sigep\Models\StatusAtendimento;
use Sigep\Repositories\Contracts\AgendamentoRepositoryInterface;
use Sigep\Support\Tempo;

/** Tabela `agendamentos`. A consulta reduz por dia/pessoa no SQL; a janela de horário é conferida no PHP. */
final class PdoAgendamentoRepository extends PdoRepository implements AgendamentoRepositoryInterface
{
    protected string $table = 'agendamentos';
    protected string $prefix = 'A';
    protected int $pad = 4;
    protected array $indices = [
        'orientador_id' => 'orientadorId',
        'responsavel_id' => 'responsavelId',
        'aluno_rm' => 'alunoRm',
        'data_ref' => 'data',
        'status' => 'status',
    ];

    public function byOrientador(string $id): array
    {
        return $this->selecionar('orientador_id = :id', ['id' => $id]);
    }

    public function byResponsavel(string $id): array
    {
        return $this->selecionar('responsavel_id = :id', ['id' => $id]);
    }

    public function byAluno(string $rm): array
    {
        return $this->selecionar('aluno_rm = :rm', ['rm' => $rm]);
    }

    public function conflitosDoOrientador(string $orientadorId, string $data, string $horario, int $janelaMin, ?string $ignorarId = null): array
    {
        $candidatos = $this->selecionar('orientador_id = :o AND data_ref = :d', ['o' => $orientadorId, 'd' => $data]);
        return $this->filtrarConflitos($candidatos, StatusAtendimento::ATIVOS, $horario, $janelaMin, $ignorarId);
    }

    public function conflitosDoAluno(string $rm, string $data, string $horario, int $janelaMin, ?string $ignorarId = null): array
    {
        $candidatos = $this->selecionar('aluno_rm = :r AND data_ref = :d', ['r' => $rm, 'd' => $data]);
        return $this->filtrarConflitos($candidatos, StatusAtendimento::ABERTOS, $horario, $janelaMin, $ignorarId);
    }

    /** Mesma regra de Store\StoreAgendamentoRepository: status ativo, outro registro e horário a menos de $janelaMin. */
    private function filtrarConflitos(array $candidatos, array $statusValidos, string $horario, int $janelaMin, ?string $ignorarId): array
    {
        return array_values(array_filter($candidatos, fn (array $a) =>
            in_array($a['status'], $statusValidos, true)
            && $a['id'] !== $ignorarId
            && abs(Tempo::minutos($a['horario']) - Tempo::minutos($horario)) < $janelaMin
        ));
    }
}
