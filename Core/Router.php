<?php
declare(strict_types=1);

namespace App\Core;

class Router
{
    private array $routes = [];
    private readonly Application $app;
    private array $middleware = [];

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function get(string $path, callable|string|array $handler): self
    {
        $this->addRoute('GET', $path, $handler);
        return $this;
    }

    public function post(string $path, callable|string|array $handler): self
    {
        $this->addRoute('POST', $path, $handler);
        return $this;
    }

    public function put(string $path, callable|string|array $handler): self
    {
        $this->addRoute('PUT', $path, $handler);
        return $this;
    }

    public function delete(string $path, callable|string|array $handler): self
    {
        $this->addRoute('DELETE', $path, $handler);
        return $this;
    }

    public function middleware(string $class, array $params = []): self
    {
        $this->middleware[] = ['class' => $class, 'params' => $params];
        return $this;
    }

    private function addRoute(string $method, string $path, callable|string|array $handler): void
    {
        $this->routes[] = [
            'method' => $method,
            'path' => $this->normalizePath($path),
            'handler' => $handler,
            'middleware' => $this->middleware
        ];
        $this->middleware = [];
    }

    private function normalizePath(string $path): string
    {
        return trim($path, '/');
    }

    private function getRequestPath(): string
    {
        $requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $scriptName = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
        
        if ($scriptName !== '/') {
            $requestUri = preg_replace('#^' . preg_quote($scriptName, '#') . '#', '', (string)$requestUri);
        }
        
        return trim($requestUri ?? '', '/');
    }

    public function dispatch(): void
    {
        $requestMethod = $_SERVER['REQUEST_METHOD'];
        $requestPath = $this->getRequestPath();

        foreach ($this->routes as $route) {
            if ($route['method'] !== $requestMethod) {
                continue;
            }

            $params = [];
            if ($this->matchRoute($route['path'], $requestPath, $params)) {
                if (!empty($route['middleware'])) {
                    foreach ($route['middleware'] as $mw) {
                        $middlewareClass = $mw['class'];
                        $middleware = new $middlewareClass($this->app, ...($mw['params'] ?? []));
                        if (!$middleware->handle()) {
                            return;
                        }
                    }
                }

                $this->executeHandler($route['handler'], $params);
                return;
            }
        }

        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Ruta no encontrada',
            'debug' => [
                'request_path' => $requestPath,
                'method' => $requestMethod,
                'total_routes' => count($this->routes)
            ]
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    private function matchRoute(string $routePath, string $requestPath, array &$params): bool
    {
        if ($routePath === '' && $requestPath === '') return true;
        if ($routePath === '' || $requestPath === '') return false;

        $routeParts = explode('/', $routePath);
        $requestParts = explode('/', $requestPath);

        if (count($routeParts) !== count($requestParts)) return false;

        foreach ($routeParts as $index => $part) {
            if (str_starts_with($part, '{') && str_ends_with($part, '}')) {
                $paramName = trim($part, '{}');
                $params[$paramName] = $requestParts[$index];
            } elseif ($part !== $requestParts[$index]) {
                return false;
            }
        }

        return true;
    }

    private function executeHandler(callable|string|array $handler, array $params): void
    {
        if (is_callable($handler)) {
            call_user_func_array($handler, $params);
            return;
        }

        if (is_string($handler)) {
            [$controller, $method] = explode('@', $handler);
            $controllerClass = "App\\Controllers\\" . $controller;
            
            if (!class_exists($controllerClass)) {
                throw new \Exception("Controller no encontrado: {$controllerClass}");
            }

            $instance = new $controllerClass($this->app);
            call_user_func_array([$instance, $method], $params);
            return;
        }

        if (is_array($handler)) {
            call_user_func_array($handler, $params);
        }
    }
}