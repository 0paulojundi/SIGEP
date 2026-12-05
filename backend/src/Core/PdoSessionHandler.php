<?php
declare(strict_types=1);

namespace Sigep\Core;

use Sigep\Database\Connection;

/**
 * Guarda as sessões do PHP no banco (tabela `sessions`), em vez de arquivos.
 * Necessário em hospedagem serverless (Vercel): o disco é só de leitura e cada requisição pode cair numa
 * instância diferente, então sessão em arquivo não funciona. Também serve a qualquer hospedagem com PDO.
 *
 * O ID da sessão nunca vai para o banco: só o seu SHA-256, para que um vazamento do banco não entregue sessões ativas.
 */
final class PdoSessionHandler implements \SessionHandlerInterface, \SessionUpdateTimestampHandlerInterface
{
    public function __construct(private Connection $db, private int $lifetime = 28800)
    {
    }

    private function chave(string $id): string
    {
        return hash('sha256', $id);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $st = $this->db->pdo()->prepare('SELECT dados FROM sessions WHERE id = :id AND expira > :agora');
        $st->execute(['id' => $this->chave($id), 'agora' => time()]);
        $v = $st->fetchColumn();
        return $v === false ? '' : (string) $v;
    }

    public function write(string $id, string $data): bool
    {
        $st = $this->db->pdo()->prepare(
            'INSERT INTO sessions (id, dados, expira) VALUES (:id, :dados, :expira) ON DUPLICATE KEY UPDATE dados = VALUES(dados), expira = VALUES(expira)'
        );
        return $st->execute(['id' => $this->chave($id), 'dados' => $data, 'expira' => time() + $this->lifetime]);
    }

    public function destroy(string $id): bool
    {
        return $this->db->pdo()->prepare('DELETE FROM sessions WHERE id = :id')->execute(['id' => $this->chave($id)]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $st = $this->db->pdo()->prepare('DELETE FROM sessions WHERE expira < :agora');
        $st->execute(['agora' => time()]);
        return $st->rowCount();
    }

    /** Com session.use_strict_mode=1, o PHP só aceita um ID que já exista (evita fixação de sessão). */
    public function validateId(string $id): bool
    {
        $st = $this->db->pdo()->prepare('SELECT 1 FROM sessions WHERE id = :id AND expira > :agora');
        $st->execute(['id' => $this->chave($id), 'agora' => time()]);
        return $st->fetchColumn() !== false;
    }

    /** Renova a validade sem regravar os dados (session.lazy_write). */
    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->db->pdo()->prepare('UPDATE sessions SET expira = :expira WHERE id = :id')
            ->execute(['id' => $this->chave($id), 'expira' => time() + $this->lifetime]);
    }
}
