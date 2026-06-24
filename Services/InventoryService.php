<?php
/**
 * Servicio: InventoryService
 * ===========================
 * Lógica de negocio para inventario con equivalencias
 *
 * NOTA: products NO tiene fiscal_cost, internal_cost, stock_min, stock_max
 * Se usa product_prices para costos y umbrales fijos para alertas.
 */

namespace App\Services;

use App\Core\Application;
use App\Core\Database;
use App\Models\Product;
use App\Models\ProductEquivalency;
use App\Models\InventoryMovement;
use App\Models\UnitMeasure;

class InventoryService
{
    private Database $db;
    private Product $productModel;
    private ProductEquivalency $equivalencyModel;
    private InventoryMovement $movementModel;
    private UnitMeasure $unitModel;

    public function __construct(Application $app)
    {
        $this->db = $app->make('db');
        $this->productModel = new Product($this->db);
        $this->equivalencyModel = new ProductEquivalency($this->db);
        $this->movementModel = new InventoryMovement($this->db);
        $this->unitModel = new UnitMeasure($this->db);
    }

    /**
     * Convertir cantidad a unidad base
     */
    public function convertToBase(int $productId, int $unitId, float $quantity): float
    {
        $product = $this->productModel->find($productId);
        if ($product['base_unit_id'] == $unitId) {
            return $quantity;
        }
        return $this->equivalencyModel->convertToBase($productId, $unitId, $quantity);
    }

    /**
     * Convertir cantidad desde unidad base
     */
    public function convertFromBase(int $productId, int $unitId, float $quantityBase): float
    {
        $product = $this->productModel->find($productId);
        if ($product['base_unit_id'] == $unitId) {
            return $quantityBase;
        }
        return $this->equivalencyModel->convertFromBase($productId, $unitId, $quantityBase);
    }

    /**
     * Validar stock suficiente
     */
    public function hasEnoughStock(int $productId, int $warehouseId, float $quantity, int $unitId, string $stockType = 'official'): bool
    {
        $quantityBase = $this->convertToBase($productId, $unitId, $quantity);
        return $this->productModel->hasEnoughStock($productId, $warehouseId, $quantityBase, $stockType);
    }

