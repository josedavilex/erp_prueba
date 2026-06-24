<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class Order extends Model
{
    protected string $table = 'orders';
    protected array $fillable = [
        'company_id',
        'branch_id',
        'customer_id',
        'user_id',
        'order_type',
        'table_number',
        'notes',
        'subtotal',
        'igv',
        'total',
        'status',
        'created_by'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener pedidos de la empresa (con datos del cliente)
     */
    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT o.*, 
             p.name as customer_name, 
             u.name as user_name 
             FROM orders o
             LEFT JOIN people p ON o.customer_id = p.id
             LEFT JOIN users u ON o.user_id = u.id
             WHERE o.company_id = ?
             ORDER BY o.created_at DESC",
            [$companyId]
        );
    }

    /**
     * Obtener pedido con sus items
     */
    public function findWithItems(int $id): ?array
    {
        $order = $this->find($id);
        if (!$order) {
            return null;
        }

        $order['items'] = $this->db->fetchAll(
            "SELECT oi.*, p.name as product_name 
             FROM order_items oi
             LEFT JOIN products p ON oi.product_id = p.id
             WHERE oi.order_id = ?",
            [$id]
        );

        return $order;
    }

    /**
     * Actualizar estado del pedido
     */
    public function updateStatus(int $id, string $newStatus): bool
    {
        return $this->update($id, ['status' => $newStatus]);
    }
}