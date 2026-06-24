<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\Controller;
use App\Models\User;

/**
 * Controller: Auth
 * =================
 * Autenticación con tokens persistentes en BD
 */
class AuthController extends Controller
{
    private User $userModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->userModel = new User($this->db);
    }

    /**
     * POST /api/auth/login
     */
    public function login(): void
    {
        $data = $this->input();

        if (empty($data['email']) || empty($data['password'])) {
            $this->error('Email y contraseña son obligatorios', 422);
        }

        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $this->error('Formato de email inválido', 422);
        }

        $user = $this->userModel->findByEmail($data['email']);

        if (!$user) {
            $this->error('Credenciales incorrectas', 401);
        }

        if (!password_verify($data['password'], $user['password'])) {
            $this->error('Credenciales incorrectas', 401);
        }

        if (($user['status'] ?? 'active') !== 'active') {
            $this->error('Usuario inactivo', 401);
        }

        // Generar token criptográficamente seguro
        $token = bin2hex(random_bytes(32));
        
        // Token válido por 8 horas
        $expiresAt = date('Y-m-d H:i:s', strtotime('+8 hours'));

        // ALMACENAR token en BD
        $this->db->insert(
            "INSERT INTO user_sessions (user_id, token, ip_address, user_agent, expires_at)
             VALUES (?, ?, ?, ?, ?)",
            [
                $user['id'],
                $token,
                $_SERVER['REMOTE_ADDR'] ?? null,
                $_SERVER['HTTP_USER_AGENT'] ?? null,
                $expiresAt
            ]
        );

        // Obtener permisos
        $permissions = $this->userModel->getPermissions($user['id']);
        $formattedPermissions = array_map(
            fn($perm) => $perm['module'] . '.' . $perm['action'],
            $permissions
        );

        unset($user['password']);

        $this->success([
            'user'        => $user,
            'token'       => $token,
            'token_type'  => 'Bearer',
            'expires_at'  => $expiresAt,
            'permissions' => $formattedPermissions
        ], 'Login exitoso');
    }

    /**
     * POST /api/auth/logout
     */
    public function logout(): void
    {
        $token = $GLOBALS['auth_token'] ?? null;
        
        if ($token) {
            $this->db->delete(
                "DELETE FROM user_sessions WHERE token = ?",
                [$token]
            );
        }

        $this->success(null, 'Sesión cerrada correctamente');
    }

    /**
     * GET /api/auth/me
     */
    public function me(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $this->success($user, 'Usuario actual');
    }
}