<?php
/**
 * Controller: Branch
 * ===================
 * CRUD de sucursales
 */

namespace App\Controllers\Branches;

use App\Core\Controller;
use App\Models\Branch;

class BranchController extends Controller
{
    private Branch $branchModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->branchModel = new Branch($this->db);
    }

    /**
     * Listar sucursales (filtro por empresa)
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

        $branches = $this->branchModel->getByCompany($companyId);
        $this->success($branches, 'Sucursales listadas correctamente');
    }

    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $branch = $this->branchModel->find($id);
        if (!$branch || $branch['company_id'] != $user['company_id']) {
            $this->error('Sucursal no encontrada', 404);
        }

        $this->success($branch, 'Sucursal encontrada');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();

        if (empty($data['name'])) {
            $this->error('El nombre de la sucursal es obligatorio', 422);
        }

        $data['company_id'] = $user['company_id'];
        $data['uuid'] = $this->generateUuid();

        $id = $this->branchModel->create($data);

        if ($id) {
            $branch = $this->branchModel->find($id);
            $this->success($branch, 'Sucursal creada correctamente', 201);
        } else {
            $this->error('Error al crear la sucursal', 500);
        }
    }

    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $branch = $this->branchModel->find($id);
        if (!$branch || $branch['company_id'] != $user['company_id']) {
            $this->error('Sucursal no encontrada', 404);
        }

        $data = $this->input();
        unset($data['uuid'], $data['company_id']);

        if ($this->branchModel->update($id, $data)) {
            $branch = $this->branchModel->find($id);
            $this->success($branch, 'Sucursal actualizada correctamente');
        } else {
            $this->error('Error al actualizar la sucursal', 500);
        }
    }

    public function destroy(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $branch = $this->branchModel->find($id);
        if (!$branch || $branch['company_id'] != $user['company_id']) {
            $this->error('Sucursal no encontrada', 404);
        }

        if ($branch['is_main']) {
            $this->error('No se puede eliminar la sucursal principal', 400);
        }

        if ($this->branchModel->delete($id)) {
            $this->success(null, 'Sucursal eliminada correctamente');
        } else {
            $this->error('Error al eliminar la sucursal', 500);
        }
    }

    public function getWarehouses(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $branch = $this->branchModel->find($id);
        if (!$branch || $branch['company_id'] != $user['company_id']) {
            $this->error('Sucursal no encontrada', 404);
        }

        $warehouses = $this->branchModel->getWarehouses($id);
        $this->success($warehouses, 'Almacenes de la sucursal');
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