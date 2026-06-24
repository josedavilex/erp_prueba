<?php
/**
 * Controller: Inventory
 * ======================
 * Gestión de inventario con doble kardex y transferencias
 *
 * Basado en la estructura real de la BD:
 * - products NO tiene: fiscal_cost, internal_cost, stock_min, stock_max
 * - product_stock tiene: stock_official, stock_internal
 */

namespace App\Controllers\Inventory;

use App\Core\Controller;
use App\Services\InventoryService;
use App\Models\InventoryMovement;
use App\Models\Product;

class InventoryController extends Controller
{
    private InventoryService $inventoryService;
    private InventoryMovement $movementModel;
    private Product $productModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->inventoryService = new InventoryService($app);
        $this->movementModel = new InventoryMovement($this->db);
        $this->productModel = new Product($this->db);
    }

    /**
     * Listar inventario
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $warehouseId = $this->input('warehouse_id');
        if (!$warehouseId) {
            $warehouseId = $user['default_warehouse_id'] ?? null;
        }

        if (!$warehouseId) {
            $this->error('warehouse_id es obligatorio', 422);
        }

        $inventory = $this->db->fetchAll(
            "SELECT p.id, p.name, p.sku, p.barcode, p.base_unit_id, um.name as unit_name,
             ps.stock_official, ps.stock_internal
             FROM products p
             INNER JOIN product_stock ps ON p.id = ps.product_id
             INNER JOIN unit_measures um ON p.base_unit_id = um.id
             WHERE p.company_id = ? AND ps.warehouse_id = ? AND p.deleted_at IS NULL
             ORDER BY p.name ASC",
            [$user['company_id'], $warehouseId]
        );

        $this->success($inventory, 'Inventario listado correctamente');
    }

    /**
     * Obtener stock de un producto
     */
    public function getProductStock(int $productId): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $warehouseId = $this->input('warehouse_id');
        if (!$warehouseId) {
            $warehouseId = $user['default_warehouse_id'] ?? null;
        }

        if (!$warehouseId) {
            $this->error('warehouse_id es obligatorio', 422);
        }

        $stockInAllUnits = $this->inventoryService->getStockInAllUnits($productId, $warehouseId);

        if (empty($stockInAllUnits)) {
            $this->error('Producto no encontrado o sin stock en este almacén', 404);
        }

        $this->success($stockInAllUnits, 'Stock del producto en todas las unidades');
    }

    /**
     * Ajustar inventario
     */
    public function adjust(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();
        $required = ['product_id', 'warehouse_id', 'new_stock_official', 'new_stock_internal', 'reason'];
        foreach ($required as $field) {
            if (!isset($data[$field])) {
                $this->error("El campo {$field} es obligatorio", 422);
            }
        }

        $result = $this->inventoryService->adjust(
            $user['company_id'],
            $data['warehouse_id'],
            $data['product_id'],
            $data['new_stock_official'],
            $data['new_stock_internal'],
            $user['id'],
            $data['reason'],
            $data['observations'] ?? '',
            $data['affect_fiscal'] ?? true
        );

        if ($result['success']) {
            $this->success($result, 'Ajuste de inventario registrado correctamente');
        } else {
            $this->error($result['message'], 400);
        }
    }

    /**
     * Transferir entre almacenes (MÓDULO 3 - FASE 2)
     * 
     * Proceso:
     * 1. Validar stock en almacén origen
     * 2. Restar stock en origen
     * 3. Sumar stock en destino
     * 4. Registrar movimiento de salida (kardex origen)
     * 5. Registrar movimiento de entrada (kardex destino)
     */
    public function transfer(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();

        // Validaciones básicas
        $required = ['product_id', 'origin_warehouse_id', 'dest_warehouse_id', 'quantity'];
        foreach ($required as $field) {
            if (!isset($data[$field])) {
                $this->error("El campo {$field} es obligatorio", 422);
            }
        }

        // Validar que los almacenes sean diferentes
        if ($data['origin_warehouse_id'] == $data['dest_warehouse_id']) {
            $this->error('El almacén de origen y destino deben ser diferentes', 400);
        }

        // Verificar que ambos almacenes pertenezcan a la misma empresa
        $originWarehouse = $this->db->fetch(
            "SELECT * FROM warehouses WHERE id = ? AND company_id = ?",
            [$data['origin_warehouse_id'], $user['company_id']]
        );

        $destWarehouse = $this->db->fetch(
            "SELECT * FROM warehouses WHERE id = ? AND company_id = ?",
            [$data['dest_warehouse_id'], $user['company_id']]
        );

        if (!$originWarehouse || !$destWarehouse) {
            $this->error('Uno o ambos almacenes no existen o no pertenecen a tu empresa', 403);
        }

        // Verificar que el producto existe
        $product = $this->productModel->find($data['product_id']);
        if (!$product || $product['company_id'] != $user['company_id']) {
            $this->error('Producto no encontrado', 404);
        }

        // Obtener unidad de medida (usar base_unit_id si no se especifica)
        $unitId = $data['unit_id'] ?? $product['base_unit_id'];

        // Calcular factor de conversión
        $conversionFactor = 1.0;
        if ($unitId != $product['base_unit_id']) {
            // ✅ CORREGIDO: Usar unit_id en lugar de alternative_unit_id
            $factor = $this->db->fetch(
                "SELECT conversion_factor FROM product_equivalencies
                 WHERE product_id = ? AND unit_id = ? AND status = 'active'
                 LIMIT 1",
                [$data['product_id'], $unitId]
            );
            $conversionFactor = $factor ? (float) $factor['conversion_factor'] : 1.0;
        }

        // Calcular cantidad en unidad base
        $quantityBase = $data['quantity'] * $conversionFactor;

        // Validar stock en almacén origen
        $originStock = $this->productModel->getStock($data['product_id'], $data['origin_warehouse_id']);
        $availableStock = $originStock ? (float) $originStock['stock_internal'] : 0;

        if ($availableStock < $quantityBase) {
            $this->error(
                "Stock insuficiente en almacén origen. " .
                "Disponible: {$availableStock}, Solicitado: {$quantityBase}",
                400
            );
        }

        $this->db->beginTransaction();

        try {
            // 1. Restar stock en origen
            $this->productModel->updateStock(
                $data['product_id'],
                $data['origin_warehouse_id'],
                0,              // stock_official no cambia
                -$quantityBase  // stock_internal disminuye
            );

            // 2. Sumar stock en destino
            $this->productModel->updateStock(
                $data['product_id'],
                $data['dest_warehouse_id'],
                0,              // stock_official no cambia
                $quantityBase   // stock_internal aumenta
            );

            // 3. Registrar movimiento de salida (kardex interno - origen)
            $this->db->insert(
                "INSERT INTO inventory_movements
                (company_id, warehouse_id, product_id, transaction_unit_id,
                 transaction_quantity, conversion_factor_used, user_id,
                 movement_type, stock_type, reason, quantity,
                 reference_document, observations)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'out', 'internal', 'transfer', ?, ?, ?)",
                [
                    $user['company_id'],
                    $data['origin_warehouse_id'],
                    $data['product_id'],
                    $unitId,
                    $data['quantity'],
                    $conversionFactor,
                    $user['id'],
                    $quantityBase,
                    "TRF-{$data['product_id']}-" . date('Ymd'),
                    "Transferencia a almacén {$destWarehouse['name']} (ID: {$data['dest_warehouse_id']}). " . 
                    ($data['observations'] ?? '')
                ]
            );

            // 4. Registrar movimiento de entrada (kardex interno - destino)
            $this->db->insert(
                "INSERT INTO inventory_movements
                (company_id, warehouse_id, product_id, transaction_unit_id,
                 transaction_quantity, conversion_factor_used, user_id,
                 movement_type, stock_type, reason, quantity,
                 reference_document, observations)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'in', 'internal', 'transfer', ?, ?, ?)",
                [
                    $user['company_id'],
                    $data['dest_warehouse_id'],
                    $data['product_id'],
                    $unitId,
                    $data['quantity'],
                    $conversionFactor,
                    $user['id'],
                    $quantityBase,
                    "TRF-{$data['product_id']}-" . date('Ymd'),
                    "Transferencia desde almacén {$originWarehouse['name']} (ID: {$data['origin_warehouse_id']}). " . 
                    ($data['observations'] ?? '')
                ]
            );

            $this->db->commit();

            $this->success([
                'product_id' => $data['product_id'],
                'product_name' => $product['name'],
                'origin_warehouse' => $originWarehouse['name'],
                'dest_warehouse' => $destWarehouse['name'],
                'quantity_transferred' => $data['quantity'],
                'unit_id' => $unitId,
                'quantity_base' => $quantityBase,
                'conversion_factor' => $conversionFactor,
                'message' => "Transferencia exitosa: {$data['quantity']} unidades transferidas de " .
                            "{$originWarehouse['name']} a {$destWarehouse['name']}"
            ], 'Transferencia realizada correctamente');

        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al realizar transferencia: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Obtener kardex fiscal
     */
    public function getFiscalKardex(int $productId): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $warehouseId = $this->input('warehouse_id');
        if (!$warehouseId) {
            $warehouseId = $user['default_warehouse_id'] ?? null;
        }

        if (!$warehouseId) {
            $this->error('warehouse_id es obligatorio', 422);
        }

        $kardex = $this->movementModel->getFiscalKardex($user['company_id'], $warehouseId, $productId);
        $this->success($kardex, 'Kardex fiscal obtenido');
    }

    /**
     * Obtener kardex interno
     */
    public function getInternalKardex(int $productId): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $warehouseId = $this->input('warehouse_id');
        if (!$warehouseId) {
            $warehouseId = $user['default_warehouse_id'] ?? null;
        }

        if (!$warehouseId) {
            $this->error('warehouse_id es obligatorio', 422);
        }

        $kardex = $this->movementModel->getInternalKardex($user['company_id'], $warehouseId, $productId);
        $this->success($kardex, 'Kardex interno obtenido');
    }

    /**
     * Obtener productos con stock bajo
     */
    public function getLowStock(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $warehouseId = $this->input('warehouse_id');
        if (!$warehouseId) {
            $warehouseId = $user['default_warehouse_id'] ?? null;
        }

        if (!$warehouseId) {
            $this->error('warehouse_id es obligatorio', 422);
        }

        $lowStock = $this->db->fetchAll(
            "SELECT p.*, ps.stock_official, ps.stock_internal
             FROM products p
             INNER JOIN product_stock ps ON p.id = ps.product_id
             WHERE p.company_id = ?
             AND ps.warehouse_id = ?
             AND (ps.stock_official < 10 OR ps.stock_internal < 10)
             AND p.status = 'active'
             AND p.deleted_at IS NULL",
            [$user['company_id'], $warehouseId]
        );

        $this->success($lowStock, 'Productos con stock bajo');
    }

    /**
     * Verificar stock antes de venta (endpoint de validación)
     */
    public function checkStockBeforeSale(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();

        if (empty($data['items']) || empty($data['warehouse_id'])) {
            $this->error('Items y warehouse_id son obligatorios', 422);
        }

        $insufficientItems = [];
        $hasStock = true;

        foreach ($data['items'] as $item) {
            $stock = $this->productModel->getStock($item['product_id'], $data['warehouse_id']);
            
            $quantityBase = $item['quantity'];
            if (!empty($item['conversion_factor_used'])) {
                $quantityBase = $item['quantity'] * $item['conversion_factor_used'];
            }

            $availableStock = $stock ? (float) $stock['stock_internal'] : 0;
            
            if ($availableStock < $quantityBase) {
                $hasStock = false;
                $insufficientItems[] = [
                    'product_id' => $item['product_id'],
                    'product_name' => $this->getProductName($item['product_id']),
                    'requested_quantity' => $quantityBase,
                    'available_stock' => $availableStock,
                    'difference' => $availableStock - $quantityBase
                ];
            }
        }

        $this->success([
            'has_stock' => $hasStock,
            'insufficient_items' => $insufficientItems,
            'warehouse_id' => $data['warehouse_id']
        ], 'Validación de stock completada');
    }

    /**
     * Obtener configuración de ventas sin stock
     */
    public function getSalesWithoutStockConfig(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $config = $this->db->fetch(
            "SELECT setting_value FROM company_settings 
             WHERE company_id = ? AND setting_key = 'allow_sales_without_stock'",
            [$user['company_id']]
        );

        $this->success([
            'allow_sales_without_stock' => $config && $config['setting_value'] === '1',
            'user_can_override' => isset($user['can_sell_without_stock']) && $user['can_sell_without_stock']
        ], 'Configuración obtenida');
    }

    /**
     * Actualizar configuración de ventas sin stock
     */
    public function updateSalesWithoutStockConfig(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();

        if (!isset($data['allow_sales_without_stock'])) {
            $this->error('El campo allow_sales_without_stock es obligatorio', 422);
        }

        $allowWithoutStock = $data['allow_sales_without_stock'] ? '1' : '0';

        // Verificar si existe la configuración
        $existing = $this->db->fetch(
            "SELECT id FROM company_settings 
             WHERE company_id = ? AND setting_key = 'allow_sales_without_stock'",
            [$user['company_id']]
        );

        if ($existing) {
            $this->db->update(
                "UPDATE company_settings SET setting_value = ? 
                 WHERE company_id = ? AND setting_key = 'allow_sales_without_stock'",
                [$allowWithoutStock, $user['company_id']]
            );
        } else {
            $this->db->insert(
                "INSERT INTO company_settings (company_id, setting_key, setting_value) 
                 VALUES (?, 'allow_sales_without_stock', ?)",
                [$user['company_id'], $allowWithoutStock]
            );
        }

        $this->success([
            'allow_sales_without_stock' => $allowWithoutStock === '1'
        ], 'Configuración actualizada correctamente');
    }

    /**
     * Obtener nombre del producto (helper)
     */
    private function getProductName(int $productId): string
    {
        $product = $this->productModel->find($productId);
        return $product['name'] ?? "Producto ID {$productId}";
    }
}