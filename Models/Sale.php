<?php
declare(strict_types=1);

/**
 * Modelo: Sale
 * ==============
 * Gestión de ventas
 * 
 * Tabla: sales
 * Columnas según DER: id, company_id, branch_id, cash_session_id, customer_id, user_id,
 * sale_type, document_type, series, number, total_tax, total_amount, payment_condition,
 * tax_mode, igv_percentage, status, original_sale_id, credit_reason, return_status,
 * is_voided, voided_at, voided_by, created_at, updated_at
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class Sale extends Model
{
    protected string $table = 'sales';
    protected array $fillable = [
        'company_id',
        'branch_id',
        'cash_session_id',
        'customer_id',
        'user_id',
        'sale_type',
        'document_type',
        'series',
        'number',
        'total_tax',
        'total_amount',
        'payment_condition',
        'tax_mode',
        'igv_percentage',
        'status',
        'original_sale_id',
        'credit_reason',
        'return_status',
        'is_voided',
        'voided_at',
        'voided_by'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener ventas por empresa
     */
    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT s.*, 
                    p.name as customer_name, 
                    u.name as user_name,
                    b.name as branch_name
             FROM sales s
             LEFT JOIN people p ON s.customer_id = p.id
             LEFT JOIN users u ON s.user_id = u.id
             LEFT JOIN branches b ON s.branch_id = b.id
             WHERE s.company_id = ?
             ORDER BY s.created_at DESC",
            [$companyId]
        );
    }

    /**
     * Obtener venta con detalles (items y pagos)
     */
    public function findWithDetails(int $id): ?array
    {
        $sale = $this->find($id);
        if (!$sale) return null;

        $sale['details'] = $this->db->fetchAll(
            "SELECT sd.*, p.name as product_name, u.name as unit_name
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

    /**
     * Generar número de comprobante secuencial con bloqueo MySQL
     */
    public function generateDocumentNumber(int $companyId, string $documentType, string $series): int
    {
        // Bloqueo a nivel de base de datos para evitar duplicados en concurrencia
        $this->db->query("SELECT GET_LOCK('sale_number_generator', 10)");

        $result = $this->db->fetch(
            "SELECT MAX(number) as max_num FROM sales
             WHERE company_id = ? AND document_type = ? AND series = ?",
            [$companyId, $documentType, $series]
        );

        $nextNumber = ((int) ($result['max_num'] ?? 0)) + 1;

        // Liberar el bloqueo
        $this->db->query("SELECT RELEASE_LOCK('sale_number_generator')");

        return $nextNumber;
    }

    /**
     * Obtener ventas del día
     */
    public function getTodaySales(int $branchId): array
    {
        return $this->db->fetchAll(
            "SELECT s.*, p.name as customer_name
             FROM sales s
             LEFT JOIN people p ON s.customer_id = p.id
             WHERE s.branch_id = ? AND DATE(s.created_at) = CURDATE() AND s.status = 'completed'
             ORDER BY s.created_at DESC",
            [$branchId]
        );
    }

    /**
     * Obtener total de ventas del día
     */
    public function getTodayTotal(int $branchId): float
    {
        $result = $this->db->fetch(
            "SELECT COALESCE(SUM(total_amount), 0) as total
             FROM sales
             WHERE branch_id = ? AND DATE(created_at) = CURDATE() AND status = 'completed'",
            [$branchId]
        );
        return (float) ($result['total'] ?? 0);
    }
}