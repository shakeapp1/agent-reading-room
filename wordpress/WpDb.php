<?php
declare(strict_types=1);

namespace ReadingRoom;

/** The WordPress database. */
final class WpDb extends Db
{
    public function __construct(private readonly \wpdb $wpdb)
    {
    }

    public function rows(string $sql, array $args = []): array
    {
        $rows = $this->wpdb->get_results($this->prepare($sql, $args), ARRAY_A);
        $this->check();
        return $rows ?? [];
    }

    public function run(string $sql, array $args = []): int
    {
        $changed = $this->wpdb->query($this->prepare($sql, $args));
        $this->check();
        return (int) $changed;
    }

    public function insert(string $table, array $values): int
    {
        $marks = implode(', ', array_fill(0, count($values), '?'));
        $this->run("INSERT INTO {{$table}} (" . implode(', ', array_keys($values)) . ") VALUES ($marks)", array_values($values));
        return (int) $this->wpdb->insert_id;
    }

    public function bump(string $bucket, string $period, int $by = 1): int
    {
        $this->run('INSERT INTO {usage} (bucket, period, n) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE n = n + ?', [$bucket, $period, $by, $by]);
        return $this->count('SELECT n FROM {usage} WHERE bucket = ? AND period = ?', [$bucket, $period]);
    }

    protected function autoId(): string
    {
        return 'bigint NOT NULL AUTO_INCREMENT PRIMARY KEY';
    }

    protected function tableSuffix(): string
    {
        return $this->wpdb->get_charset_collate();
    }

    private function prepare(string $sql, array $args): string
    {
        $sql = preg_replace('/\{(\w+)\}/', $this->wpdb->prefix . 'arr_$1', $sql);
        if ($args === []) {
            return $sql;
        }
        $i = 0;
        $sql = preg_replace_callback('/\?/', static function () use (&$i, $args): string {
            return is_int($args[$i++]) ? '%d' : '%s';
        }, $sql);
        return $this->wpdb->prepare($sql, $args);
    }

    private function check(): void
    {
        if ($this->wpdb->last_error !== '') {
            throw new \RuntimeException('Database error: ' . $this->wpdb->last_error);
        }
    }
}
