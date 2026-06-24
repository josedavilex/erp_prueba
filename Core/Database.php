<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Database
 * ========
 * Wrapper de PDO con manejo seguro de transacciones
 * 
 * CORREGIDO:
 * - PDO::ATTR_PERSISTENT => false (evita transacciones huérfanas)
 * - beginTransaction() verifica estado previo
 * - commit() y rollback() seguros
 */
class Database
{
    private readonly PDO $connection;
    private readonly array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->connection = $this->connect();
    }

    private function connect(): PDO
    {
        $dsn = sprintf(
            "mysql:host=%s;port=%s;dbname=%s;charset=%s",
            $this->config['host'],
            $this->config['port'],
            $this->config['database'],
            $this->config['charset']
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_PERSISTENT         => false, // CORREGIDO: false para evitar problemas con transacciones
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
        ];

        try {
            return new PDO(
                $dsn,
                $this->config['username'],
                $this->config['password'],
                $options
            );
        } catch (PDOException $e) {
            throw new RuntimeException("Error de conexión: " . $e->getMessage());
        }
    }

    public function getConnection(): PDO
    {
        return $this->connection;
    }

    /**
     * Iniciar transacción de forma segura
     * Verifica si ya hay una transacción activa
     */
    public function beginTransaction(): bool
    {
        if ($this->connection->inTransaction()) {
            return true; // Ya hay transacción activa, no hacer nada
        }
        return $this->connection->beginTransaction();
    }

    public function commit(): bool
    {
        if (!$this->connection->inTransaction()) {
            return false;
        }
        return $this->connection->commit();
    }

    public function rollback(): bool
    {
        if ($this->connection->inTransaction()) {
            return $this->connection->rollBack();
        }
        return false;
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->connection->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $result = $this->query($sql, $params)->fetch();
        return $result ?: null;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function insert(string $sql, array $params = []): string
    {
        $this->query($sql, $params);
        return $this->connection->lastInsertId();
    }

    public function update(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    public function delete(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    public function lastInsertId(): string
    {
        return $this->connection->lastInsertId();
    }

    public function inTransaction(): bool
    {
        return $this->connection->inTransaction();
    }
}