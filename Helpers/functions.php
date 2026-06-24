<?php
declare(strict_types=1);

/**
 * Funciones helper globales
 */

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return $_ENV[$key] ?? $default;
    }
}

if (!function_exists('response')) {
    function response(mixed $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('success')) {
    function success(mixed $data = null, string $message = 'Operación exitosa'): void
    {
        response([
            'success' => true,
            'message' => $message,
            'data'    => $data
        ], 200);
    }
}

if (!function_exists('error')) {
    function error(string $message, int $statusCode = 400, mixed $data = null): void
    {
        $response = [
            'success' => false,
            'message' => $message
        ];
        if ($data !== null) {
            $response['data'] = $data;
        }
        response($response, $statusCode);
    }
}

/**
 * NUEVO: Registrar error en archivo de log
 * Usado por AuthController, Application, etc.
 */
if (!function_exists('log_error')) {
    function log_error(string $message, array $context = []): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        
        $logFile = $logDir . '/error-' . date('Y-m-d') . '.log';
        $timestamp = date('Y-m-d H:i:s');
        $contextStr = !empty($context) ? ' | ' . json_encode($context) : '';
        $entry = "[{$timestamp}] {$message}{$contextStr}" . PHP_EOL;
        
        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('current_user')) {
    function current_user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }
}

if (!function_exists('is_authenticated')) {
    function is_authenticated(): bool
    {
        return isset($_SESSION['user']);
    }
}

if (!function_exists('generate_uuid')) {
    function generate_uuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }
}

if (!function_exists('sanitize')) {
    function sanitize(string $value): string
    {
        return htmlspecialchars(strip_tags(trim($value)), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('format_money')) {
    function format_money(float $amount, string $symbol = 'S/'): string
    {
        return $symbol . ' ' . number_format($amount, 2, '.', ',');
    }
}

if (!function_exists('now')) {
    function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('today')) {
    function today(): string
    {
        return date('Y-m-d');
    }
}