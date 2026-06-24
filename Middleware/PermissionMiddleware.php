<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Application;

class PermissionMiddleware
{
    private Application $app;
    private string $module;
    private string $action;

    public function __construct(Application $app, string $module, string $action)
    {
        $this->app = $app;
        $this->module = $module;
        $this->action = $action;
    }

    public function handle(): bool
    {
        // CORRECCIÓN: Usamos el usuario global establecido por AuthMiddleware
        $user = $GLOBALS['auth_user'] ?? null;
        
        if (!$user) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'No autorizado. Token inválido.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $db = $this->app->getDatabase();
        
        // Verificar permiso directamente en la BD usando el rol del usuario
        $roleId = (int)$user['role_id'];
        $hasPermission = $db->fetch(
            "SELECT COUNT(*) as total FROM role_permission rp
             INNER JOIN permissions p ON rp.permission_id = p.id
             WHERE rp.role_id = ? AND p.module = ? AND p.action = ?",
            [$roleId, $this->module, $this->action]
        );

        if (!$hasPermission || (int)$hasPermission['total'] === 0) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => "Permiso denegado. Se requiere: {$this->module}.{$this->action}"
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        return true;
    }
}