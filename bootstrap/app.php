<?php
declare(strict_types=1);

use App\Core\Application;
use App\Core\Router;
use App\Core\Database;

// Crear instancia de la aplicación
$app = new Application(BASE_PATH);

// Registrar Database como singleton
$app->singleton('db', function(): Database {
    return new Database([
        'host'     => $_ENV['DB_HOST'],
        'port'     => $_ENV['DB_PORT'],
        'database' => $_ENV['DB_DATABASE'],
        'username' => $_ENV['DB_USERNAME'],
        'password' => $_ENV['DB_PASSWORD'],
        'charset'  => $_ENV['DB_CHARSET'] ?? 'utf8mb4'
    ]);
});

// Registrar Router como singleton
$app->singleton('router', function(Application $app): Router {
    return new Router($app);
});

// NOTA: AuthService NO se registra aquí porque:
// - Su constructor requiere Database, no Application
// - Se instancia directamente en AuthController cuando se necesita

// ========================================
// CARGAR RUTAS
// ========================================
$router = $app->make('router');
require_once BASE_PATH . '/routes/api.php';

return $app;