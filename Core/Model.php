<?php
/**
 * Model Base
 * ==========
 * Clase base para todos los modelos
 */

namespace App\Core;

class Model
{
    protected Database $db;
    protected string $table = '';
    protected array $fillable = [];

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Establecer la tabla dinámicamente
     */
    public function setTable(string $table): self
    {
        $this->table = $table;
        return $this;
    }

    /**
     * Obtener todos los registros
     */
    public function all(): array
    {
        return $this->db->fetchAll("SELECT * FROM {$this->table}");
    }

    /**
     * Buscar por ID
     */
    public function find(int $id): ?array
    {
        $result = $this->db->fetch(
            "SELECT * FROM {$this->table} WHERE id = ?",
            [$id]
        );
        return $result ?: null;
    }

    /**
     * Crear registro
     */
    public function create(array $data): int
    {
        $fillableFields = array_intersect_key($data, array_flip($this->fillable));
        $fields = array_keys($fillableFields);
        $placeholders = str_repeat('?, ', count($fields) - 1) . '?';
        
        $sql = "INSERT INTO {$this->table} (" . implode(', ', $fields) . ") VALUES ({$placeholders})";
        
        $this->db->insert($sql, array_values($fillableFields));
        return (int) $this->db->lastInsertId();
    }

    /**
     * Actualizar registro
     */
    public function update(int $id, array $data): bool
    {
        $fillableFields = array_intersect_key($data, array_flip($this->fillable));
        
        $setClause = [];
        foreach (array_keys($fillableFields) as $field) {
            $setClause[] = "{$field} = ?";
        }
        
        $sql = "UPDATE {$this->table} SET " . implode(', ', $setClause) . " WHERE id = ?";
        
        $params = array_values($fillableFields);
        $params[] = $id;
        
        return $this->db->update($sql, $params) > 0;
    }

    /**
     * Eliminar registro
     */
    public function delete(int $id): bool
    {
        return $this->db->delete("DELETE FROM {$this->table} WHERE id = ?", [$id]) > 0;
    }

    /**
     * Buscar registros con condiciones
     */
    public function where(array $conditions): array
    {
        $whereClause = [];
        $params = [];
        
        foreach ($conditions as $field => $value) {
            $whereClause[] = "{$field} = ?";
            $params[] = $value;
        }
        
        $sql = "SELECT * FROM {$this->table} WHERE " . implode(' AND ', $whereClause);
        
        return $this->db->fetchAll($sql, $params);
    }
}