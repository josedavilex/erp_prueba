<?php

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class ProductEquivalency extends Model
{
    protected string $table = 'product_equivalencies';
    protected array $fillable = [
        'product_id',
        'alternative_unit_id',
        'conversion_factor',
        'barcode',
        'status',
        'retail_price',
        'wholesale_price',
        'credit_price'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener equivalencias de un producto
     */
    public function getByProduct(int $productId): array
    {
        return $this->db->fetchAll(
            "SELECT pe.*, um.name as unit_name, um.sunat_code
             FROM product_equivalencies pe
             INNER JOIN unit_measures um ON pe.alternative_unit_id = um.id
             WHERE pe.product_id = ? AND pe.status = 'active'
             ORDER BY pe.conversion_factor ASC",
            [$productId]
        );
    }

    /**
     * Buscar por barcode
     */
    public function findByBarcode(string $barcode): ?array
    {
        return $this->db->fetch(
            "SELECT pe.*, p.name as product_name, um.name as unit_name
             FROM product_equivalencies pe
             INNER JOIN products p ON pe.product_id = p.id
             INNER JOIN unit_measures um ON pe.alternative_unit_id = um.id
             WHERE pe.barcode = ? AND pe.status = 'active'
             LIMIT 1",
            [$barcode]
        );
    }

    /**
     * Verificar si existe equivalencia
     */
    public function exists(int $productId, int $unitId): bool
    {
        $result = $this->db->fetch(
            "SELECT id FROM product_equivalencies
             WHERE product_id = ? AND alternative_unit_id = ? AND status = 'active'
             LIMIT 1",
            [$productId, $unitId]
        );
        return $result !== null;
    }

    /**
     * Crear equivalencia (con precios)
     */
    public function createEquivalency(array $data): int
    {
        // Validar que no exista duplicado
        if ($this->exists($data['product_id'], $data['alternative_unit_id'])) {
            throw new \Exception("Ya existe una equivalencia para esta unidad");
        }
        return $this->create($data);
    }

    /**
     * Actualizar factor de conversión
     */
    public function updateFactor(int $id, float $newFactor, int $userId, int $companyId): bool
    {
        $equivalency = $this->find($id);
        if (!$equivalency) {
            throw new \Exception("Equivalencia no encontrada");
        }

        // Registrar en historial
        $this->db->insert(
            "INSERT INTO product_unit_factor_history
            (company_id, product_id, unit_measure_id, factor_value, effective_date_start, created_by)
            VALUES (?, ?, ?, ?, NOW(), ?)",
            [
                $companyId,
                $equivalency['product_id'],
                $equivalency['alternative_unit_id'],
                $equivalency['conversion_factor'],
                $userId
            ]
        );

        // Actualizar factor
        return $this->update($id, ['conversion_factor' => $newFactor]);
    }

    /**
     * Desactivar equivalencia
     */
    public function deactivate(int $id): bool
    {
        return $this->update($id, ['status' => 'inactive']);
    }

    /**
     * Calcular cantidad en unidad base
     */
    public function convertToBase(int $productId, int $unitId, float $quantity): float
    {
        $equivalency = $this->db->fetch(
            "SELECT conversion_factor FROM product_equivalencies
             WHERE product_id = ? AND alternative_unit_id = ? AND status = 'active'
             LIMIT 1",
            [$productId, $unitId]
        );

        if (!$equivalency) {
            return $quantity;
        }

        return $quantity * $equivalency['conversion_factor'];
    }

    /**
     * Calcular cantidad en unidad equivalente
     */
    public function convertFromBase(int $productId, int $unitId, float $quantityBase): float
    {
        $equivalency = $this->db->fetch(
            "SELECT conversion_factor FROM product_equivalencies
             WHERE product_id = ? AND alternative_unit_id = ? AND status = 'active'
             LIMIT 1",
            [$productId, $unitId]
        );

        if (!$equivalency) {
            return $quantityBase;
        }

        return $quantityBase / $equivalency['conversion_factor'];
    }

    /**
     * Validar que la cantidad sea entera en unidad base
     */
    public function validateWholeNumber(int $productId, int $unitId, float $quantity): bool
    {
        $quantityBase = $this->convertToBase($productId, $unitId, $quantity);
        return fmod($quantityBase, 1) === 0.0;
    }
}