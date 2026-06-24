<?php
/**
 * Modelo: CashRegister
 * =====================
 * Gestión de cajas registradoras
 * 
 * Tabla: cash_registers
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class CashRegister extends Model
{
    protected string $table = 'cash_registers';
    protected array $fillable = [
        'branch_id',
        'name',
        'status'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener cajas por sucursal
     */
    public function getByBranch(int $branchId): array
    {
        return $this->db->fetchAll(
            "SELECT cr.*, b.name as branch_name
             FROM cash_registers cr
             INNER JOIN branches b ON cr.branch_id = b.id
             WHERE cr.branch_id = ?
             ORDER BY cr.name ASC",
            [$branchId]
        );
    }

    /**
     * Verificar si hay sesión abierta
     */
    public function hasOpenSession(int $cashRegisterId): bool
    {
        $result = $this->db->fetch(
            "SELECT id FROM cash_sessions 
             WHERE cash_register_id = ? AND status = 'open' 
             LIMIT 1",
            [$cashRegisterId]
        );
        return $result !== null;
    }
}