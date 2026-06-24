<?php
/**
 * Modelo: AccountReceivable
 * ==========================
 * Gestión de cuentas por cobrar y créditos
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class AccountReceivable extends Model
{
    protected string $table = 'accounts_receivable';
    protected array $fillable = [
        'sale_id',
        'customer_id',
        'total_debt',
        'paid_amount',
        'due_date',
        'moratory_rate',
        'status'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener créditos por cliente
     */
    public function getByCustomer(int $customerId): array
    {
        return $this->all(['customer_id' => $customerId]);
    }

    /**
     * Obtener créditos vencidos
     */
    public function getOverdue(): array
    {
        return $this->db->fetchAll(
            "SELECT ar.*, p.name as customer_name, s.series, s.number
             FROM accounts_receivable ar
             INNER JOIN people p ON ar.customer_id = p.id
             INNER JOIN sales s ON ar.sale_id = s.id
             WHERE ar.status = 'pending' 
             AND ar.due_date < CURDATE()
             ORDER BY ar.due_date ASC"
        );
    }

    /**
     * Registrar abono
     */
    public function recordPayment(int $creditId, float $amount): bool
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

    /**
     * Calcular intereses moratorios
     */
    public function calculateMoratoryInterest(int $creditId): float
    {
        $credit = $this->find($creditId);

        if (!$credit || $credit['status'] === 'paid') {
            return 0;
        }

        $dueDate = new \DateTime($credit['due_date']);
        $now = new \DateTime();
        
        if ($now <= $dueDate) {
            return 0;
        }

        $daysOverdue = $now->diff($dueDate)->days;
        $pendingAmount = $credit['total_debt'] - $credit['paid_amount'];
        $dailyRate = $credit['moratory_rate'] / 100 / 30;

        return $pendingAmount * $dailyRate * $daysOverdue;
    }
}