<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\DatabaseBackup;

class BackupController extends Controller
{
    private DatabaseBackup $backupModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->backupModel = new DatabaseBackup($this->db);
    }

    public function index(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }
        $backups = $this->backupModel->getByUser($user['id']);
        $this->success($backups, 'Backups listados');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();
        $type = $data['type'] ?? 'general';

        // 🛡️ CORRECCIÓN DE SEGURIDAD: Validación estricta para prevenir inyección de comandos
        if (!in_array($type, ['general', 'company'])) {
            $this->error('Tipo de backup inválido. Solo se permiten "general" o "company"', 422);
        }

        $companyId = $user['company_id'];
        $timestamp = date('Y-m-d_H-i-s');
        $fileName = "backup_{$type}_{$timestamp}.sql";
        $filePath = BASE_PATH . '/storage/backups/' . $fileName;

        if (!is_dir(dirname($filePath))) {
            mkdir(dirname($filePath), 0755, true);
        }

        $dbName = $_ENV['DB_DATABASE'] ?? 'erp_db';
        $dbUser = $_ENV['DB_USERNAME'] ?? 'root';
        $dbPass = $_ENV['DB_PASSWORD'] ?? '';
        $dbHost = $_ENV['DB_HOST'] ?? '127.0.0.1';

        $tables = [];
        $tablesStr = '';

        if ($type === 'company') {
            // Obtener tablas que tienen company_id y filtrar por la empresa específica
            $stmt = $this->db->query("
                SELECT TABLE_NAME 
                FROM INFORMATION_SCHEMA.COLUMNS 
                WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = 'company_id'
            ", [$dbName]);
            $tables = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            
            // Generar comando mysqldump con validaciones seguras
            $cmdParts = [
                '"C:\xampp\mysql\bin\mysqldump"',
                '-h', escapeshellarg($dbHost),
                '-u', escapeshellarg($dbUser),
                '-p' . escapeshellarg($dbPass),
                escapeshellarg($dbName)
            ];

            if (!empty($tables)) {
                // Añadir la condición WHERE específica para la empresa del usuario
                $whereClause = "--where=\"company_id = {$companyId}\"";
                $cmdParts[] = $whereClause;
                foreach ($tables as $table) {
                    $cmdParts[] = escapeshellarg($table);
                }
            }

            $cmdParts[] = '>';
            $cmdParts[] = escapeshellarg($filePath);
            $cmdParts[] = '2>&1';

            $cmd = implode(' ', $cmdParts);
        } else {
            // Backup general (sin validación de empresa)
            $cmdParts = [
                '"C:\xampp\mysql\bin\mysqldump"',
                '-h', escapeshellarg($dbHost),
                '-u', escapeshellarg($dbUser),
                '-p' . escapeshellarg($dbPass),
                escapeshellarg($dbName),
                '>',
                escapeshellarg($filePath),
                '2>&1'
            ];
            $cmd = implode(' ', $cmdParts);
        }

        // Ejecutar comando
        $output = [];
        $returnVar = 0;
        exec($cmd, $output, $returnVar);

        if ($returnVar !== 0) {
            $this->error('Error al generar el backup: ' . implode("\n", $output), 500);
        }

        $fileSizeKb = (int) (filesize($filePath) / 1024);

        $backupId = $this->backupModel->create([
            'user_id' => $user['id'],
            'file_name' => $fileName,
            'file_path' => $filePath,
            'file_size_kb' => $fileSizeKb,
            'backup_type' => 'manual',
            'status' => 'completed',
            'observations' => "Backup {$type} generado por usuario {$user['id']}"
        ]);

        $backup = $this->backupModel->find($backupId);
        $this->success($backup, 'Backup generado exitosamente', 201);
    }

    public function download(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $backup = $this->backupModel->find($id);
        if (!$backup) {
            $this->error('Backup no encontrado', 404);
        }

        if (!file_exists($backup['file_path'])) {
            $this->error('El archivo de backup no existe en el servidor', 404);
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $backup['file_name'] . '"');
        header('Content-Length: ' . filesize($backup['file_path']));
        readfile($backup['file_path']);
        exit;
    }

    public function destroy(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $backup = $this->backupModel->find($id);
        if (!$backup) {
            $this->error('Backup no encontrado', 404);
        }

        if (file_exists($backup['file_path'])) {
            unlink($backup['file_path']);
        }

        $this->backupModel->delete($id);
        $this->success(null, 'Backup eliminado correctamente');
    }
}