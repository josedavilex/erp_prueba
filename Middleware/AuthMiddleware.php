<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Application;

/**
 * Middleware: Auth
 * ================
 * Valida tokens Bearer contra la tabla user_sessions
 */
class AuthMiddleware
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    /**
     * Manejar la solicitud
     */
    public function handle(): bool
    {
        $headers = getallheaders();
        $authHeader = null;
        
        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'authorization') {
                $authHeader = $value;
                break;
            }
        }

        if (empty($authHeader) || strpos($authHeader, 'Bearer ') !== 0) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Token de autorización requerido. Use: Authorization: Bearer <token>'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $token = substr($authHeader, 7);
        
        if (strlen($token) < 32) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Token malformado'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $db = $this->app->getDatabase();

        $session = $db->fetch(
            "SELECT 
                u.id, u.company_id, u.role_id, u.default_branch_id,
                u.default_warehouse_id, u.name, u.email, u.status,
                u.can_edit_price
             FROM user_sessions s
             INNER JOIN users u ON s.user_id = u.id
             WHERE s.token = ? 
               AND s.expires_at > NOW() 
               AND u.status = 'active'
             LIMIT 1",
            [$token]
        );

        if (!$session) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Token inválido o expirado. Inicie sesión nuevamente.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Establecer usuario en contexto global
        $GLOBALS['auth_user'] = $session;
        $GLOBALS['auth_token'] = $token;
        
        return true;
    }
}