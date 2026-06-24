<?php
/**
 * Service: AuthService
 * =====================
 * Servicio de autenticación
 */

namespace App\Services;

use App\Core\Database;
use App\Models\User;

class AuthService
{
    private Database $db;
    private User $userModel;

    public function __construct(Database $db)
    {
        $this->db = $db;
        $this->userModel = new User($db);
    }

    /**
     * Iniciar sesión
     */
    public function login(string $email, string $password): ?array
    {
        // Verificar credenciales
        $user = $this->userModel->verifyCredentials($email, $password);
        
        if (!$user) {
            return null;
        }

        // Verificar que el usuario esté activo
        if (($user['status'] ?? 'active') !== 'active') {
            return null;
        }

        // Obtener permisos
        $permissions = $this->userModel->getPermissions($user['id']);
        
        // Formatear permisos
        $formattedPermissions = [];
        foreach ($permissions as $perm) {
            $formattedPermissions[] = $perm['module'] . '-' . $perm['action'];
        }

        // Generar token simple (en producción usar JWT)
        $token = bin2hex(random_bytes(32));

        return [
            'user' => $user,
            'token' => $token,
            'permissions' => $formattedPermissions
        ];
    }

    /**
     * Verificar token
     */
    public function verifyToken(string $token): ?array
    {
        // En producción, verificar contra base de datos o JWT
        // Por ahora, retornar null (se maneja en el middleware)
        return null;
    }
}