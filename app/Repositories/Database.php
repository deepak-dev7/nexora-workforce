<?php
declare(strict_types=1);
namespace Nexora\Repositories;

use PDO;
use Throwable;

final class Database
{
    public readonly PDO $pdo;
    private array $rollbackCallbacks = [];

    public function __construct(string $dsn, string $user, string $password)
    {
        $this->pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]);
        $this->pdo->exec("SET time_zone = '+00:00'");
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function all(string $sql, array $params = []): array { return $this->query($sql, $params)->fetchAll(); }
    public function one(string $sql, array $params = []): ?array { return $this->query($sql, $params)->fetch() ?: null; }
    public function scalar(string $sql, array $params = []): mixed { return $this->query($sql, $params)->fetchColumn(); }

    // Table and column names are selected exclusively by application code.
    public function insert(string $table, array $values): int
    {
        $columns = implode(', ', array_keys($values));
        $marks = implode(', ', array_fill(0, count($values), '?'));
        $this->query("INSERT INTO $table ($columns) VALUES ($marks)", array_values($values));
        return (int) $this->pdo->lastInsertId();
    }

    public function update(string $table, array $values, string $where, array $params): int
    {
        $set = implode(', ', array_map(static fn ($key) => "$key = ?", array_keys($values)));
        return $this->query("UPDATE $table SET $set WHERE $where", [...array_values($values), ...$params])->rowCount();
    }

    public function transaction(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $work();
        }
        $this->pdo->beginTransaction();
        try {
            $value = $work();
            $this->pdo->commit();
            $this->rollbackCallbacks = [];
            return $value;
        } catch (Throwable $ex) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach (array_reverse($this->rollbackCallbacks) as $cleanup) {
                $cleanup();
            }
            $this->rollbackCallbacks = [];
            throw $ex;
        }
    }

    public function afterRollback(callable $cleanup): void
    {
        if ($this->pdo->inTransaction()) {
            $this->rollbackCallbacks[] = $cleanup;
        }
    }
}
