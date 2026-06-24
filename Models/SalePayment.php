<?php
/**
 * Modelo: SalePayment
 * ====================
 * Pagos de ventas
 * 
 * Tabla: sale_payments
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class SalePayment extends Model
{
    protected string $table = 'sale_payments';
    protected array $fillable = [
        'sale_id',
        'cash_session_id',
        'payment_method',
        'amount',
        'reference_number',
        'proof_image_path'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }
}