<?php
declare(strict_types=1);

namespace Sigep\Core;

use Sigep\Database\Connection;

/**
 * Trava da agenda no banco: uma transação que segura a linha 'agenda' da tabela `locks` (SELECT ... FOR UPDATE).
 * Funciona entre instâncias diferentes (serverless), ao contrário da trava por arquivo, e ainda dá atomicidade:
 * se algo falhar no meio, tudo o que a operação gravou é desfeito (rollback).
 *
 * Reentrante dentro da mesma requisição. Quem espera mais de $esperaMaxSeg recebe 503 (tente novamente).
 */
final class PdoAgendaLock implements AgendaLockInterface
{
    private int $nivel = 0;

    public function __construct(private Connection $db, private int $esperaMaxSeg = 10)
    {
    }

    public function run(callable $fn): mixed
    {
        $pdo = $this->db->pdo();
        if ($this->nivel === 0) {
            try {
                $pdo->exec('SET SESSION innodb_lock_wait_timeout = ' . max(1, $this->esperaMaxSeg));
            } catch (\PDOException $e) {
                // alguns bancos compatíveis não têm esta variável: segue com o padrão do servidor
            }
            $pdo->beginTransaction();
            try {
                $sql = "SELECT nome FROM locks WHERE nome = 'agenda' FOR UPDATE";
                if (!$pdo->query($sql)->fetchAll()) {
                    // linha ainda não existe (o schema.sql já a cria): cria e segura
                    $pdo->exec("INSERT IGNORE INTO locks (nome) VALUES ('agenda')");
                    $pdo->query($sql)->fetchAll();
                }
            } catch (\PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                // 1205 = tempo de espera da trava esgotado; 1213 = deadlock
                if (in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                    throw new HttpException(503, 'agenda_ocupada', 'A agenda está sendo atualizada por outra pessoa. Tente novamente em instantes.', [], ['Retry-After' => '2']);
                }
                throw $e;
            }
        }
        $this->nivel++;
        try {
            $r = $fn();
        } catch (\Throwable $e) {
            $this->nivel--;
            if ($this->nivel === 0 && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        $this->nivel--;
        if ($this->nivel === 0 && $pdo->inTransaction()) {
            $pdo->commit();
        }
        return $r;
    }
}
