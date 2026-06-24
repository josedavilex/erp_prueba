<?php
/**
 * Controller: Report
 * ===================
 * Generación de reportes con desglose por método de pago
 */

namespace App\Controllers\Reports;

use App\Core\Controller;

class ReportController extends Controller
{
    /**
     * Reporte de ventas con filtros avanzados y desglose por método de pago
     */
    public function sales(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $startDate = $this->input('start_date') ?? date('Y-m-01');
        $endDate = $this->input('end_date') ?? date('Y-m-d');
        $documentType = $this->input('document_type');
        $productId = $this->input('product_id');
        $branchId = $this->input('branch_id');
        $warehouseId = $this->input('warehouse_id');
        $targetCompanyId = $this->input('company_id');

        $companyId = $targetCompanyId ?? $user['company_id'];

        // 1. Consulta principal de ventas
        $sql = "SELECT s.*, 
                       p.name as customer_name,
                       u.name as user_name,
                       b.name as branch_name
                FROM sales s
                INNER JOIN people p ON s.customer_id = p.id
                INNER JOIN users u ON s.user_id = u.id
                INNER JOIN branches b ON s.branch_id = b.id
                WHERE s.company_id = ?
                AND DATE(s.created_at) BETWEEN ? AND ?";

        $params = [$companyId, $startDate, $endDate];

        if ($documentType) {
            $sql .= " AND s.document_type = ?";
            $params[] = $documentType;
        }
        if ($branchId) {
            $sql .= " AND s.branch_id = ?";
            $params[] = $branchId;
        }
        if ($productId) {
            $sql .= " AND EXISTS (SELECT 1 FROM sale_details sd WHERE sd.sale_id = s.id AND sd.product_id = ?)";
            $params[] = $productId;
        }
        if ($warehouseId) {
            $sql .= " AND EXISTS (SELECT 1 FROM sale_details sd WHERE sd.sale_id = s.id AND sd.warehouse_id = ?)";
            $params[] = $warehouseId;
        }

        $sql .= " ORDER BY s.created_at DESC";
        $sales = $this->db->fetchAll($sql, $params);

        // 2. Resumen general
        $totalAmount = array_sum(array_column($sales, 'total_amount'));
        $totalTax = array_sum(array_column($sales, 'total_tax'));

        // 3. 🛡️ NUEVO: Desglose por método de pago
        $sqlPayments = "
            SELECT sp.payment_method, COALESCE(SUM(sp.amount), 0) as total_paid
            FROM sales s
            INNER JOIN sale_payments sp ON s.id = sp.sale_id
            WHERE s.company_id = ?
            AND DATE(s.created_at) BETWEEN ? AND ?
        ";
        $paramsPayments = [$companyId, $startDate, $endDate];

        if ($documentType) {
            $sqlPayments .= " AND s.document_type = ?";
            $paramsPayments[] = $documentType;
        }
        if ($branchId) {
            $sqlPayments .= " AND s.branch_id = ?";
            $paramsPayments[] = $branchId;
        }

        $sqlPayments .= " GROUP BY sp.payment_method";
        $paymentsBreakdown = $this->db->fetchAll($sqlPayments, $paramsPayments);
        
        // Asegurar que todos los métodos aparezcan, incluso si están en 0
        $defaultMethods = ['cash' => 0, 'card' => 0, 'transfer' => 0, 'yape' => 0, 'plin' => 0];
        foreach ($paymentsBreakdown as $row) {
            $defaultMethods[$row['payment_method']] = (float) $row['total_paid'];
        }
        $methodsLabels = [
            'cash' => 'Efectivo',
            'card' => 'Tarjeta',
            'transfer' => 'Transferencia',
            'yape' => 'Yape',
            'plin' => 'Plin'
        ];

        $this->success([
            'sales' => $sales,
            'summary' => [
                'total_sales' => count($sales),
                'total_amount' => $totalAmount,
                'total_tax' => $totalTax,
                'start_date' => $startDate,
                'end_date' => $endDate
            ],
            'payments_breakdown' => [
                'raw' => $defaultMethods,
                'labels' => $methodsLabels
            ]
        ], 'Reporte de ventas con desglose de pagos');
    }

