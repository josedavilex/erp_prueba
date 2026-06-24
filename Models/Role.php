<?php
/**
 * Modelo: Role
 * =============
 * Gestión de roles
 * 
 * Tabla: roles
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class Role extends Model
{
    protected string $table = 'roles';
    protected array $fillable = [
        'company_id',
        'name',
        'description',
        'is_predefined',
        'status'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener permisos del rol
     */
    public function getPermissions(int $roleId): array
    {
        return $this->db->fetchAll(
            "SELECT p.* FROM permissions p
             INNER JOIN role_permission rp ON p.id = rp.permission_id
             WHERE rp.role_id = ?",
            [$roleId]
        );
    }

    /**
     * Asignar permisos al rol
     */
    public function assignPermissions(int $roleId, array $permissionIds): bool
    {
        $this->db->delete(
            "DELETE FROM role_permission WHERE role_id = ?",
            [$roleId]
        );

        foreach ($permissionIds as $permissionId) {
            $this->db->insert(
                "INSERT INTO role_permission (role_id, permission_id) VALUES (?, ?)",
                [$roleId, $permissionId]
            );
        }

        return true;
    }
}