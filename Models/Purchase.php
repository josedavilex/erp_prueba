<?php
/**
 * Modelo: Purchase
 * =================
 * Gestión de compras
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class Purchase extends Model
{
    protected string $table = 'purchases';
    protected array $fillable = [
        'company_id',
        'warehouse_id',
        'supplier_id', // <--- CORRECCIÓN CRUCIAL: 'provider_id' cambiado por 'supplier_id'
        'user_id',
        'document_type',
        'document_number',
        'subtotal',
        'igv',
        'total',
        'is_exonerated'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener compras por empresa
     */
    public function getByCompany(int $companyId): array
    {
        return $this->all(['company_id' => $companyId]);
    }

    /**
     * Obtener compra con detalles
     */
    public function findWithDetails(int $purchaseId): ?array
    {
        $purchase = $this->find($purchaseId);

        if (!$purchase) {
            return null;
        }

        $purchase['details'] = $this->db->fetchAll(
            "SELECT pd.*, p.name as product_name, um.name as unit_name
             FROM purchase_details pd
             INNER JOIN products p ON pd.product_id = p.id
             LEFT JOIN unit_measures um ON pd.unit_measure_id = um.id
             WHERE pd.purchase_id = ?",
            [$purchaseId]
        );

        return $purchase;
    }
}