<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Application;
use App\Core\Database;
use App\Models\ProductEquivalency;
use App\Models\ProductUnitEquivalence;
use App\Models\UnitMeasure;
use App\Models\Product;

class EquivalencyService
{
    private readonly Database $db;
    private readonly ProductEquivalency $equivalencyModel;
    private readonly ProductUnitEquivalence $unitEquivalenceModel;
    private readonly UnitMeasure $unitModel;
    private readonly Product $productModel;

    public function __construct(Application $app)
    {
        $this->db = $app->make('db');
        $this->equivalencyModel = new ProductEquivalency($this->db);
        $this->unitEquivalenceModel = new ProductUnitEquivalence($this->db);
        $this->unitModel = new UnitMeasure($this->db);
        $this->productModel = new Product($this->db);
    }

    public function getProductEquivalencies(int $productId): array
    {
        $product = $this->productModel->find($productId);
        if (!$product) {
            throw new \Exception('Producto no encontrado');
        }

        $baseUnit = $this->unitModel->find((int) $product['base_unit_id']);
        $equivalencies = $this->equivalencyModel->getByProduct($productId);

        return [
            'product_id' => $productId,
            'product_name' => $product['name'],
            'base_unit' => $baseUnit,
            'equivalencies' => $equivalencies
        ];
    }

    public function createEquivalency(
        int $productId,
        int $unitId,
        float $factor,
        ?string $barcode,
        float $retailPrice,
        float $wholesalePrice,
        float $creditPrice,
        int $userId,
        int $companyId
    ): array {
        $product = $this->productModel->find($productId);
        if (!$product) {
            throw new \Exception('Producto no encontrado');
        }

        if ((int) $product['base_unit_id'] === $unitId) {
            throw new \Exception('No se puede crear equivalencia con la unidad base');
        }

        if ($factor <= 0) {
            throw new \Exception('El factor debe ser mayor a cero');
        }

        if ($this->equivalencyModel->exists($productId, $unitId)) {
            throw new \Exception('Ya existe una equivalencia para esta unidad');
        }

        $unit = $this->unitModel->find($unitId);
        if (!$unit || (int) $unit['company_id'] !== $companyId) {
            throw new \Exception('Unidad de medida no válida');
        }

        $id = $this->equivalencyModel->create([
            'product_id' => $productId,
            'alternative_unit_id' => $unitId,
            'conversion_factor' => $factor,
            'barcode' => $barcode,
            'retail_price' => $retailPrice,
            'wholesale_price' => $wholesalePrice,
            'credit_price' => $creditPrice,
            'status' => 'active'
        ]);

        $this->unitEquivalenceModel->upsert($productId, $unitId, $factor, $userId, $companyId);

        return $this->equivalencyModel->find($id);
    }

    public function updateEquivalency(
        int $id,
        float $newFactor,
        ?string $barcode,
        float $retailPrice,
        float $wholesalePrice,
        float $creditPrice,
        int $userId,
        int $companyId
    ): array {
        $equivalency = $this->equivalencyModel->find($id);
        if (!$equivalency) {
            throw new \Exception('Equivalencia no encontrada');
        }

        if ((float) $equivalency['conversion_factor'] !== $newFactor) {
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
        }

        $this->equivalencyModel->update($id, [
            'conversion_factor' => $newFactor,
            'barcode' => $barcode,
            'retail_price' => $retailPrice,
            'wholesale_price' => $wholesalePrice,
            'credit_price' => $creditPrice
        ]);

        $this->unitEquivalenceModel->upsert(
            (int) $equivalency['product_id'],
            (int) $equivalency['alternative_unit_id'],
            $newFactor,
            $userId,
            $companyId
        );

        return $this->equivalencyModel->find($id);
    }

    public function deactivate(int $id): void
    {
        $equivalency = $this->equivalencyModel->find($id);
        if (!$equivalency) {
            throw new \Exception('Equivalencia no encontrada');
        }

        $this->equivalencyModel->deactivate($id);

        $this->unitEquivalenceModel->remove(
            (int) $equivalency['product_id'],
            (int) $equivalency['alternative_unit_id']
        );
    }

    /**
     * 🛑 CORREGIDO: Se eliminó el argumento extra '0' para evitar ArgumentCountError
     */
    public function findByBarcode(string $barcode): ?array
    {
        $product = $this->productModel->findByBarcode($barcode);
        if ($product) {
            return [
                'type' => 'product',
                'data' => $product,
                'is_base_unit' => true
            ];
        }

        $equivalency = $this->equivalencyModel->findByBarcode($barcode);
        if ($equivalency) {
            return [
                'type' => 'equivalency',
                'data' => $equivalency,
                'is_base_unit' => false
            ];
        }

        return null;
    }

    public function getStockInAllUnits(int $productId, int $warehouseId): array
    {
        $product = $this->productModel->find($productId);
        if (!$product) {
            throw new \Exception('Producto no encontrado');
        }

        $stock = $this->productModel->getStock($productId, $warehouseId);
        if (!$stock) {
            return [
                'product' => $product,
                'base_unit_stock' => null,
                'equivalencies' => []
            ];
        }

        $stockOfficial = (float) $stock['stock_official'];
        $stockInternal = (float) $stock['stock_internal'];

        $baseUnit = $this->unitModel->find((int) $product['base_unit_id']);
        $equivalencies = $this->equivalencyModel->getByProduct($productId);

        $result = [
            'product' => $product,
            'base_unit' => $baseUnit,
            'base_unit_stock' => [
                'official' => $stockOfficial,
                'internal' => $stockInternal
            ],
            'equivalencies' => []
        ];

        foreach ($equivalencies as $eq) {
            $factor = (float) $eq['conversion_factor'];
            $result['equivalencies'][] = [
                'id' => $eq['id'],
                'unit_id' => (int) $eq['alternative_unit_id'],
                'unit_name' => $eq['unit_name'],
                'sunat_code' => $eq['sunat_code'],
                'factor' => $factor,
                'stock_official' => $stockOfficial / $factor,
                'stock_internal' => $stockInternal / $factor
            ];
        }

        return $result;
    }

    public function getFactorHistory(int $productId): array
    {
        return $this->db->fetchAll(
            "SELECT h.*, um.name as unit_name, u.name as user_name
             FROM product_unit_factor_history h
             INNER JOIN unit_measures um ON h.unit_measure_id = um.id
             LEFT JOIN users u ON h.created_by = u.id
             WHERE h.product_id = ?
             ORDER BY h.created_at DESC",
            [$productId]
        );
    }
}