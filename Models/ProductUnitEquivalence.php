<?php
/**
 * Modelo: ProductUnitEquivalence
 * ===============================
 * Factores de conversión por producto y unidad
 * 
 * Tabla: product_unit_equivalences
 * Columnas: product_id, unit_measure_id, factor
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class ProductUnitEquivalence extends Model
{
    protected string $table = 'product_unit_equivalences';
    protected array $fillable = [
        'product_id',
        'unit_measure_id',
        'factor'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener factor de conversión
     */
    public function getFactor(int $productId, int $unitId): float
    {
        $result = $this->db->fetch(
            "SELECT factor FROM product_unit_equivalences
             WHERE product_id = ? AND unit_measure_id = ?
             LIMIT 1",
            [$productId, $unitId]
        );
        return $result ? (float) $result['factor'] : 1.0;
    }

    /**
     * Obtener todas las equivalencias de un producto
     */
    public function getByProduct(int $productId): array
    {
        return $this->db->fetchAll(
            "SELECT pue.*, um.name as unit_name, um.sunat_code
             FROM product_unit_equivalences pue
             INNER JOIN unit_measures um ON pue.unit_measure_id = um.id
             WHERE pue.product_id = ?
             ORDER BY pue.factor ASC",
            [$productId]
        );
    }

    /**
     * Actualizar o crear equivalencia
     * NOTA: Esta tabla usa unit_measure_id (NO alternative_unit_id)
     */
    public function upsert(int $productId, int $unitId, float $factor, int $userId, int $companyId): int
    {
        $existing = $this->db->fetch(
            "SELECT id, factor FROM product_unit_equivalences
             WHERE product_id = ? AND unit_measure_id = ?
             LIMIT 1",
            [$productId, $unitId]
        );

        if ($existing) {
            // Si el factor cambió, registrar en historial
            if ((float) $existing['factor'] !== $factor) {
                $this->db->insert(
                    "INSERT INTO product_unit_factor_history
                    (company_id, product_id, unit_measure_id, factor_value, effective_date_start, created_by)
                    VALUES (?, ?, ?, ?, NOW(), ?)",
                    [$companyId, $productId, $unitId, $existing['factor'], $userId]
                );

                $this->update($existing['id'], ['factor' => $factor]);
            }
            return (int) $existing['id'];
        }

        return $this->create([
            'product_id' => $productId,
            'unit_measure_id' => $unitId,
            'factor' => $factor
        ]);
    }

    /**
     * Eliminar equivalencia
     */
    public function remove(int $productId, int $unitId): bool
    {
        return $this->db->delete(
            "DELETE FROM product_unit_equivalences
             WHERE product_id = ? AND unit_measure_id = ?",
            [$productId, $unitId]
        ) > 0;
    }
}