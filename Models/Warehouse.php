<?php
/**
 * Modelo: Warehouse
 * ==================
 * Gestión de almacenes
 * 
 * Tabla: warehouses
 * Columnas reales según SQL exportado:
 * id, uuid, company_id, name, address, status, created_at, deleted_at
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class Warehouse extends Model
{
    protected string $table = 'warehouses';
    protected array $fillable = [
        'uuid',
        'company_id',
        'name',
        'address',
        'status'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener almacenes por empresa
     */
    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM warehouses WHERE company_id = ? AND deleted_at IS NULL ORDER BY name ASC",
            [$companyId]
        );
    }

    /**
     * Obtener sucursales que usan este almacén
     */
    public function getBranches(int $warehouseId): array
    {
        return $this->db->fetchAll(
            "SELECT b.* FROM branches b
             INNER JOIN branch_warehouse bw ON b.id = bw.branch_id
             WHERE bw.warehouse_id = ? AND b.deleted_at IS NULL",
            [$warehouseId]
        );
    }
}