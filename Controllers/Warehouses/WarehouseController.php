<?php
/**
 * Controller: Warehouse
 * ======================
 * CRUD de almacenes
 */

namespace App\Controllers\Warehouses;

use App\Core\Controller;
use App\Models\Warehouse;

class WarehouseController extends Controller
{
    private Warehouse $warehouseModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->warehouseModel = new Warehouse($this->db);
    }

    /**
     * Listar almacenes (filtro por empresa)
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $companyId = $_GET['company_id'] ?? null;
        if ((int)$user['role_id'] !== 1) {
            $companyId = $user['company_id'];
        }

        if (!$companyId) {
            $companyId = $user['company_id'];
        }

        $warehouses = $this->warehouseModel->getByCompany($companyId);
        $this->success($warehouses, 'Almacenes listados correctamente');
    }

    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $warehouse = $this->warehouseModel->find($id);
        if (!$warehouse || $warehouse['company_id'] != $user['company_id']) {
            $this->error('Almacén no encontrado', 404);
        }

        $this->success($warehouse, 'Almacén encontrado');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();

        if (empty($data['name'])) {
            $this->error('El nombre del almacén es obligatorio', 422);
        }

        $data['company_id'] = $user['company_id'];
        $data['uuid'] = $this->generateUuid();

        $id = $this->warehouseModel->create($data);

        if ($id) {
            $warehouse = $this->warehouseModel->find($id);
            $this->success($warehouse, 'Almacén creado correctamente', 201);
        } else {
            $this->error('Error al crear el almacén', 500);
        }
    }

    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $warehouse = $this->warehouseModel->find($id);
        if (!$warehouse || $warehouse['company_id'] != $user['company_id']) {
            $this->error('Almacén no encontrado', 404);
        }

        $data = $this->input();
        unset($data['uuid'], $data['company_id']);

        if ($this->warehouseModel->update($id, $data)) {
            $warehouse = $this->warehouseModel->find($id);
            $this->success($warehouse, 'Almacén actualizado correctamente');
        } else {
            $this->error('Error al actualizar el almacén', 500);
        }
    }

    public function destroy(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $warehouse = $this->warehouseModel->find($id);
        if (!$warehouse || $warehouse['company_id'] != $user['company_id']) {
            $this->error('Almacén no encontrado', 404);
        }

        if ($this->warehouseModel->delete($id)) {
            $this->success(null, 'Almacén eliminado correctamente');
        } else {
            $this->error('Error al eliminar el almacén', 500);
        }
    }

    private function generateUuid(): string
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