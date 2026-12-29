<?php
declare(strict_types=1);

namespace ReadingRoom;

/** SQLite or MySQL through PDO, for the standalone room. */
final class PdoDb extends Db
{
    private readonly bool $sqlite;

    public function __construct(private readonly \PDO $pdo, private readonly string $prefix = 'arr_')
    {
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->sqlite = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
        if ($this->sqlite) {
            $pdo->exec('PRAGMA busy_timeout = 5000');
        }
    }

    public function rows(string $sql, array $args = []): array
    {
        return $this->execute($sql, $args)->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function run(string $sql, array $args = []): int
    {
        return $this->execute($sql, $args)->rowCount();
    }

    public function insert(string $table, array $values): int
    {
        $marks = implode(', ', array_fill(0, count($values), '?'));
        $this->execute("INSERT INTO {{$table}} (" . implode(', ', array_keys($values)) . ") VALUES ($marks)", array_values($values));
        return (int) $this->pdo->lastInsertId();
    }

    public function bump(string $bucket, string $period, int $by = 1): int
    {
        $this->run(
            'INSERT INTO {usage} (bucket, period, n) VALUES (?, ?, ?) '
                . ($this->sqlite ? 'ON CONFLICT (bucket, period) DO UPDATE SET n = n + ?' : 'ON DUPLICATE KEY UPDATE n = n + ?'),
            [$bucket, $period, $by, $by],
        );
        return $this->count('SELECT n FROM {usage} WHERE bucket = ? AND period = ?', [$bucket, $period]);
    }

    public function transaction(callable $work): void
    {
        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    protected function autoId(): string
    {
        return $this->sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'bigint NOT NULL AUTO_INCREMENT PRIMARY KEY';
    }

    protected function tableSuffix(): string
    {
        return $this->sqlite ? '' : 'DEFAULT CHARSET=utf8mb4';
    }

    private function execute(string $sql, array $args): \PDOStatement
    {
        $statement = $this->pdo->prepare(preg_replace('/\{(\w+)\}/', $this->prefix . '$1', $sql));
        foreach ($args as $i => $value) {
            $statement->bindValue($i + 1, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $statement->execute();
        return $statement;
    }
}
