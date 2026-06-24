<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Application;
use App\Core\Database;

class SaleService
{
    private readonly Database $db;
    private readonly InventoryService $inventoryService;

    public function __construct(Application $app)
    {
        $this->db = $app->make('db');
        $this->inventoryService = new InventoryService($app);
    }

    public function processSale(array $saleData, array $items): int
    {
        $this->db->beginTransaction();

        try {
            $saleId = (int) $this->db->insert(
                "INSERT INTO sales (company_id, branch_id, cash_session_id, customer_id, user_id, sale_type, document_type, series, number, total_tax, total_amount, payment_condition, status) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed')",
                [
                    $saleData['company_id'],
                    $saleData['branch_id'],
                    $saleData['cash_session_id'] ?? null,
                    $saleData['customer_id'],
                    $saleData['user_id'],
                    $saleData['sale_type'] ?? 'direct',
                    $saleData['document_type'],
                    $saleData['series'],
                    $saleData['number'],
                    $saleData['total_tax'],
                    $saleData['total_amount'],
                    $saleData['payment_condition']
                ]
            );

            $isElectronic = in_array($saleData['document_type'], ['factura', 'boleta']);

            foreach ($items as $item) {
                $qtyBase = $this->inventoryService->convertToBase(
                    $item['quantity'],
                    $item['conversion_factor_used'] ?? 1
                );

                $this->db->insert(
                    "INSERT INTO sale_details (sale_id, product_id, unit_id, transaction_unit_id, transaction_quantity, conversion_factor_used, warehouse_id, stock_type, quantity, unit_price, subtotal) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $saleId,
                        $item['product_id'],
                        $item['unit_id'] ?? null,
                        $item['transaction_unit_id'] ?? null,
                        $item['transaction_quantity'] ?? null,
                        $item['conversion_factor_used'] ?? 1,
                        $item['warehouse_id'],
                        'official',
                        $item['quantity'],
                        $item['unit_price'],
                        $item['subtotal'] ?? ($item['quantity'] * $item['unit_price'])
                    ]
                );

                $officialChange = $isElectronic ? -$qtyBase : 0;
                $internalChange = -$qtyBase;

                $this->inventoryService->updateStock(
                    $item['product_id'],
                    $item['warehouse_id'],
                    $officialChange,
                    $internalChange
                );

                $this->inventoryService->recordMovement([
                    'company_id' => $saleData['company_id'],
                    'warehouse_id' => $item['warehouse_id'],
                    'product_id' => $item['product_id'],
                    'transaction_unit_id' => $item['transaction_unit_id'] ?? null,
                    'transaction_quantity' => $item['transaction_quantity'] ?? null,
                    'conversion_factor_used' => $item['conversion_factor_used'] ?? 1,
                    'user_id' => $saleData['user_id'],
                    'movement_type' => 'out',
                    'stock_type' => $isElectronic ? 'official' : 'internal',
                    'reason' => 'sale',
                    'quantity' => abs($qtyBase),
                    'reference_document' => "{$saleData['series']}-{$saleData['number']}",
                    'observations' => 'Venta registrada'
                ]);

                if ($isElectronic) {
                    $this->inventoryService->recordMovement([
                        'company_id' => $saleData['company_id'],
                        'warehouse_id' => $item['warehouse_id'],
                        'product_id' => $item['product_id'],
                        'transaction_unit_id' => $item['transaction_unit_id'] ?? null,
                        'transaction_quantity' => $item['transaction_quantity'] ?? null,
                        'conversion_factor_used' => $item['conversion_factor_used'] ?? 1,
                        'user_id' => $saleData['user_id'],
                        'movement_type' => 'out',
                        'stock_type' => 'internal',
                        'reason' => 'sale',
                        'quantity' => abs($qtyBase),
                        'reference_document' => "{$saleData['series']}-{$saleData['number']}",
                        'observations' => 'Venta registrada'
                    ]);
                }
            }

            if (!empty($saleData['payments'])) {
                foreach ($saleData['payments'] as $payment) {
                    $this->db->insert(
                        "INSERT INTO sale_payments (sale_id, cash_session_id, payment_method, amount, reference_number) VALUES (?, ?, ?, ?, ?)",
                        [
                            $saleId,
                            $saleData['cash_session_id'] ?? null,
                            $payment['payment_method'],
                            $payment['amount'],
                            $payment['reference_number'] ?? ''
                        ]
                    );
                }
            }

            $this->db->commit();
            return $saleId;

        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
}