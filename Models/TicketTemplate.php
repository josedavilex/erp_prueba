<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class TicketTemplate extends Model
{
    protected string $table = 'ticket_templates';
    protected array $fillable = [
        'company_id', 'name', 'is_active', 'layout_config'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM ticket_templates WHERE company_id = ? ORDER BY created_at DESC",
            [$companyId]
        );
    }
}