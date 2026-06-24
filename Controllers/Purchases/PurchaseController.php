<?php
declare(strict_types=1);

/**
 * Controller: Purchase
 * =====================
 * Gestión de compras con anulación y reversión de stock
 */

namespace App\Controllers\Purchases;

use App\Core\Controller;
use App\Models\Purchase;
use App\Models\Product;

class PurchaseController extends Controller
{
    private Purchase $purchaseModel;
    private Product $productModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->purchaseModel = new Purchase($this->db);
        $this->productModel = new Product($this->db);
    }

    /**
     * Listar compras (CON NOMBRE DEL PROVEEDOR)
     * GET /api/purchases
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $purchases = $this->db->fetchAll(
            "SELECT p.*, pe.name as provider_name
             FROM purchases p
             LEFT JOIN people pe ON p.supplier_id = pe.id
             WHERE p.company_id = ?
             ORDER BY p.created_at DESC",
            [$user['company_id']]
        );

        $this->success($purchases, 'Compras listadas correctamente');
    }

    /**
     * Obtener compra por ID
     * GET /api/purchases/{id}
     */
    public function show($id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }
        $id = (int) $id; // 🛡️ CORRECCIÓN FORENSE: Casteo seguro ante strict_types
        $purchase = $this->purchaseModel->findWithDetails($id);
        if (!$purchase || $purchase['company_id'] != $user['company_id']) {
            $this->error('Compra no encontrada', 404);
        }
        $this->success($purchase, 'Compra encontrada');
    }

    /**
     * Crear compra
     * POST /api/purchases
     */
    public function store(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();

        if (empty($data['items']) || !is_array($data['items'])) {
            $this->error('Se requieren items de compra', 422);
        }

        if (empty($data['warehouse_id']) || empty($data['supplier_id'])) {
            $this->error('Almacén y proveedor (supplier_id) son obligatorios', 422);
        }

        if (empty($data['document_type']) || empty($data['document_number'])) {
            $this->error('Tipo y número de documento son obligatorios', 422);
        }

        $warehouseId = (int)$data['warehouse_id'];
        $supplierId = (int)$data['supplier_id'];
        $userId = (int)$user['id'];
        $companyId = (int)$user['company_id'];

        // Verificar que el supplier existe en people con type='supplier'
        $supplier = $this->db->fetch(
            "SELECT id FROM people WHERE id = ? AND company_id = ? AND type = 'supplier'",
            [$supplierId, $companyId]
        );

        if (!$supplier) {
            $this->error('Proveedor no encontrado. Asegúrate de que exista en la tabla people con type=supplier', 404);
        }

        // Verificar que el warehouse existe
        $warehouse = $this->db->fetch(
            "SELECT id FROM warehouses WHERE id = ? AND company_id = ?",
            [$warehouseId, $companyId]
        );

        if (!$warehouse) {
            $this->error('Almacén no encontrado', 404);
        }

        $this->db->beginTransaction();

        try {
            $purchaseId = $this->purchaseModel->create([
                'company_id' => $companyId,
                'warehouse_id' => $warehouseId,
                'supplier_id' => $supplierId,
                'user_id' => $userId,
                'document_type' => $data['document_type'],
                'document_number' => $data['document_number'],
                'subtotal' => (float)($data['subtotal'] ?? 0),
                'igv' => (float)($data['igv'] ?? 0),
                'total' => (float)($data['total'] ?? 0),
                'is_exonerated' => (int)($data['is_exonerated'] ?? 0),
                'status' => 'completed'
            ]);

            $hasInvoice = in_array($data['document_type'], ['factura', 'boleta']);

            foreach ($data['items'] as $item) {
                if (empty($item['product_id']) || empty($item['quantity']) || !isset($item['unit_cost'])) {
                    throw new \Exception("Item inválido: product_id, quantity y unit_cost son obligatorios");
                }

                $this->db->insert(
                    "INSERT INTO purchase_details
                    (purchase_id, product_id, unit_measure_id, transaction_unit_id,
                     transaction_quantity, conversion_factor_used, quantity,
                     unit_cost, subtotal)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $purchaseId,
                        (int)$item['product_id'],
                        (int)($item['unit_measure_id'] ?? 0),
                        isset($item['transaction_unit_id']) ? (int)$item['transaction_unit_id'] : null,
                        isset($item['transaction_quantity']) ? (float)$item['transaction_quantity'] : null,
                        (float)($item['conversion_factor_used'] ?? 1),
                        (float)$item['quantity'],
                        (float)$item['unit_cost'],
                        (float)$item['subtotal']
                    ]
                );

                $quantityBase = (float)$item['quantity'];
                $conversionFactor = (float)($item['conversion_factor_used'] ?? 1);
                if ($conversionFactor > 0 && $conversionFactor !== 1.0) {
                    $quantityBase = $quantityBase * $conversionFactor;
                }

                $stockOfficial = $hasInvoice ? $quantityBase : 0.0;
                $stockInternal = $quantityBase;

                $this->productModel->updateStock(
                    (int)$item['product_id'],
                    $warehouseId,
                    $stockOfficial,
                    $stockInternal
                );

                if ($hasInvoice) {
                    $this->db->insert(
                        "INSERT INTO inventory_movements
                        (company_id, warehouse_id, product_id, transaction_unit_id,
                         transaction_quantity, conversion_factor_used, user_id,
                         movement_type, stock_type, reason, quantity,
                         reference_document, observations)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'in', 'official', 'purchase', ?, ?, ?)",
                        [
                            $companyId,
                            $warehouseId,
                            (int)$item['product_id'],
                            $item['transaction_unit_id'] ?? null,
                            $item['transaction_quantity'] ?? null,
                            $conversionFactor,
                            $userId,
                            $quantityBase,
                            $data['document_number'],
                            "Compra {$data['document_type']}"
                        ]
                    );
                }

                $this->db->insert(
                    "INSERT INTO inventory_movements
                    (company_id, warehouse_id, product_id, transaction_unit_id,
                     transaction_quantity, conversion_factor_used, user_id,
                     movement_type, stock_type, reason, quantity,
                     reference_document, observations)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'in', 'internal', 'purchase', ?, ?, ?)",
                    [
                        $companyId,
                        $warehouseId,
                        (int)$item['product_id'],
                        $item['transaction_unit_id'] ?? null,
                        $item['transaction_quantity'] ?? null,
                        $conversionFactor,
                        $userId,
                        $quantityBase,
                        $data['document_number'],
                        "Compra {$data['document_type']}"
                    ]
                );

                $existingPrices = $this->productModel->getPrices((int)$item['product_id']);

                if ($existingPrices) {
                    $this->db->update(
                        "UPDATE product_prices
                         SET purchase_price = ?, updated_at = NOW()
                         WHERE product_id = ?",
                        [(float)$item['unit_cost'], (int)$item['product_id']]
                    );
                } else {
                    $this->db->insert(
                        "INSERT INTO product_prices (product_id, purchase_price, retail_price, wholesale_price, credit_price)
                         VALUES (?, ?, 0, 0, 0)",
                        [(int)$item['product_id'], (float)$item['unit_cost']]
                    );
                }
            }

            $this->db->commit();
            $purchase = $this->purchaseModel->findWithDetails($purchaseId);
            $this->success($purchase, 'Compra registrada exitosamente', 201);

        } catch (\Exception $e) {
            $this->db->rollback();
            error_log("Error al registrar compra: " . $e->getMessage());
            $this->error('Error al registrar compra: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Anular compra
     * POST /api/purchases/{id}/void
     */
    public function void($id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }
        $id = (int) $id; // 🛡️ CORRECCIÓN FORENSE: Casteo seguro ante strict_types

        $purchase = $this->db->fetch(
            "SELECT * FROM purchases WHERE id = ?",
            [$id]
        );

        if (!$purchase) {
            $this->error('Compra no encontrada', 404);
        }

        if ($purchase['company_id'] != $user['company_id']) {
            $this->error('Compra no pertenece a tu empresa', 403);
        }

        $status = $purchase['status'] ?? 'completed';
        if ($status !== 'completed') {
            $this->error('Solo se pueden anular compras completadas', 400);
        }

        $details = $this->db->fetchAll(
            "SELECT * FROM purchase_details WHERE purchase_id = ?",
            [$id]
        );

        if (empty($details)) {
            $this->error('La compra no tiene detalles', 400);
        }

        $this->db->beginTransaction();

        try {
            $hasInvoice = in_array($purchase['document_type'], ['factura', 'boleta']);

            foreach ($details as $detail) {
                $quantityBase = (float)$detail['quantity'];
                $conversionFactor = (float)($detail['conversion_factor_used'] ?? 1);
                if ($conversionFactor > 0 && $conversionFactor !== 1.0) {
                    $quantityBase = $quantityBase * $conversionFactor;
                }

                $stockOfficial = $hasInvoice ? -$quantityBase : 0.0;
                $stockInternal = -$quantityBase;

                $this->productModel->updateStock(
                    (int)$detail['product_id'],
                    (int)$purchase['warehouse_id'],
                    $stockOfficial,
                    $stockInternal
                );

                if ($hasInvoice) {
                    $this->db->insert(
                        "INSERT INTO inventory_movements
                        (company_id, warehouse_id, product_id, transaction_unit_id,
                         transaction_quantity, conversion_factor_used, user_id,
                         movement_type, stock_type, reason, quantity,
                         reference_document, observations)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'out', 'official', 'purchase_void', ?, ?, ?)",
                        [
                            $user['company_id'],
                            $purchase['warehouse_id'],
                            $detail['product_id'],
                            $detail['transaction_unit_id'] ?? null,
                            $detail['transaction_quantity'] ?? null,
                            $conversionFactor,
                            $user['id'],
                            $quantityBase,
                            "{$purchase['document_number']} (ANULADA)",
                            'Anulación de compra - Reversión de stock'
                        ]
                    );
                }

                $this->db->insert(
                    "INSERT INTO inventory_movements
                    (company_id, warehouse_id, product_id, transaction_unit_id,
                     transaction_quantity, conversion_factor_used, user_id,
                     movement_type, stock_type, reason, quantity,
                     reference_document, observations)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'out', 'internal', 'purchase_void', ?, ?, ?)",
                    [
                        $user['company_id'],
                        $purchase['warehouse_id'],
                        $detail['product_id'],
                        $detail['transaction_unit_id'] ?? null,
                        $detail['transaction_quantity'] ?? null,
                        $conversionFactor,
                        $user['id'],
                        $quantityBase,
                        "{$purchase['document_number']} (ANULADA)",
                        'Anulación de compra - Reversión de stock'
                    ]
                );
            }

            try {
                $this->db->update(
                    "UPDATE purchases
                     SET status = 'voided',
                         voided_at = NOW(),
                         voided_by = ?
                     WHERE id = ?",
                    [$user['id'], $id]
                );
            } catch (\Exception $e) {
                error_log("Error actualizando estado de compra: " . $e->getMessage());
            }

            $this->db->commit();

            $this->success([
                'purchase_id' => $id,
                'document_number' => $purchase['document_number'],
                'reverted_items' => count($details),
                'message' => 'Compra anulada y stock revertido correctamente'
            ], 'Compra anulada exitosamente');

        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al anular compra: ' . $e->getMessage(), 500);
        }
    }
}