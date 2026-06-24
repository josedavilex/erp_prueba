<?php
/**
 * Modelo: Customer
 * =================
 * Gestión de clientes (hereda de People y filtra por tipo)
 * 
 * Tabla: people
 * Filtrando por type IN ('customer', 'both')
 */

namespace App\Models;

use App\Core\Database;

class Customer extends People
{
    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener clientes por empresa
     * Sobrescribe el método de People para asegurar el tipo correcto
     */
    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM people
             WHERE company_id = ? AND type IN ('customer', 'both') AND status = 'active'
             ORDER BY name ASC",
            [$companyId]
        );
    }

    /**
     * Buscar clientes
     */
    public function search(string $query, int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM people
             WHERE company_id = ? AND type IN ('customer', 'both')
             AND (name LIKE ? OR document_number LIKE ? OR phone LIKE ?)
             ORDER BY name ASC
             LIMIT 50",
            [$companyId, "%{$query}%", "%{$query}%", "%{$query}%"]
        );
    }
}