<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class GuiaRemisionItem extends Model
{
    protected string $table = 'guia_remision_items';
    protected array $fillable = [
        'guia_id', 'product_id', 'quantity', 'unit_id', 'notes'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    public function deleteByGuia(int $guiaId): int
    {
        return $this->db->delete(
            "DELETE FROM guia_remision_items WHERE guia_id = ?",
            [$guiaId]
        );
    }
}