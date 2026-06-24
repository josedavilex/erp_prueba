<?php
/**
 * Modelo: CashSession
 * ====================
 * Gestión de sesiones de caja con arqueo y gastos
 * 
 * Tabla: cash_sessions
 * Nuevas columnas: breakdown_json, expenses_json, closed_automatically
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class CashSession extends Model
{
    protected string $table = 'cash_sessions';
    protected array $fillable = [
        'cash_register_id',
        'user_id',
        'opening_amount',
        'closing_amount',
        'expected_amount',
        'difference',
        'status',
        'observations',
        'breakdown_json',
        'expenses_json',
        'closed_automatically'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Verificar si hay sesión abierta
     */
    public function isOpen(int $cashRegisterId): bool
    {
        $result = $this->db->fetch(
            "SELECT id FROM cash_sessions 
             WHERE cash_register_id = ? AND status = 'open' 
             LIMIT 1",
            [$cashRegisterId]
        );
        return $result !== null;
    }

    /**
     * Obtener sesión abierta
     */
    public function getOpenSession(int $cashRegisterId): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM cash_sessions 
             WHERE cash_register_id = ? AND status = 'open' 
             LIMIT 1",
            [$cashRegisterId]
        );
    }

    /**
     * Cerrar sesión (con arqueo y gastos)
     */
    public function close(
        int $sessionId,
        float $closingAmount,
        float $expectedAmount,
        string $observations = '',
        ?array $breakdown = null,
        ?array $expenses = null
    ): bool {
        $difference = $closingAmount - $expectedAmount;

        $data = [
            'closing_amount' => $closingAmount,
            'expected_amount' => $expectedAmount,
            'difference' => $difference,
            'status' => 'closed',
            'closed_at' => date('Y-m-d H:i:s'),
            'observations' => $observations,
            'breakdown_json' => $breakdown ? json_encode($breakdown) : null,
            'expenses_json' => $expenses ? json_encode($expenses) : null
        ];

        return $this->update($sessionId, $data);
    }

    /**
     * Obtener total de ventas en efectivo
     */
    public function getTotalCashSales(int $sessionId): float
    {
        $result = $this->db->fetch(
            "SELECT COALESCE(SUM(sp.amount), 0) as total
             FROM sale_payments sp
             INNER JOIN sales s ON sp.sale_id = s.id
             WHERE s.cash_session_id = ? AND s.status = 'completed' AND sp.payment_method = 'cash'",
            [$sessionId]
        );
        return (float) ($result['total'] ?? 0);
    }

    /**
     * Obtener total de otros pagos (tarjeta, yape, etc.)
     */
    public function getTotalNonCashSales(int $sessionId): float
    {
        $result = $this->db->fetch(
            "SELECT COALESCE(SUM(sp.amount), 0) as total
             FROM sale_payments sp
             INNER JOIN sales s ON sp.sale_id = s.id
             WHERE s.cash_session_id = ? AND s.status = 'completed' AND sp.payment_method != 'cash'",
            [$sessionId]
        );
        return (float) ($result['total'] ?? 0);
    }

    /**
     * Obtener total de gastos de la sesión
     */
    public function getTotalExpenses(int $sessionId): float
    {
        $session = $this->find($sessionId);
        if (!$session || empty($session['expenses_json'])) {
            return 0.0;
        }
        $expenses = json_decode($session['expenses_json'], true);
        $total = 0;
        foreach ($expenses as $exp) {
            $total += (float)($exp['amount'] ?? 0);
        }
        return $total;
    }

    /**
     * Cierre automático al final del día
     */
    public function autoCloseExpiredSessions(): int
    {
        $closedCount = 0;
        $sessions = $this->db->fetchAll(
            "SELECT * FROM cash_sessions 
             WHERE status = 'open' 
             AND DATE(created_at) < CURDATE()"
        );

        foreach ($sessions as $session) {
            $expected = $session['opening_amount'] + $this->getTotalCashSales($session['id']);
            $this->close(
                $session['id'],
                $expected, // Asumimos que el monto de cierre es igual al esperado
                $expected,
                'Cerrado automáticamente por fin de día',
                null,
                null,
                true // closed_automatically = 1
            );
            $closedCount++;
        }
        return $closedCount;
    }
}