    /**
     * Registrar entrada de inventario (compra)
     */
    public function recordPurchase(
        int $companyId,
        int $warehouseId,
        int $productId,
        int $unitId,
        float $quantity,
        float $conversionFactor,
        int $userId,
        string $stockType,
        string $referenceDocument,
        string $observations = ''
    ): array {
        $this->db->beginTransaction();

        try {
            $quantityBase = $this->convertToBase($productId, $unitId, $quantity);

            $this->productModel->updateStock($productId, $warehouseId, $quantityBase, $quantityBase);

            $movementId = $this->movementModel->recordMovement([
                'company_id' => $companyId,
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'transaction_unit_id' => $unitId,
                'transaction_quantity' => $quantity,
                'conversion_factor_used' => $conversionFactor,
                'user_id' => $userId,
                'movement_type' => 'in',
                'stock_type' => $stockType,
                'reason' => 'purchase',
                'quantity' => $quantityBase,
                'reference_document' => $referenceDocument,
                'observations' => $observations
            ]);

            $this->db->commit();

            return [
                'success' => true,
                'movement_id' => $movementId,
                'quantity_base' => $quantityBase,
                'message' => "Entrada registrada: {$quantity} en unidad base = {$quantityBase}"
            ];

        } catch (\Exception $e) {
            $this->db->rollback();
            return [
                'success' => false,
                'message' => 'Error al registrar entrada: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Registrar salida de inventario (venta)
     */
    public function recordSale(
        int $companyId,
        int $warehouseId,
        int $productId,
        int $unitId,
        float $quantity,
        float $conversionFactor,
        int $userId,
        string $stockType,
        string $referenceDocument,
        string $observations = ''
    ): array {
        $this->db->beginTransaction();

        try {
            $quantityBase = $this->convertToBase($productId, $unitId, $quantity);

            if (!$this->productModel->hasEnoughStock($productId, $warehouseId, $quantityBase, $stockType)) {
                throw new \Exception("Stock insuficiente");
            }

            $this->productModel->updateStock($productId, $warehouseId, -$quantityBase, -$quantityBase);

            $movementId = $this->movementModel->recordMovement([
                'company_id' => $companyId,
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'transaction_unit_id' => $unitId,
                'transaction_quantity' => $quantity,
                'conversion_factor_used' => $conversionFactor,
                'user_id' => $userId,
                'movement_type' => 'out',
                'stock_type' => $stockType,
                'reason' => 'sale',
                'quantity' => $quantityBase,
                'reference_document' => $referenceDocument,
                'observations' => $observations
            ]);

            $this->db->commit();

            return [
                'success' => true,
                'movement_id' => $movementId,
                'quantity_base' => $quantityBase,
                'message' => "Salida registrada: {$quantity} en unidad base = {$quantityBase}"
            ];

        } catch (\Exception $e) {
            $this->db->rollback();
            return [
                'success' => false,
                'message' => 'Error al registrar salida: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Transferir entre almacenes
     */
    public function transfer(
        int $companyId,
        int $originWarehouseId,
        int $destWarehouseId,
        int $productId,
        int $unitId,
        float $quantity,
        float $conversionFactor,
        int $userId,
        string $observations = ''
    ): array {
        $this->db->beginTransaction();

        try {
            $quantityBase = $this->convertToBase($productId, $unitId, $quantity);

            if (!$this->productModel->hasEnoughStock($productId, $originWarehouseId, $quantityBase, 'internal')) {
                throw new \Exception("Stock insuficiente en almacén origen");
            }

            $this->productModel->updateStock($productId, $originWarehouseId, 0, -$quantityBase);
            $this->productModel->updateStock($productId, $destWarehouseId, 0, $quantityBase);

            $this->movementModel->recordMovement([
                'company_id' => $companyId,
                'warehouse_id' => $originWarehouseId,
                'product_id' => $productId,
                'transaction_unit_id' => $unitId,
                'transaction_quantity' => $quantity,
                'conversion_factor_used' => $conversionFactor,
                'user_id' => $userId,
                'movement_type' => 'out',
                'stock_type' => 'internal',
                'reason' => 'transfer',
                'quantity' => $quantityBase,
                'reference_document' => "TRF-{$productId}",
                'observations' => "Transferencia a almacén {$destWarehouseId}. {$observations}"
            ]);

            $this->movementModel->recordMovement([
                'company_id' => $companyId,
                'warehouse_id' => $destWarehouseId,
                'product_id' => $productId,
                'transaction_unit_id' => $unitId,
                'transaction_quantity' => $quantity,
                'conversion_factor_used' => $conversionFactor,
                'user_id' => $userId,
                'movement_type' => 'in',
                'stock_type' => 'internal',
                'reason' => 'transfer',
                'quantity' => $quantityBase,
                'reference_document' => "TRF-{$productId}",
                'observations' => "Transferencia desde almacén {$originWarehouseId}. {$observations}"
            ]);

            $this->db->commit();

            return [
                'success' => true,
                'quantity_base' => $quantityBase,
                'message' => "Transferencia exitosa: {$quantity} = {$quantityBase} en unidad base"
            ];

        } catch (\Exception $e) {
            $this->db->rollback();
            return [
                'success' => false,
                'message' => 'Error en transferencia: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Ajustar inventario
     */
    public function adjust(
        int $companyId,
        int $warehouseId,
        int $productId,
        float $newStockOfficial,
        float $newStockInternal,
        int $userId,
        string $reason,
        string $observations = '',
        bool $affectFiscal = true
    ): array {
        $this->db->beginTransaction();

        try {
            $currentStock = $this->productModel->getStock($productId, $warehouseId);

            if (!$currentStock) {
                throw new \Exception("No existe registro de stock para este producto en este almacén");
            }

            $diffOfficial = $newStockOfficial - (float) $currentStock['stock_official'];
            $diffInternal = $newStockInternal - (float) $currentStock['stock_internal'];

            $this->productModel->updateStock($productId, $warehouseId, $diffOfficial, $diffInternal);

            if ($affectFiscal && $diffOfficial != 0) {
                $this->movementModel->recordMovement([
                    'company_id' => $companyId,
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'user_id' => $userId,
                    'movement_type' => $diffOfficial > 0 ? 'in' : 'out',
                    'stock_type' => 'official',
                    'reason' => 'adjustment',
                    'quantity' => abs($diffOfficial),
                    'observations' => "Ajuste: {$reason}. {$observations}"
                ]);
            }

            if ($diffInternal != 0) {
                $this->movementModel->recordMovement([
                    'company_id' => $companyId,
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'user_id' => $userId,
                    'movement_type' => $diffInternal > 0 ? 'in' : 'out',
                    'stock_type' => 'internal',
                    'reason' => 'adjustment',
                    'quantity' => abs($diffInternal),
                    'observations' => "Ajuste: {$reason}. {$observations}"
                ]);
            }

            $this->db->commit();

            return [
                'success' => true,
                'diff_official' => $diffOfficial,
                'diff_internal' => $diffInternal,
                'message' => "Ajuste registrado. Diferencia oficial: {$diffOfficial}, interna: {$diffInternal}"
            ];

        } catch (\Exception $e) {
            $this->db->rollback();
            return [
                'success' => false,
                'message' => 'Error en ajuste: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener stock disponible en todas las unidades
     */
    public function getStockInAllUnits(int $productId, int $warehouseId): array
    {
        $stock = $this->productModel->getStock($productId, $warehouseId);
        $product = $this->productModel->find($productId);

        if (!$stock || !$product) {
            return [];
        }

        $baseUnit = $this->unitModel->find($product['base_unit_id']);
        $equivalencies = $this->equivalencyModel->getByProduct($productId);

        $result = [
            'base_unit' => [
                'id' => $product['base_unit_id'],
                'name' => $baseUnit['name'],
                'stock_official' => (float) $stock['stock_official'],
                'stock_internal' => (float) $stock['stock_internal']
            ],
            'equivalencies' => []
        ];

        // 🛠️ CORRECCIÓN CRÍTICA: Leer alternative_unit_id desde el array devuelto por el modelo
        foreach ($equivalencies as $eq) {
            $result['equivalencies'][] = [
                'unit_id' => $eq['alternative_unit_id'], // Antes decía 'unit_measure_id' y causaba warning y null
                'unit_name' => $eq['unit_name'],
                'factor' => (float) $eq['conversion_factor'],
                'stock_official' => (float) $stock['stock_official'] / $eq['conversion_factor'],
                'stock_internal' => (float) $stock['stock_internal'] / $eq['conversion_factor']
            ];
        }

        return $result;
    }
}