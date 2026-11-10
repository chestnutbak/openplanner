<?php
declare(strict_types=1);

// Keep native reads during the transition so existing file sessions can move into MySQL.
final class DatabaseSessionHandler extends SessionHandler implements SessionUpdateTimestampHandlerInterface
{
    private ?string $lock = null;

    public function __construct(private PDO $db, private int $lifetime)
    {
    }

    private function lock(string $id): void
    {
        $name = 'op-session:' . substr(hash('sha256', (string) $this->db->query('SELECT DATABASE()')->fetchColumn() . ':' . $id), 0, 50);
        if ($this->lock === $name) return;
        $this->unlock();
        $statement = $this->db->prepare('SELECT GET_LOCK(?, 10)');
        $statement->execute([$name]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException('Could not lock the account session.');
        }
        $this->lock = $name;
    }

    private function unlock(): void
    {
        if ($this->lock === null) return;
        $statement = $this->db->prepare('SELECT RELEASE_LOCK(?)');
        $statement->execute([$this->lock]);
        $this->lock = null;
    }

    public function read(string $id): string|false
    {
        $this->lock($id);
        $statement = $this->db->prepare('SELECT data, expires_at FROM app_sessions WHERE id = ?');
        $statement->execute([hash('sha256', $id)]);
        $row = $statement->fetch();
        if ($row) return (int) $row['expires_at'] > time() ? (string) $row['data'] : '';
        return parent::read($id);
    }

    public function validateId(string $id): bool
    {
        $data = $this->read($id);
        return $data !== false && $data !== '';
    }

    public function write(string $id, string $data): bool
    {
        $this->lock($id);
        $statement = $this->db->prepare('INSERT INTO app_sessions (id, data, expires_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)');
        $statement->execute([hash('sha256', $id), $data, time() + $this->lifetime]);
        if (random_int(1, 100) === 1) {
            $this->db->exec('DELETE FROM app_sessions WHERE expires_at <= UNIX_TIMESTAMP() LIMIT 100');
        }
        return true;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    public function destroy(string $id): bool
    {
        $this->lock($id);
        // A tombstone prevents an old native session file from restoring a revoked ID.
        $statement = $this->db->prepare("INSERT INTO app_sessions (id, data, expires_at) VALUES (?, '', ?) ON DUPLICATE KEY UPDATE data = '', expires_at = VALUES(expires_at)");
        $statement->execute([hash('sha256', $id), time() + $this->lifetime]);
        parent::read($id);
        return parent::destroy($id);
    }

    public function gc(int $max_lifetime): int|false
    {
        $deleted = $this->db->exec('DELETE FROM app_sessions WHERE expires_at <= UNIX_TIMESTAMP() LIMIT 1000');
        parent::gc($max_lifetime);
        return $deleted;
    }

    public function close(): bool
    {
        try {
            return parent::close();
        } finally {
            $this->unlock();
        }
    }
}
