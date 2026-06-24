<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class DatabaseBackup extends Model
{
    protected string $table = 'database_backups';
    protected array $fillable = [
        'user_id', 'file_name', 'file_path', 'file_size_kb', 'backup_type', 'status', 'observations'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    public function getByUser(int $userId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM database_backups WHERE user_id = ? ORDER BY created_at DESC",
            [$userId]
        );
    }
}