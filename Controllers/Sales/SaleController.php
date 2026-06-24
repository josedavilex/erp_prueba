<?php
declare(strict_types=1);

/**
 * Controller: Sale
 * =================
 * Gestión de ventas con soporte completo de IGV
 */

namespace App\Controllers\Sales;

use App\Core\Controller;
use App\Models\Sale;
use App\Models\Product;
use App\Models\CompanySetting;

class SaleController extends Controller
{
    private Sale $saleModel;
    private Product $productModel;
    private CompanySetting $settingModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->saleModel = new Sale($this->db);
        $this->productModel = new Product($this->db);
        $this->settingModel = new CompanySetting($this->db);
    }

    public function index(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $sales = $this->saleModel->getByCompany($user['company_id']);
        $this->success($sales, 'Ventas listadas correctamente');
    }

    public function show($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id; 
        $sale = $this->findWithDetails($id);
        if (!$sale || $sale['company_id'] != $user['company_id']) {
            $this->error('Venta no encontrada', 404);
        }
        $this->success($sale, 'Venta encontrada');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();

        if (empty($data['items']) || !is_array($data['items'])) {
            $this->error('Se requieren items de venta', 422);
        }
        
        if (empty($data['branch_id']) || (int)$data['branch_id'] === 0) {
            if ($user['default_branch_id'] && (int)$user['default_branch_id'] > 0) {
                $data['branch_id'] = (int)$user['default_branch_id'];
            } else {
                $this->error('Sucursal es obligatoria (No se encontró una sucursal por defecto para el usuario)', 422);
            }
        }
        if (empty($data['customer_id']) || (int)$data['customer_id'] === 0) {
            $this->error('Cliente es obligatorio', 422);
        }

        if (empty($data['document_type']) || empty($data['series'])) {
            $this->error('Tipo de documento y serie son obligatorios', 422);
        }

        $validTaxModes = ['included', 'added', 'exempt'];
        $taxMode = $data['tax_mode'] ?? 'included';
        if (!in_array($taxMode, $validTaxModes)) {
            $this->error('tax_mode debe ser: included, added o exempt', 422);
        }

        $igvPercentage = isset($data['igv_percentage']) 
            ? (float)$data['igv_percentage'] 
            : $this->settingModel->getIgvPercentage((int)$user['company_id']);
        if ($igvPercentage < 0 || $igvPercentage > 100) {
            $this->error('Porcentaje de IGV inválido', 422);
        }

        $this->db->beginTransaction();

        try {
            $number = $this->saleModel->generateDocumentNumber(
                (int)$user['company_id'],
                $data['document_type'],
                $data['series']
            );

            $totals = $this->calculateTotals($data['items'], $taxMode, $igvPercentage);
            $totalSubtotal = $totals['subtotal'];
            $totalTax = $totals['tax'];
            $totalAmount = $totals['total'];

            $isElectronic = in_array($data['document_type'], ['factura', 'boleta', 'nota_credito', 'nota_debito']);

            $saleId = $this->db->insert(
                "INSERT INTO sales (
                    company_id, branch_id, cash_session_id, customer_id, user_id,
                    sale_type, document_type, series, number, 
                    total_tax, total_amount, 
                    payment_condition, tax_mode, igv_percentage,
                    status, return_status, is_voided
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $user['company_id'],
                    (int)$data['branch_id'],
                    isset($data['cash_session_id']) ? (int)$data['cash_session_id'] : null,
                    (int)$data['customer_id'],
                    (int)$user['id'],
                    $data['sale_type'] ?? 'direct',
                    $data['document_type'],
                    $data['series'],
                    $number,
                    $totalTax,
                    $totalAmount,
                    $data['payment_condition'] ?? 'cash',
                    $taxMode,
                    $igvPercentage,
                    'completed',
                    'not_returned',
                    0
                ]
            );

            $warehouseId = (int) $user['default_warehouse_id'];
            if ($warehouseId === 0) {
                throw new \Exception("El usuario no tiene un almacén por defecto configurado.");
            }

            foreach ($data['items'] as $item) {
                $this->processSaleItem($item, $saleId, $taxMode, $igvPercentage, $isElectronic, $user, $data['series'], $number, $warehouseId);
            }

            $this->processPayments($saleId, $data['payments'] ?? [], $data['cash_session_id'] ?? null);

            if (($data['payment_condition'] ?? 'cash') === 'credit') {
                $this->db->insert(
                    "INSERT INTO accounts_receivable
                    (sale_id, customer_id, total_debt, paid_amount, due_date,
                     moratory_rate, status)
                    VALUES (?, ?, ?, 0, ?, ?, 'pending')",
                    [
                        $saleId,
                        (int)$data['customer_id'],
                        $totalAmount,
                        $data['due_date'] ?? date('Y-m-d', strtotime('+30 days')),
                        (float)($data['moratory_rate'] ?? 0)
                    ]
                );
            }

            $this->db->commit();

            $sale = $this->findWithDetails((int)$saleId);
            
            $this->success([
                'sale' => $sale,
                'summary' => [
                    'tax_mode' => $taxMode,
                    'igv_percentage' => $igvPercentage,
                    'subtotal' => $totalSubtotal,
                    'total_tax' => $totalTax,
                    'total_amount' => $totalAmount,
                    'items_count' => count($data['items'])
                ]
            ], 'Venta registrada exitosamente', 201);

        } catch (\Throwable $e) {
            $this->db->rollback();
            log_error('Error al registrar venta: ' . $e->getMessage());
            $this->error('Error al registrar venta: ' . $e->getMessage(), 500);
        }
    }

    public function void($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id; 

        $sale = $this->db->fetch("SELECT * FROM sales WHERE id = ?", [$id]);
        if (!$sale) $this->error('Venta no encontrada', 404);
        if ($sale['company_id'] != $user['company_id']) $this->error('Venta no pertenece a tu empresa', 403);
        if ($sale['status'] !== 'completed') $this->error('Solo se pueden anular ventas completadas', 400);

        $saleDetails = $this->db->fetchAll("SELECT * FROM sale_details WHERE sale_id = ?", [$id]);
        $sale['details'] = $saleDetails;
        $this->db->beginTransaction();

        try {
            $isElectronic = in_array($sale['document_type'], ['factura', 'boleta', 'nota_credito', 'nota_debito']);

            foreach ($sale['details'] as $detail) {
                $quantityBase = (float)$detail['quantity'];
                $conversionFactor = (float)($detail['conversion_factor_used'] ?? 1);
                if ($conversionFactor > 0 && $conversionFactor !== 1.0) {
                    $quantityBase = $quantityBase * $conversionFactor;
                }

                $stockOfficial = $isElectronic ? $quantityBase : 0.0;
                $stockInternal = $quantityBase;

                $this->productModel->updateStock(
                    (int)$detail['product_id'],
                    (int)$detail['warehouse_id'],
                    $stockOfficial,
                    $stockInternal
                );

                if ($isElectronic) {
                    $this->db->insert(
                        "INSERT INTO inventory_movements
                        (company_id, warehouse_id, product_id, user_id,
                         movement_type, stock_type, reason, quantity,
                         reference_document, observations)
                        VALUES (?, ?, ?, ?, 'in', 'official', 'return', ?, ?, ?)",
                        [
                            $user['company_id'],
                            (int)$detail['warehouse_id'],
                            (int)$detail['product_id'],
                            (int)$user['id'],
                            $quantityBase,
                            "{$sale['series']}-{$sale['number']}",
                            'Anulación de venta'
                        ]
                    );
                }

                $this->db->insert(
                    "INSERT INTO inventory_movements
                    (company_id, warehouse_id, product_id, user_id,
                     movement_type, stock_type, reason, quantity,
                     reference_document, observations)
                    VALUES (?, ?, ?, ?, 'in', 'internal', 'return', ?, ?, ?)",
                    [
                        $user['company_id'],
                        (int)$detail['warehouse_id'],
                        (int)$detail['product_id'],
                        (int)$user['id'],
                        $quantityBase,
                        "{$sale['series']}-{$sale['number']}",
                        'Anulación de venta'
                    ]
                );
            }

            $this->db->update(
                "UPDATE sales SET status = 'voided', is_voided = 1, voided_at = NOW(), voided_by = ? WHERE id = ?",
                [$user['id'], $id]
            );

            $this->db->commit();
            $this->success(null, 'Venta anulada exitosamente');

        } catch (\Throwable $e) {
            $this->db->rollback();
            log_error('Error al anular venta: ' . $e->getMessage());
            $this->error('Error al anular venta: ' . $e->getMessage(), 500);
        }
    }

    public function findWithDetails($id): ?array
    {
        $id = (int) $id;
        $sale = $this->db->fetch(
            "SELECT s.*, u.name as user_name, p.name as customer_name, p.document_number as customer_document_number, p.address as customer_address
             FROM sales s
             LEFT JOIN users u ON s.user_id = u.id
             LEFT JOIN people p ON s.customer_id = p.id
             WHERE s.id = ?",
            [$id]
        );
        if (!$sale) return null;

        $sale['details'] = $this->db->fetchAll(
            "SELECT sd.*, p.name as product_name, p.sku as product_sku, u.name as unit_name
             FROM sale_details sd
             LEFT JOIN products p ON sd.product_id = p.id
             LEFT JOIN unit_measures u ON sd.unit_id = u.id
             WHERE sd.sale_id = ?",
            [$id]
        );

        $sale['payments'] = $this->db->fetchAll(
            "SELECT * FROM sale_payments WHERE sale_id = ?",
            [$id]
        );

        return $sale;
    }

    private function calculateTotals(array $items, string $taxMode, float $igvPercentage): array
    {
        $subtotal = 0.0; $tax = 0.0; $total = 0.0;
        foreach ($items as $item) {
            $quantity = (float)$item['quantity'];
            $unitPrice = (float)$item['unit_price'];
            $lineTotal = $quantity * $unitPrice;

            switch ($taxMode) {
                case 'included':
                    $lineSubtotal = round($lineTotal / (1 + ($igvPercentage / 100)), 2);
                    $lineTax = round($lineTotal - $lineSubtotal, 2);
                    break;
                case 'added':
                    $lineSubtotal = round($lineTotal, 2);
                    $lineTax = round($lineTotal * ($igvPercentage / 100), 2);
                    $lineTotal = round($lineSubtotal + $lineTax, 2);
                    break;
                case 'exempt':
                    $lineSubtotal = round($lineTotal, 2);
                    $lineTax = 0.0;
                    break;
            }
            $subtotal += $lineSubtotal;
            $tax += $lineTax;
            $total += $lineTotal;
        }
        return ['subtotal' => round($subtotal, 2), 'tax' => round($tax, 2), 'total' => round($total, 2)];
    }

    private function processSaleItem(array $item, $saleId, string $taxMode, float $igvPercentage, bool $isElectronic, array $user, string $series, int $number, int $warehouseId): void
    {
        $saleId = (int) $saleId; 
        $quantity = (float)$item['quantity'];
        $unitPrice = (float)$item['unit_price'];
        $lineTotal = $quantity * $unitPrice;

        switch ($taxMode) {
            case 'included':
                $lineSubtotal = round($lineTotal / (1 + ($igvPercentage / 100)), 2);
                $lineTax = round($lineTotal - $lineSubtotal, 2);
                break;
            case 'added':
                $lineSubtotal = round($lineTotal, 2);
                $lineTax = round($lineTotal * ($igvPercentage / 100), 2);
                $lineTotal = round($lineSubtotal + $lineTax, 2);
                break;
            case 'exempt':
                $lineSubtotal = round($lineTotal, 2);
                $lineTax = 0.0;
                break;
        }

        $unitId = $item['unit_id'] ?? null;
        if (!$unitId) {
            $product = $this->productModel->find((int)$item['product_id']);
            $unitId = $product['base_unit_id'] ?? null;
        }

        $transactionUnitId = $item['transaction_unit_id'] ?? $unitId;
        $transactionQuantity = $item['transaction_quantity'] ?? $item['quantity'];
        $conversionFactor = (float)($item['conversion_factor_used'] ?? 1);

        $this->db->insert(
            "INSERT INTO sale_details
            (sale_id, product_id, unit_id, transaction_unit_id,
             transaction_quantity, conversion_factor_used, warehouse_id,
             stock_type, quantity, unit_price, subtotal, igv_amount, total)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $saleId,
                (int)$item['product_id'],
                (int)$unitId,
                (int)$transactionUnitId,
                (float)$transactionQuantity,
                $conversionFactor,
                $warehouseId,
                'official',
                $quantity,
                $unitPrice,
                $lineSubtotal,
                $lineTax,
                $lineTotal
            ]
        );

        $quantityBase = $quantity * $conversionFactor;
        $stockOfficial = $isElectronic ? -$quantityBase : 0.0;
        $stockInternal = -$quantityBase;

        $this->productModel->updateStock(
            (int)$item['product_id'],
            $warehouseId,
            $stockOfficial,
            $stockInternal
        );

        if ($isElectronic) {
            $this->db->insert(
                "INSERT INTO inventory_movements
                (company_id, warehouse_id, product_id, transaction_unit_id,
                 transaction_quantity, conversion_factor_used, user_id,
                 movement_type, stock_type, reason, quantity,
                 reference_document, observations)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'out', 'official', 'sale', ?, ?, ?)",
                [
                    $user['company_id'],
                    $warehouseId,
                    (int)$item['product_id'],
                    (int)$transactionUnitId,
                    (float)$transactionQuantity,
                    $conversionFactor,
                    (int)$user['id'],
                    $quantityBase,
                    "{$series}-{$number}",
                    "Venta {$series}-{$number} - IGV {$taxMode} {$igvPercentage}%"
                ]
            );
        }

        $this->db->insert(
            "INSERT INTO inventory_movements
            (company_id, warehouse_id, product_id, transaction_unit_id,
             transaction_quantity, conversion_factor_used, user_id,
             movement_type, stock_type, reason, quantity,
             reference_document, observations)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'out', 'internal', 'sale', ?, ?, ?)",
            [
                $user['company_id'],
                $warehouseId,
                (int)$item['product_id'],
                (int)$transactionUnitId,
                (float)$transactionQuantity,
                $conversionFactor,
                (int)$user['id'],
                $quantityBase,
                "{$series}-{$number}",
                "Venta {$series}-{$number} - IGV {$taxMode} {$igvPercentage}%"
            ]
        );
    }

    private function processPayments($saleId, array $payments, ?int $cashSessionId): void
    {
        if (empty($payments)) return;
        $saleId = (int) $saleId; 
        
        foreach ($payments as $payment) {
            if (!isset($payment['payment_method']) || !isset($payment['amount'])) continue;
            $this->db->insert(
                "INSERT INTO sale_payments
                (sale_id, cash_session_id, payment_method, amount,
                 reference_number, proof_image_path)
                VALUES (?, ?, ?, ?, ?, ?)",
                [
                    $saleId,
                    $cashSessionId,
                    $payment['payment_method'],
                    (float)$payment['amount'],
                    $payment['reference_number'] ?? null,
                    $payment['proof_image_path'] ?? null
                ]
            );
        }
    }
}