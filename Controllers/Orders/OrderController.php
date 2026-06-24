<?php
declare(strict_types=1);

namespace App\Controllers\Orders;

use App\Core\Controller;
use App\Models\Product;
use App\Services\InventoryService;

class OrderController extends Controller
{
    private InventoryService $inventoryService;
    private Product $productModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->inventoryService = new InventoryService($app);
        $this->productModel = new Product($this->db);
    }

    public function index(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $orders = $this->db->fetchAll(
            "SELECT o.*, 
                    p.name as customer_name, 
                    u.name as user_name 
             FROM orders o
             LEFT JOIN people p ON o.customer_id = p.id
             LEFT JOIN users u ON o.user_id = u.id
             WHERE o.company_id = ?
             ORDER BY o.created_at DESC",
            [$user['company_id']]
        );

        $this->success($orders, 'Pedidos listados correctamente');
    }

    public function show($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id;

        $order = $this->db->fetch("SELECT * FROM orders WHERE id = ? AND company_id = ?", [$id, $user['company_id']]);
        if (!$order) $this->error('Pedido no encontrado', 404);

        $order['items'] = $this->db->fetchAll(
            "SELECT oi.*, p.name as product_name, p.sku as product_sku 
             FROM order_items oi
             LEFT JOIN products p ON oi.product_id = p.id
             WHERE oi.order_id = ?",
            [$id]
        );

        $this->success($order, 'Pedido encontrado');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();
        if (empty($data['items']) || !is_array($data['items'])) {
            $this->error('El pedido debe tener items', 400);
        }

        $companyId = $user['company_id'];
        $branchId = $user['default_branch_id'] ?? null;
        $userId = $user['id'];

        $subtotal = 0;
        $items = [];
        foreach ($data['items'] as $item) {
            $product = $this->db->fetch("SELECT id, name FROM products WHERE id = ? AND company_id = ?", [(int)$item['product_id'], $companyId]);
            if (!$product) $this->error('Producto no encontrado', 404);
            $unitPrice = (float)$item['unit_price'];
            $quantity = (float)$item['quantity'];
            $subtotal += $unitPrice * $quantity;
            $items[] = [
                'product_id' => $product['id'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $unitPrice * $quantity,
                'notes' => $item['notes'] ?? null
            ];
        }

        $igv = $subtotal * 0.18;
        $total = $subtotal + $igv;

        $this->db->beginTransaction();
        try {
            $orderId = $this->db->insert(
                "INSERT INTO orders (company_id, branch_id, customer_id, user_id, order_type, table_number, notes, subtotal, igv, total, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $companyId,
                    $branchId,
                    $data['customer_id'] ?? null,
                    $userId,
                    $data['order_type'] ?? 'dine_in',
                    $data['table_number'] ?? null,
                    $data['notes'] ?? null,
                    $subtotal,
                    $igv,
                    $total,
                    'pending',
                    $userId
                ]
            );

            foreach ($items as $item) {
                $this->db->insert(
                    "INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal, notes)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$orderId, $item['product_id'], $item['quantity'], $item['unit_price'], $item['subtotal'], $item['notes']]
                );
            }

            $this->db->commit();
            $this->success(['id' => $orderId], 'Pedido creado exitosamente', 201);
        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al crear pedido: ' . $e->getMessage(), 500);
        }
    }

    public function update($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id;

        $data = $this->input();
        $order = $this->db->fetch("SELECT * FROM orders WHERE id = ? AND company_id = ?", [$id, $user['company_id']]);
        if (!$order) $this->error('Pedido no encontrado', 404);
        if ($order['status'] === 'delivered') {
            $this->error('No se puede editar un pedido ya entregado', 400);
        }

        $this->db->beginTransaction();
        try {
            $updateData = [];
            if (isset($data['customer_id'])) $updateData['customer_id'] = $data['customer_id'];
            if (isset($data['table_number'])) $updateData['table_number'] = $data['table_number'];
            if (isset($data['notes'])) $updateData['notes'] = $data['notes'];
            if (!empty($updateData)) {
                $this->db->update(
                    "UPDATE orders SET customer_id = ?, table_number = ?, notes = ? WHERE id = ?",
                    [$updateData['customer_id'] ?? $order['customer_id'], 
                     $updateData['table_number'] ?? $order['table_number'], 
                     $updateData['notes'] ?? $order['notes'], 
                     $id]
                );
            }

            if (isset($data['items']) && is_array($data['items'])) {
                $this->db->delete("DELETE FROM order_items WHERE order_id = ?", [$id]);
                $subtotal = 0;
                $items = [];
                foreach ($data['items'] as $item) {
                    $product = $this->db->fetch("SELECT id FROM products WHERE id = ? AND company_id = ?", [(int)$item['product_id'], $user['company_id']]);
                    if (!$product) throw new \Exception('Producto no encontrado');
                    $unitPrice = (float)$item['unit_price'];
                    $quantity = (float)$item['quantity'];
                    // 🛡️ CORRECCIÓN: Aplicar el factor de conversión si existe
                    $conversionFactor = (float)($item['conversion_factor'] ?? 1);
                    $subtotal += $unitPrice * $quantity;
                    $items[] = [
                        'product_id' => $product['id'],
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'subtotal' => $unitPrice * $quantity,
                        'conversion_factor' => $conversionFactor,
                        'notes' => null
                    ];
                }
                $igv = $subtotal * 0.18;
                $total = $subtotal + $igv;

                $this->db->update(
                    "UPDATE orders SET subtotal = ?, igv = ?, total = ? WHERE id = ?",
                    [$subtotal, $igv, $total, $id]
                );

                foreach ($items as $item) {
                    $this->db->insert(
                        "INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal, notes)
                         VALUES (?, ?, ?, ?, ?, ?)",
                        [$id, $item['product_id'], $item['quantity'], $item['unit_price'], $item['subtotal'], $item['notes']]
                    );
                }
            }

            $this->db->commit();
            $this->success(null, 'Pedido actualizado correctamente');
        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al actualizar pedido: ' . $e->getMessage(), 500);
        }
    }

    public function updateStatus($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id;

        $data = $this->input();
        $order = $this->db->fetch("SELECT * FROM orders WHERE id = ? AND company_id = ?", [$id, $user['company_id']]);
        if (!$order) $this->error('Pedido no encontrado', 404);

        $allowedStatuses = ['pending', 'preparing', 'ready', 'delivered'];
        $newStatus = $data['status'] ?? null;
        if (!in_array($newStatus, $allowedStatuses)) $this->error('Estado no válido', 400);

        $this->db->beginTransaction();
        try {
            if ($newStatus === 'delivered' && $order['status'] !== 'delivered') {
                $items = $this->db->fetchAll("SELECT * FROM order_items WHERE order_id = ?", [$id]);
                $warehouseId = $user['default_warehouse_id'];
                if (!$warehouseId) {
                    $this->error('El usuario no tiene un almacén por defecto para descontar stock', 400);
                }

                foreach ($items as $item) {
                    $currentStock = $this->productModel->getStock($item['product_id'], $warehouseId);
                    $newStockOfficial = $currentStock['stock_official'] - $item['quantity'];
                    $newStockInternal = $currentStock['stock_internal'] - $item['quantity'];
                    
                    $this->inventoryService->adjust(
                        $user['company_id'],
                        (int)$warehouseId,
                        (int)$item['product_id'],
                        $newStockOfficial,
                        $newStockInternal,
                        (int)$user['id'],
                        'delivery_order',
                        'Descuento por entrega de pedido #' . $id,
                        true
                    );
                }
            }

            $this->db->update("UPDATE orders SET status = ? WHERE id = ?", [$newStatus, $id]);
            $this->db->commit();
            $this->success(null, 'Estado actualizado a ' . $newStatus);
        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al actualizar estado: ' . $e->getMessage(), 500);
        }
    }

    public function processToSale($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id;

        $data = $this->input();

        if (empty($data['payments']) || !is_array($data['payments'])) {
            $this->error('Se requieren los pagos para procesar la venta', 422);
        }
        if (empty($data['document_type']) || empty($data['series'])) {
            $this->error('Tipo de documento y serie son obligatorios', 422);
        }

        $order = $this->db->fetch("SELECT * FROM orders WHERE id = ? AND company_id = ?", [$id, $user['company_id']]);
        if (!$order) $this->error('Pedido no encontrado', 404);
        if ($order['status'] !== 'ready' && $order['status'] !== 'delivered') {
            $this->error('Solo se pueden facturar pedidos en estado "Listos" o "Entregados"', 400);
        }

        $items = $this->db->fetchAll(
            "SELECT oi.*, p.base_unit_id, p.name as product_name
             FROM order_items oi
             INNER JOIN products p ON oi.product_id = p.id
             WHERE oi.order_id = ?",
            [$id]
        );

        if (empty($items)) {
            $this->error('El pedido no tiene items para facturar', 400);
        }

        $taxMode = $data['tax_mode'] ?? 'exempt';
        $igvPercentage = 18.00;

        $this->db->beginTransaction();

        try {
            $number = (int)$this->db->insert(
                "INSERT INTO sales (company_id, branch_id, cash_session_id, customer_id, user_id, sale_type, document_type, series, number, total_tax, total_amount, payment_condition, tax_mode, igv_percentage, status, return_status, is_voided)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $user['company_id'],
                    $user['default_branch_id'] ?? null,
                    null,
                    $data['customer_id'] ?? $order['customer_id'],
                    $user['id'],
                    'direct',
                    $data['document_type'],
                    $data['series'],
                    $this->getNextSaleNumber($user['company_id'], $data['document_type'], $data['series']),
                    $order['igv'],
                    $order['total'],
                    $data['payment_condition'] ?? 'cash',
                    $taxMode,
                    $igvPercentage,
                    'completed',
                    'not_returned',
                    0
                ]
            );

            $totalSubtotal = $order['subtotal'];
            $totalIgv = $order['igv'];
            $warehouseId = $user['default_warehouse_id'];
            $isElectronic = in_array($data['document_type'], ['factura', 'boleta', 'nota_credito', 'nota_debito']);

            foreach ($items as $item) {
                $unitId = $item['unit_id'] ?? $item['base_unit_id'];
                $itemSubtotal = $item['subtotal'];
                $itemIgv = ($totalSubtotal > 0) ? ($totalIgv * ($itemSubtotal / $totalSubtotal)) : 0;

                $this->db->insert(
                    "INSERT INTO sale_details (sale_id, product_id, unit_id, transaction_unit_id, transaction_quantity, conversion_factor_used, warehouse_id, stock_type, quantity, unit_price, subtotal, igv_amount, total)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $number,
                        $item['product_id'],
                        $unitId,
                        $unitId,
                        $item['quantity'],
                        1,
                        $warehouseId,
                        'official',
                        $item['quantity'],
                        $item['unit_price'],
                        $itemSubtotal,
                        $itemIgv,
                        $itemSubtotal + $itemIgv
                    ]
                );

                $this->productModel->updateStock(
                    $item['product_id'],
                    $warehouseId,
                    $isElectronic ? -(float)$item['quantity'] : 0,
                    -(float)$item['quantity']
                );
            }

            foreach ($data['payments'] as $payment) {
                $this->db->insert(
                    "INSERT INTO sale_payments (sale_id, cash_session_id, payment_method, amount, reference_number)
                     VALUES (?, ?, ?, ?, ?)",
                    [$number, null, $payment['payment_method'], $payment['amount'], $payment['reference_number'] ?? null]
                );
            }

            $this->db->update("UPDATE orders SET status = 'completed' WHERE id = ?", [$id]);

            $this->db->commit();

            $this->success(['sale_id' => $number], 'Pedido facturado y cobrado exitosamente');

        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al procesar el pago del pedido: ' . $e->getMessage(), 500);
        }
    }

    public function destroy($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id;

        $order = $this->db->fetch("SELECT * FROM orders WHERE id = ? AND company_id = ?", [$id, $user['company_id']]);
        if (!$order) $this->error('Pedido no encontrado', 404);

        $this->db->beginTransaction();
        try {
            $this->db->delete("DELETE FROM order_items WHERE order_id = ?", [$id]);
            $this->db->delete("DELETE FROM orders WHERE id = ?", [$id]);
            $this->db->commit();
            $this->success(null, 'Pedido anulado/eliminado');
        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al anular pedido: ' . $e->getMessage(), 500);
        }
    }

    private function getNextSaleNumber(int $companyId, string $documentType, string $series): int
    {
        $result = $this->db->fetch(
            "SELECT MAX(number) as max_num FROM sales
             WHERE company_id = ? AND document_type = ? AND series = ?",
            [$companyId, $documentType, $series]
        );
        return ((int)($result['max_num'] ?? 0)) + 1;
    }
}