<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class GuiaRemision extends Model
{
    protected string $table = 'guia_remision';
    protected array $fillable = [
        'company_id', 'branch_id', 'origin_warehouse_id', 'dest_warehouse_id',
        'sale_id', 'transportista', 'vehiculo', 'conductor', 'tipo_traslado',
        'fecha_traslado', 'motivo', 'status', 'created_by'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT gr.*, 
             ow.name as origin_warehouse_name,
             dw.name as dest_warehouse_name,
             u.name as user_name
             FROM guia_remision gr
             LEFT JOIN warehouses ow ON gr.origin_warehouse_id = ow.id
             LEFT JOIN warehouses dw ON gr.dest_warehouse_id = dw.id
             LEFT JOIN users u ON gr.created_by = u.id
             WHERE gr.company_id = ?
             ORDER BY gr.created_at DESC",
            [$companyId]
        );
    }

    public function findWithItems(int $id): ?array
    {
        $guia = $this->find($id);
        if (!$guia) return null;

        $guia['items'] = $this->db->fetchAll(
            "SELECT gi.*, p.name as product_name, um.name as unit_name
             FROM guia_remision_items gi
             LEFT JOIN products p ON gi.product_id = p.id
             LEFT JOIN unit_measures um ON gi.unit_id = um.id
             WHERE gi.guia_id = ?",
            [$id]
        );
        return $guia;
    }
}