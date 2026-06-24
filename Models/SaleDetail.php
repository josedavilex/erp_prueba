<?php
/**
 * Modelo: SaleDetail
 * ===================
 * Detalles de venta
 * 
 * Tabla: sale_details
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class SaleDetail extends Model
{
    protected string $table = 'sale_details';
    protected array $fillable = [
        'sale_id',
        'product_id',
        'unit_id',
        'transaction_unit_id',
        'transaction_quantity',
        'conversion_factor_used',
        'warehouse_id',
        'stock_type',
        'quantity',
        'unit_price',
        'subtotal'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }
}