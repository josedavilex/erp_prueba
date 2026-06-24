<?php
/**
 * Controller: Dashboard
 * ======================
 * Dashboard principal con KPIs y datos reales de la empresa, sucursal y almacén.
 */

namespace App\Controllers\Dashboard;

use App\Core\Controller;

class DashboardController extends Controller
{
    /**
     * Dashboard principal
     */
    public function index(): void
    {
        $user = $this->auth();
        
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $companyId = (int)$user['company_id'];
        $branchId = $user['default_branch_id'] ?? null;
        $warehouseId = $user['default_warehouse_id'] ?? null;
        $roleId = $user['role_id'] ?? null;

        // Obtener nombres reales desde la base de datos
        $company = $this->db->fetch("SELECT business_name, trade_name FROM companies WHERE id = ?", [$companyId]);
        $branch = $branchId ? $this->db->fetch("SELECT name FROM branches WHERE id = ?", [$branchId]) : null;
        $warehouse = $warehouseId ? $this->db->fetch("SELECT name FROM warehouses WHERE id = ?", [$warehouseId]) : null;
        $role = $roleId ? $this->db->fetch("SELECT name FROM roles WHERE id = ?", [$roleId]) : null;

        // KPIs
        $stats = [
            'ventas_hoy' => $this->getVentasHoy($companyId),
            'ventas_mes' => $this->getVentasMes($companyId),
            'productos_stock_bajo' => $this->getStockBajo($companyId, $warehouseId),
            'creditos_morosos' => $this->getCreditosMorosos($companyId),
            'total_clientes' => $this->getTotalClientes($companyId),
            'total_productos' => $this->getTotalProductos($companyId),
            // Datos del sistema (Reales)
            'empresa' => $company['business_name'] ?? 'Empresa #' . $companyId,
            'sucursal' => $branch['name'] ?? 'Sucursal #' . ($branchId ?? 0),
            'almacen' => $warehouse['name'] ?? 'Almacén #' . ($warehouseId ?? 0),
            'rol' => $role['name'] ?? 'Rol #' . ($roleId ?? 0)
        ];

        $this->success([
            'stats' => $stats,
            'user' => $user
        ], 'Dashboard cargado correctamente');
    }

    /**
     * Obtener estadísticas detalladas
     */
    public function getStats(): void
    {
        $user = $this->auth();
        
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $companyId = $user['company_id'];
        $warehouseId = $user['default_warehouse_id'] ?? null;

        $stats = [
            'ventas' => [
                'hoy' => $this->getVentasHoy($companyId),
                'mes' => $this->getVentasMes($companyId),
                'anio' => $this->getVentasAnio($companyId)
            ],
            'inventario' => [
                'valor_total' => $this->getValorInventario($companyId, $warehouseId),
                'stock_bajo' => $this->getStockBajo($companyId, $warehouseId)
            ],
            'clientes' => [
                'total' => $this->getTotalClientes($companyId),
                'con_credito' => $this->getClientesConCredito($companyId)
            ],
            'caja' => [
                'sesiones_abiertas' => $this->getCajasAbiertas($companyId)
            ]
        ];

        $this->success($stats, 'Estadísticas obtenidas');
    }

    private function getVentasHoy(int $companyId): float
    {
        $result = $this->db->fetch(
            "SELECT COALESCE(SUM(total_amount), 0) as total 
             FROM sales 
             WHERE company_id = ? AND DATE(created_at) = CURDATE() AND status = 'completed'",
            [$companyId]
        );
        return (float) ($result['total'] ?? 0);
    }

    private function getVentasMes(int $companyId): float
    {
        $result = $this->db->fetch(
            "SELECT COALESCE(SUM(total_amount), 0) as total 
             FROM sales 
             WHERE company_id = ? AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE()) AND status = 'completed'",
            [$companyId]
        );
        return (float) ($result['total'] ?? 0);
    }

    private function getVentasAnio(int $companyId): float
    {
        $result = $this->db->fetch(
            "SELECT COALESCE(SUM(total_amount), 0) as total 
             FROM sales 
             WHERE company_id = ? AND YEAR(created_at) = YEAR(CURDATE()) AND status = 'completed'",
            [$companyId]
        );
        return (float) ($result['total'] ?? 0);
    }

    private function getStockBajo(int $companyId, ?int $warehouseId): int
    {
        if (!$warehouseId) return 0;

        $result = $this->db->fetch(
            "SELECT COUNT(DISTINCT p.id) as total 
             FROM products p
             INNER JOIN product_stock ps ON p.id = ps.product_id
             WHERE p.company_id = ? 
             AND ps.warehouse_id = ?
             AND (ps.stock_official < 10 OR ps.stock_internal < 10)
             AND p.deleted_at IS NULL",
            [$companyId, $warehouseId]
        );
        return (int) ($result['total'] ?? 0);
    }

    private function getCreditosMorosos(int $companyId): int
    {
        $result = $this->db->fetch(
            "SELECT COUNT(*) as total 
             FROM accounts_receivable ar
             INNER JOIN sales s ON ar.sale_id = s.id
             WHERE s.company_id = ? 
             AND ar.status = 'pending' 
             AND ar.due_date < CURDATE()",
            [$companyId]
        );
        return (int) ($result['total'] ?? 0);
    }

    private function getValorInventario(int $companyId, ?int $warehouseId): float
    {
        if (!$warehouseId) return 0.0;

        $result = $this->db->fetch(
            "SELECT COALESCE(SUM(ps.stock_official * COALESCE(pp.purchase_price, 0)), 0) as total 
             FROM product_stock ps
             INNER JOIN products p ON ps.product_id = p.id
             LEFT JOIN product_prices pp ON p.id = pp.product_id
             WHERE p.company_id = ? AND ps.warehouse_id = ? AND p.deleted_at IS NULL",
            [$companyId, $warehouseId]
        );
        return (float) ($result['total'] ?? 0);
    }

    private function getTotalClientes(int $companyId): int
    {
        $result = $this->db->fetch(
            "SELECT COUNT(*) as total 
             FROM people 
             WHERE company_id = ? AND type IN ('customer', 'both') AND status = 'active'",
            [$companyId]
        );
        return (int) ($result['total'] ?? 0);
    }

    private function getTotalProductos(int $companyId): int
    {
        $result = $this->db->fetch(
            "SELECT COUNT(*) as total 
             FROM products 
             WHERE company_id = ? AND deleted_at IS NULL",
            [$companyId]
        );
        return (int) ($result['total'] ?? 0);
    }

    private function getClientesConCredito(int $companyId): int
    {
        $result = $this->db->fetch(
            "SELECT COUNT(DISTINCT customer_id) as total 
             FROM accounts_receivable ar
             INNER JOIN sales s ON ar.sale_id = s.id
             WHERE s.company_id = ? AND ar.status = 'pending'",
            [$companyId]
        );
        return (int) ($result['total'] ?? 0);
    }

    private function getCajasAbiertas(int $companyId): int
    {
        $result = $this->db->fetch(
            "SELECT COUNT(*) as total 
             FROM cash_sessions cs
             INNER JOIN cash_registers cr ON cs.cash_register_id = cr.id
             INNER JOIN branches b ON cr.branch_id = b.id
             WHERE b.company_id = ? AND cs.status = 'open'",
            [$companyId]
        );
        return (int) ($result['total'] ?? 0);
    }
}