    public function inventory(): void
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
            "SELECT p.id, p.name, p.sku, p.barcode,
                    um.name as unit_name,
                    ps.stock_official,
                    ps.stock_internal,
                    COALESCE(pp.purchase_price, 0) as purchase_price,
                    COALESCE(pp.retail_price, 0) as retail_price,
                    (ps.stock_official * COALESCE(pp.purchase_price, 0)) as fiscal_value,
                    (ps.stock_internal * COALESCE(pp.purchase_price, 0)) as internal_value
             FROM products p
             INNER JOIN product_stock ps ON p.id = ps.product_id
             INNER JOIN unit_measures um ON p.base_unit_id = um.id
             LEFT JOIN product_prices pp ON p.id = pp.product_id
             WHERE p.company_id = ? AND ps.warehouse_id = ? AND p.deleted_at IS NULL
             ORDER BY p.name ASC",
            [$user['company_id'], $warehouseId]
        );

        $totalFiscalValue = array_sum(array_column($inventory, 'fiscal_value'));
        $totalInternalValue = array_sum(array_column($inventory, 'internal_value'));

        $this->success([
            'inventory' => $inventory,
            'summary' => [
                'total_products' => count($inventory),
                'total_fiscal_value' => $totalFiscalValue,
                'total_internal_value' => $totalInternalValue
            ]
        ], 'Reporte de inventario');
    }

    public function cash(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $startDate = $this->input('start_date') ?? date('Y-m-d');
        $endDate = $this->input('end_date') ?? date('Y-m-d');

        $sessions = $this->db->fetchAll(
            "SELECT cs.*, 
                    cr.name as register_name,
                    u.name as user_name,
                    b.name as branch_name
             FROM cash_sessions cs
             INNER JOIN cash_registers cr ON cs.cash_register_id = cr.id
             INNER JOIN branches b ON cr.branch_id = b.id
             INNER JOIN users u ON cs.user_id = u.id
             WHERE b.company_id = ?
             AND DATE(cs.opened_at) BETWEEN ? AND ?
             ORDER BY cs.opened_at DESC",
            [$user['company_id'], $startDate, $endDate]
        );

        $totalOpening = array_sum(array_column($sessions, 'opening_amount'));
        $totalClosing = array_sum(array_column($sessions, 'closing_amount'));
        $totalDifference = array_sum(array_column($sessions, 'difference'));

        $this->success([
            'sessions' => $sessions,
            'summary' => [
                'total_sessions' => count($sessions),
                'total_opening' => $totalOpening,
                'total_closing' => $totalClosing,
                'total_difference' => $totalDifference
            ]
        ], 'Reporte de caja');
    }

    public function credits(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $credits = $this->db->fetchAll(
            "SELECT ar.*, 
                    p.name as customer_name,
                    s.series,
                    s.number,
                    (ar.total_debt - ar.paid_amount) as pending_amount,
                    CASE 
                        WHEN ar.due_date < CURDATE() AND ar.status = 'pending' THEN DATEDIFF(CURDATE(), ar.due_date)
                        ELSE 0
                    END as days_overdue
             FROM accounts_receivable ar
             INNER JOIN people p ON ar.customer_id = p.id
             INNER JOIN sales s ON ar.sale_id = s.id
             WHERE p.company_id = ?
             ORDER BY ar.due_date ASC",
            [$user['company_id']]
        );

        $totalPending = array_sum(array_column($credits, 'pending_amount'));
        $overdue = array_filter($credits, fn($c) => $c['days_overdue'] > 0);

        $this->success([
            'credits' => $credits,
            'summary' => [
                'total_credits' => count($credits),
                'total_pending' => $totalPending,
                'overdue_count' => count($overdue)
            ]
        ], 'Reporte de créditos');
    }
}