<?php
/**
 * Model: Credit
 * ==============
 * Gestión de créditos/cuentas por cobrar
 *
 * Tabla: accounts_receivable
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class Credit extends Model
{
    protected string $table = 'accounts_receivable';
    protected array $fillable = [
        'sale_id',
        'customer_id',
        'total_debt',
        'paid_amount',
        'due_date',
        'moratory_rate',
        'status',
        'notes'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener créditos por empresa
     */
    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT ar.*,
             c.name as customer_name,
             c.document_type,
             c.document_number,
             s.series,
             s.number as sale_number
             FROM accounts_receivable ar
             LEFT JOIN people c ON ar.customer_id = c.id
             LEFT JOIN sales s ON ar.sale_id = s.id
             WHERE c.company_id = ?
             ORDER BY ar.due_date ASC",
            [$companyId]
        );
    }

    /**
     * Obtener créditos vencidos
     */
    public function getOverdue(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT ar.*,
             c.name as customer_name,
             c.document_type,
             c.document_number,
             DATEDIFF(NOW(), ar.due_date) as days_overdue
             FROM accounts_receivable ar
             LEFT JOIN people c ON ar.customer_id = c.id
             WHERE c.company_id = ?
             AND ar.status = 'pending'
             AND ar.due_date < CURDATE()
             ORDER BY ar.due_date ASC",
            [$companyId]
        );
    }

    /**
     * Registrar pago
     */
    public function registerPayment(int $creditId, float $amount): bool
    {
        $credit = $this->find($creditId);
        if (!$credit) {
            return false;
        }

        $newPaidAmount = $credit['paid_amount'] + $amount;
        $newStatus = $newPaidAmount >= $credit['total_debt'] ? 'paid' : 'pending';

        return $this->update($creditId, [
            'paid_amount' => $newPaidAmount,
            'status' => $newStatus
        ]);
    }
}