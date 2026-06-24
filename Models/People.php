<?php
/**
 * Model: People
 * ==============
 * Gestión de personas (clientes y proveedores)
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class People extends Model
{
    protected string $table = 'people';
    protected array $fillable = [
        'company_id',
        'type',
        'document_type',
        'document_number',
        'name',
        'address',
        'phone',
        'email',
        'credit_limit',
        'status',
        'created_by'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener clientes
     */
    public function getCustomers(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM people
             WHERE company_id = ? AND type IN ('customer', 'both')
             ORDER BY name ASC",
            [$companyId]
        );
    }

    /**
     * Obtener proveedores
     */
    public function getSuppliers(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM people
             WHERE company_id = ? AND type IN ('supplier', 'both')
             ORDER BY name ASC",
            [$companyId]
        );
    }

    /**
     * Buscar por documento
     */
    public function findByDocument(int $companyId, string $documentType, string $documentNumber): ?array
    {
        $result = $this->db->fetch(
            "SELECT * FROM people
             WHERE company_id = ? AND document_type = ? AND document_number = ?",
            [$companyId, $documentType, $documentNumber]
        );

        return $result ?: null;
    }

    /**
     * Buscar
     */
    public function search(string $query, int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM people
             WHERE company_id = ?
             AND (name LIKE ? OR document_number LIKE ? OR phone LIKE ?)
             ORDER BY name ASC
             LIMIT 50",
            [$companyId, "%{$query}%", "%{$query}%", "%{$query}%"]
        );
    }
}