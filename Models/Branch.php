<?php
/**
 * Modelo: Branch
 * ===============
 * Gestión de sucursales
 * 
 * Tabla: branches
 * Columnas reales según SQL exportado:
 * id, uuid, company_id, name, address, phone, is_main, status,
 * created_at, updated_at, deleted_at
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class Branch extends Model
{
    protected string $table = 'branches';
    protected array $fillable = [
        'uuid',
        'company_id',
        'name',
        'address',
        'phone',
        'is_main',
        'status'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener sucursales por empresa
     */
    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM branches WHERE company_id = ? AND deleted_at IS NULL ORDER BY name ASC",
            [$companyId]
        );
    }

    /**
     * Obtener sucursal principal
     */
    public function getMain(int $companyId): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM branches WHERE company_id = ? AND is_main = 1 AND deleted_at IS NULL LIMIT 1",
            [$companyId]
        );
    }

    /**
     * Obtener almacenes de la sucursal
     */
    public function getWarehouses(int $branchId): array
    {
        return $this->db->fetchAll(
            "SELECT w.* FROM warehouses w
             INNER JOIN branch_warehouse bw ON w.id = bw.warehouse_id
             WHERE bw.branch_id = ? AND w.deleted_at IS NULL",
            [$branchId]
        );
    }

    /**
     * Asignar almacén a sucursal
     */
    public function assignWarehouse(int $branchId, int $warehouseId): bool
    {
        return $this->db->insert(
            "INSERT INTO branch_warehouse (branch_id, warehouse_id) VALUES (?, ?)",
            [$branchId, $warehouseId]
        ) > 0;
    }

    /**
     * Remover almacén de sucursal
     */
    public function removeWarehouse(int $branchId, int $warehouseId): bool
    {
        return $this->db->delete(
            "DELETE FROM branch_warehouse WHERE branch_id = ? AND warehouse_id = ?",
            [$branchId, $warehouseId]
        ) > 0;
    }
}