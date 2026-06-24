<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class TicketElement extends Model
{
    protected string $table = 'ticket_elements';
    protected array $fillable = [
        'template_id', 'type', 'config'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    public function getByTemplate(int $templateId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM ticket_elements WHERE template_id = ?",
            [$templateId]
        );
    }
}