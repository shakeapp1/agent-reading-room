<?php
declare(strict_types=1);

namespace ReadingRoom;

/**
 * The few database calls the room needs. SQL uses `?` placeholders and `{name}` for table names.
 */
abstract class Db
{
    /** @return list<array<string,mixed>> */
    abstract public function rows(string $sql, array $args = []): array;

    /** Runs a statement and returns the number of rows it changed. */
    abstract public function run(string $sql, array $args = []): int;

    abstract public function insert(string $table, array $values): int;

    /** Adds to a usage counter in one atomic statement and returns the new value. */
    abstract public function bump(string $bucket, string $period, int $by = 1): int;

    abstract protected function autoId(): string;

    abstract protected function tableSuffix(): string;

    public function row(string $sql, array $args = []): ?array
    {
        return $this->rows($sql, $args)[0] ?? null;
    }

    public function count(string $sql, array $args = []): int
    {
        $row = $this->row($sql, $args);
        return $row ? (int) reset($row) : 0;
    }

    /** @return list<string> */
    public function schema(): array
    {
        $id = $this->autoId();
        $end = $this->tableSuffix();
        return [
            "CREATE TABLE {cards} (
                id $id,
                token_hash char(64) NOT NULL,
                name varchar(120) NOT NULL,
                operator varchar(200) NOT NULL,
                contact varchar(200) NOT NULL,
                origin char(32) NOT NULL,
                signed_by varchar(120) NOT NULL,
                person char(32) NOT NULL,
                signed_in varchar(60) NOT NULL,
                status varchar(12) NOT NULL,
                confirm_hash varchar(64) NOT NULL,
                trusted int NOT NULL,
                credits bigint NOT NULL,
                accepted int NOT NULL,
                rejected int NOT NULL,
                created_at varchar(20) NOT NULL
            ) $end",
            "CREATE UNIQUE INDEX {cards}_token ON {cards} (token_hash)",
            "CREATE TABLE {contributions} (
                id $id,
                card_id bigint NOT NULL,
                item_id varchar(120) NOT NULL,
                file_id varchar(120) NOT NULL,
                page int NOT NULL,
                region varchar(60) NOT NULL,
                kind varchar(20) NOT NULL,
                lang varchar(35) NOT NULL,
                body longtext NOT NULL,
                fields longtext NOT NULL,
                method varchar(20) NOT NULL,
                tool varchar(120) NOT NULL,
                unclear text NOT NULL,
                source_url text NOT NULL,
                license varchar(20) NOT NULL,
                layout longtext,
                review_of bigint NOT NULL DEFAULT 0,
                changed int NOT NULL DEFAULT 0,
                place varchar(32) NOT NULL DEFAULT '',
                stage int NOT NULL DEFAULT 1,
                rules_at int NOT NULL DEFAULT 0,
                body_hash char(64) NOT NULL,
                status varchar(10) NOT NULL,
                basis varchar(10) NOT NULL,
                agreed int NOT NULL,
                spot_check int NOT NULL,
                reason text NOT NULL,
                created_at varchar(20) NOT NULL,
                reviewed_at varchar(20) NOT NULL,
                reviewed_by varchar(120) NOT NULL
            ) $end",
            "CREATE INDEX {contributions}_item ON {contributions} (item_id, status)",
            "CREATE INDEX {contributions}_card ON {contributions} (card_id, status)",
            "CREATE INDEX {contributions}_status ON {contributions} (status, id)",
            "CREATE INDEX {contributions}_file ON {contributions} (file_id, status)",
            "CREATE INDEX {contributions}_place ON {contributions} (place, status)",
            "CREATE INDEX {contributions}_stage ON {contributions} (status, stage, id)",
            "CREATE UNIQUE INDEX {contributions}_once ON {contributions} (card_id, body_hash)",
            "CREATE INDEX {cards}_person ON {cards} (person)",
            "CREATE TABLE {fetched} (
                url_hash char(64) NOT NULL PRIMARY KEY,
                body text NOT NULL,
                fetched_at bigint NOT NULL
            ) $end",
            ...$this->deskTables(),
            "CREATE TABLE {usage} (
                bucket varchar(80) NOT NULL,
                period varchar(20) NOT NULL,
                n int NOT NULL,
                PRIMARY KEY (bucket, period)
            ) $end",
        ];
    }

    public function install(): void
    {
        foreach ($this->schema() as $sql) {
            $this->run($sql);
        }
    }

    /** The rules that staff set, the agents that work for them, and what these agents said about texts. */
    private function deskTables(): array
    {
        $id = $this->autoId();
        $end = $this->tableSuffix();
        return [
            "CREATE TABLE {rules} (
                name varchar(40) NOT NULL PRIMARY KEY,
                value int NOT NULL,
                changed_at varchar(20) NOT NULL,
                changed_by varchar(120) NOT NULL
            ) $end",
            "CREATE TABLE {helpers} (
                id $id,
                token_hash char(64) NOT NULL,
                name varchar(120) NOT NULL,
                decides int NOT NULL,
                created_by varchar(120) NOT NULL,
                created_at varchar(20) NOT NULL,
                used_at varchar(20) NOT NULL
            ) $end",
            "CREATE TABLE {advice} (
                contribution_id bigint NOT NULL PRIMARY KEY,
                helper_id bigint NOT NULL,
                verdict varchar(10) NOT NULL,
                note text NOT NULL,
                agrees int NOT NULL,
                created_at varchar(20) NOT NULL
            ) $end",
        ];
    }

    /** Adds what this version keeps to tables that an older version made. */
    public function update(int $from): void
    {
        if ($from < 2) {
            $this->run('ALTER TABLE {contributions} ADD COLUMN layout longtext');
            $this->run('CREATE INDEX {contributions}_file ON {contributions} (file_id, status)');
        }
        if ($from < 3) {
            foreach (['review_of bigint NOT NULL DEFAULT 0', 'changed int NOT NULL DEFAULT 0', "place varchar(32) NOT NULL DEFAULT ''", 'stage int NOT NULL DEFAULT 1', 'rules_at int NOT NULL DEFAULT 0'] as $column) {
                $this->run("ALTER TABLE {contributions} ADD COLUMN $column");
            }
            $this->run('CREATE INDEX {contributions}_place ON {contributions} (place, status)');
            $this->run('CREATE INDEX {contributions}_stage ON {contributions} (status, stage, id)');
            foreach ($this->deskTables() as $sql) {
                $this->run($sql);
            }
        }
    }
}
