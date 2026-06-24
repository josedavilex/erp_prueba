<?php
declare(strict_types=1);

namespace App\Core;

class Application
{
    private readonly string $basePath;
    private array $bindings = [];
    private array $singletons = [];
    private array $instances = [];
    private ?Database $database = null;

    public function __construct(string $basePath)
    {
        $this->basePath = $basePath;
        
        $this->singleton('db', function ($app) {
            $config = [
                'host'     => $_ENV['DB_HOST']     ?? '127.0.0.1',
                'port'     => $_ENV['DB_PORT']     ?? '3306',
                'database' => $_ENV['DB_DATABASE'] ?? 'erp_db',
                'username' => $_ENV['DB_USERNAME'] ?? 'root',
                'password' => $_ENV['DB_PASSWORD'] ?? '',
                'charset'  => $_ENV['DB_CHARSET']  ?? 'utf8mb4'
            ];
            return new Database($config);
        });
        
        $this->singleton('router', function ($app) {
            return new Router($app);
        });
    }

    public function getDatabase(): Database
    {
        if ($this->database === null) {
            $this->database = $this->make('db');
        }
        return $this->database;
    }

    public function bind(string $key, callable $resolver): void
    {
        $this->bindings[$key] = $resolver;
    }

    public function singleton(string $key, callable $resolver): void
    {
        $this->singletons[$key] = $resolver;
    }

    public function make(string $key, array $parameters = []): mixed
    {
        if (isset($this->instances[$key])) {
            return $this->instances[$key];
        }

        if (isset($this->singletons[$key])) {
            $this->instances[$key] = ($this->singletons[$key])($this, $parameters);
            return $this->instances[$key];
        }

        if (isset($this->bindings[$key])) {
            return ($this->bindings[$key])($this, $parameters);
        }

        throw new \Exception("No binding found for key: {$key}");
    }

    public function run(): void
    {
        try {
            $router = $this->make('router');
            $router->dispatch();
        } catch (\Throwable $e) { // 🛠️ CAMBIO CRÍTICO: Exception -> Throwable
            log_error($e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Error interno del servidor',
                'error'   => ($_ENV['APP_DEBUG'] ?? false) ? $e->getMessage() : null
            ], JSON_UNESCAPED_UNICODE);
        }
    }

    public function basePath(string $path = ''): string
    {
        return $this->basePath . ($path ? DIRECTORY_SEPARATOR . $path : $path);
    }
}