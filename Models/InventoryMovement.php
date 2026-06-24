<?php
/**
 * Modelo: InventoryMovement
 * ==========================
 * Gestión de movimientos de inventario (doble kardex)
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class InventoryMovement extends Model
{
    protected string $table = 'inventory_movements';
    protected array $fillable = [
        'company_id',
        'warehouse_id',
        'product_id',
        'transaction_unit_id',
        'transaction_quantity',
        'conversion_factor_used',
        'user_id',
        'movement_type',
        'stock_type',
        'reason',
        'quantity',
        'reference_document',
        'observations'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Registrar movimiento de inventario
     */
    public function recordMovement(array $data): int
    {
        return $this->create($data);
    }

    /**
     * Obtener movimientos por producto
     */
    public function getByProduct(int $productId, int $warehouseId): array
    {
        return $this->db->fetchAll(
            "SELECT im.*, p.name as product_name, w.name as warehouse_name, u.name as user_name
             FROM inventory_movements im
             INNER JOIN products p ON im.product_id = p.id
             INNER JOIN warehouses w ON im.warehouse_id = w.id
             INNER JOIN users u ON im.user_id = u.id
             WHERE im.product_id = ? AND im.warehouse_id = ?
             ORDER BY im.created_at DESC",
            [$productId, $warehouseId]
        );
    }

    /**
     * Obtener kardex fiscal
     */
    public function getFiscalKardex(int $companyId, int $warehouseId, ?int $productId = null): array
    {
        $sql = "SELECT im.*, p.name as product_name, p.sku
                FROM inventory_movements im
                INNER JOIN products p ON im.product_id = p.id
                WHERE im.company_id = ? 
                AND im.warehouse_id = ? 
                AND im.stock_type = 'official'";
        
        $params = [$companyId, $warehouseId];

        if ($productId) {
            $sql .= " AND im.product_id = ?";
            $params[] = $productId;
        }

        $sql .= " ORDER BY im.created_at DESC";

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Obtener kardex interno
     */
    public function getInternalKardex(int $companyId, int $warehouseId, ?int $productId = null): array
    {
        $sql = "SELECT im.*, p.name as product_name, p.sku
                FROM inventory_movements im
                INNER JOIN products p ON im.product_id = p.id
                WHERE im.company_id = ? 
                AND im.warehouse_id = ? 
                AND im.stock_type = 'internal'";
        
        $params = [$companyId, $warehouseId];

        if ($productId) {
            $sql .= " AND im.product_id = ?";
            $params[] = $productId;
        }

        $sql .= " ORDER BY im.created_at DESC";

        return $this->db->fetchAll($sql, $params);
    }
}