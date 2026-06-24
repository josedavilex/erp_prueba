<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class OrderItem extends Model
{
    protected string $table = 'order_items';
    protected array $fillable = [
        'order_id',
        'product_id',
        'quantity',
        'unit_price',
        'subtotal',
        'notes'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }
}