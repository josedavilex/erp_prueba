<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

/**
 * Model: User
 * ============
 * Gestión de usuarios y sesiones
 */
class User extends Model
{
    protected string $table = 'users';
    protected array $fillable = [
        'company_id',
        'role_id',
        'default_branch_id',
        'default_warehouse_id',
        'name',
        'email',
        'password',
        'status',
        'can_edit_price'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Buscar por email
     */
    public function findByEmail(string $email): ?array
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        return $this->db->fetch(
            "SELECT * FROM {$this->table} WHERE email = ? LIMIT 1",
            [$email]
        );
    }

    /**
     * Verificar credenciales de login
     */
    public function verifyCredentials(string $email, string $password): ?array
    {
        $user = $this->findByEmail($email);
        
        if (!$user) {
            return null;
        }

        if (!password_verify($password, $user['password'])) {
            return null;
        }

        if (($user['status'] ?? 'inactive') !== 'active') {
            return null;
        }

        unset($user['password']);
        return $user;
    }

    /**
     * Obtener usuarios por empresa
     */
    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT 
                u.id, u.company_id, u.role_id, u.default_branch_id, 
                u.default_warehouse_id, u.name, u.email, u.status, 
                u.can_edit_price, u.created_at, u.updated_at,
                r.name as role_name,
                b.name as branch_name,
                w.name as warehouse_name
             FROM users u
             LEFT JOIN roles r ON u.role_id = r.id
             LEFT JOIN branches b ON u.default_branch_id = b.id
             LEFT JOIN warehouses w ON u.default_warehouse_id = w.id
             WHERE u.company_id = ?
             ORDER BY u.name ASC",
            [$companyId]
        );
    }

    /**
     * Obtener permisos del usuario
     */
    public function getPermissions(int $userId): array
    {
        $user = $this->find($userId);
        if (!$user || empty($user['role_id'])) {
            return [];
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT p.module, p.action, p.description
             FROM permissions p
             INNER JOIN role_permission rp ON p.id = rp.permission_id
             WHERE rp.role_id = ?
             ORDER BY p.module ASC, p.action ASC",
            [$user['role_id']]
        );
    }

    /**
     * Verificar si email existe
     */
    public function emailExists(string $email, ?int $excludeId = null): bool
    {
        if ($excludeId) {
            $result = $this->db->fetch(
                "SELECT COUNT(*) as total FROM users WHERE email = ? AND id != ?",
                [$email, $excludeId]
            );
        } else {
            $result = $this->db->fetch(
                "SELECT COUNT(*) as total FROM users WHERE email = ?",
                [$email]
            );
        }
        return (int) ($result['total'] ?? 0) > 0;
    }

    /**
     * Actualizar contraseña
     */
    public function updatePassword(int $userId, string $hashedPassword): bool
    {
        return $this->db->update(
            "UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?",
            [$hashedPassword, $userId]
        ) > 0;
    }

    /**
     * Crear sesión (token) para el usuario
     */
    public function createSession(
        int $userId, 
        string $token, 
        ?string $ipAddress, 
        ?string $userAgent, 
        string $expiresAt
    ): int {
        return (int) $this->db->insert(
            "INSERT INTO user_sessions (user_id, token, ip_address, user_agent, expires_at)
             VALUES (?, ?, ?, ?, ?)",
            [
                $userId,
                $token,
                $ipAddress,
                $userAgent ? substr($userAgent, 0, 500) : null,
                $expiresAt
            ]
        );
    }

    /**
     * Invalidar sesión específica por token
     */
    public function invalidateSession(string $token): bool
    {
        return $this->db->delete(
            "DELETE FROM user_sessions WHERE token = ?",
            [$token]
        ) > 0;
    }

    /**
     * Invalidar TODAS las sesiones de un usuario
     */
    public function invalidateAllSessions(int $userId): int
    {
        return $this->db->delete(
            "DELETE FROM user_sessions WHERE user_id = ?",
            [$userId]
        );
    }

    /**
     * Limpiar sesiones expiradas
     */
    public function cleanExpiredSessions(): int
    {
        return $this->db->delete(
            "DELETE FROM user_sessions WHERE expires_at < NOW()"
        );
    }

    /**
     * Contar sesiones activas del usuario
     */
    public function countActiveSessions(int $userId): int
    {
        $result = $this->db->fetch(
            "SELECT COUNT(*) as total FROM user_sessions 
             WHERE user_id = ? AND expires_at > NOW()",
            [$userId]
        );
        return (int) ($result['total'] ?? 0);
    }
}