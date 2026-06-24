<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

/**
 * Controller: Diagnostic
 * =======================
 * Endpoint temporal para diagnosticar el error 1452 en compras
 * 
 * ⚠️ ELIMINAR DESPUÉS DE RESOLVER EL PROBLEMA
 */
class DiagnosticController extends Controller
{
    /**
     * GET /api/diagnostic/purchase-test
     * 
     * Verifica:
     * 1. Estado de la conexión a BD
     * 2. Si los registros referenciados existen
     * 3. Intenta un INSERT directo
     * 4. Estado de transacciones
     */
    public function purchaseTest(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $results = [];

        // 1. Verificar estado de la conexión
        $results['connection'] = [
            'in_transaction' => $this->db->inTransaction(),
            'pdo_attributes' => [
                'persistent' => $this->db->getConnection()->getAttribute(\PDO::ATTR_PERSISTENT),
                'errmode' => $this->db->getConnection()->getAttribute(\PDO::ATTR_ERRMODE),
                'server_version' => $this->db->getConnection()->getAttribute(\PDO::ATTR_SERVER_VERSION)
            ]
        ];

        // 2. Verificar que el supplier existe
        $supplierId = 3;
        $supplier = $this->db->fetch(
            "SELECT id, name, type, company_id FROM people WHERE id = ?",
            [$supplierId]
        );
        $results['supplier_exists'] = $supplier !== null;
        $results['supplier_data'] = $supplier;

        // 3. Verificar que el warehouse existe
        $warehouseId = 1;
        $warehouse = $this->db->fetch(
            "SELECT id, name, company_id FROM warehouses WHERE id = ?",
            [$warehouseId]
        );
        $results['warehouse_exists'] = $warehouse !== null;
        $results['warehouse_data'] = $warehouse;

        // 4. Verificar que el product existe
        $productId = 1;
        $product = $this->db->fetch(
            "SELECT id, name, company_id FROM products WHERE id = ?",
            [$productId]
        );
        $results['product_exists'] = $product !== null;
        $results['product_data'] = $product;

        // 5. Verificar que el user existe
        $userId = (int)$user['id'];
        $userData = $this->db->fetch(
            "SELECT id, name, company_id FROM users WHERE id = ?",
            [$userId]
        );
        $results['user_exists'] = $userData !== null;
        $results['user_data'] = $userData;

        // 6. Intentar INSERT directo en purchases (sin transacción)
        try {
            $testNumber = 'DIAG-' . time();
            $insertResult = $this->db->insert(
                "INSERT INTO purchases 
                (company_id, warehouse_id, supplier_id, user_id, 
                 document_type, document_number, subtotal, igv, total, 
                 is_exonerated, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    (int)$user['company_id'],
                    (int)$warehouseId,
                    (int)$supplierId,
                    (int)$userId,
                    'factura',
                    $testNumber,
                    100.00,
                    18.00,
                    118.00,
                    0,
                    'completed'
                ]
            );
            $results['direct_insert'] = [
                'success' => true,
                'inserted_id' => $insertResult,
                'document_number' => $testNumber
            ];

            // Limpiar el registro de prueba
            $this->db->delete(
                "DELETE FROM purchases WHERE document_number = ?",
                [$testNumber]
            );
            $results['cleanup'] = 'Registro de prueba eliminado';

        } catch (\Exception $e) {
            $results['direct_insert'] = [
                'success' => false,
                'error' => $e->getMessage(),
                'error_code' => $e->getCode()
            ];
        }

        // 7. Verificar constraints de la tabla purchases
        $constraints = $this->db->fetchAll(
            "SELECT 
                CONSTRAINT_NAME,
                COLUMN_NAME,
                REFERENCED_TABLE_NAME,
                REFERENCED_COLUMN_NAME
            FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = ? 
              AND TABLE_NAME = 'purchases'
              AND REFERENCED_TABLE_NAME IS NOT NULL",
            [$_ENV['DB_DATABASE'] ?? 'erp_db']
        );
        $results['foreign_keys'] = $constraints;

        $this->success($results, 'Diagnóstico completado');
    }

    /**
     * GET /api/diagnostic/connection-test
     * 
     * Verifica el estado de la conexión PDO
     */
    public function connectionTest(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $results = [];

        // Verificar si hay transacción activa
        $results['in_transaction'] = $this->db->inTransaction();

        // Verificar atributos de PDO
        $pdo = $this->db->getConnection();
        $results['pdo_attributes'] = [
            'ATTR_PERSISTENT' => $pdo->getAttribute(\PDO::ATTR_PERSISTENT),
            'ATTR_ERRMODE' => $pdo->getAttribute(\PDO::ATTR_ERRMODE),
            'ATTR_AUTOCOMMIT' => $pdo->getAttribute(\PDO::ATTR_AUTOCOMMIT),
            'ATTR_SERVER_VERSION' => $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION),
            'ATTR_CONNECTION_STATUS' => $pdo->getAttribute(\PDO::ATTR_CONNECTION_STATUS)
        ];

        // Intentar hacer un SELECT simple
        try {
            $test = $this->db->fetch("SELECT 1 as test");
            $results['select_test'] = $test;
        } catch (\Exception $e) {
            $results['select_test'] = [
                'error' => $e->getMessage()
            ];
        }

        // Verificar si podemos hacer BEGIN TRANSACTION
        try {
            if (!$this->db->inTransaction()) {
                $this->db->beginTransaction();
                $results['begin_transaction'] = 'success';
                
                // Hacer commit inmediato
                $this->db->commit();
                $results['commit'] = 'success';
            } else {
                $results['begin_transaction'] = 'already in transaction';
            }
        } catch (\Exception $e) {
            $results['begin_transaction'] = [
                'error' => $e->getMessage()
            ];
        }

        $this->success($results, 'Test de conexión completado');
    }
}