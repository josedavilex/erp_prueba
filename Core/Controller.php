<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Controller Base
 * ================
 * Clase base para todos los controllers
 * 
 * SEGURIDAD: Autenticación por token validado en BD
 */
class Controller
{
    protected Database $db;
    protected ?array $currentUser = null;

    public function __construct($app)
    {
        $this->db = $app->getDatabase();
    }

    /**
     * Obtener usuario autenticado
     * 
     * SEGURIDAD: Lee de $GLOBALS['auth_user'] seteado por AuthMiddleware
     */
    protected function auth(): ?array
    {
        if ($this->currentUser !== null) {
            return $this->currentUser;
        }

        $this->currentUser = $GLOBALS['auth_user'] ?? null;
        return $this->currentUser;
    }

    /**
     * Obtener input JSON
     */
    protected function input(?string $key = null)
    {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        
        if ($key !== null) {
            return $input[$key] ?? null;
        }
        
        return $input;
    }

    /**
     * Respuesta exitosa
     */
    protected function success($data, string $message = 'OK', int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'message' => $message,
            'data'    => $data
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Respuesta de error
     */
    protected function error(string $message, int $code = 400): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => $message
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}