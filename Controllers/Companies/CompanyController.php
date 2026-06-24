<?php
/**
 * Controller: Companies
 * ======================
 * CRUD de empresas
 * 
 * SEGURIDAD: Solo Super Admin (role_id = 1) puede ver todas las empresas.
 * Usuarios normales solo ven su propia empresa y no saben que existen otras.
 */

namespace App\Controllers\Companies;

use App\Core\Controller;
use App\Models\Company;

class CompanyController extends Controller
{
    private Company $companyModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->companyModel = new Company($this->db);
    }

    /**
     * Listar todas las empresas (Solo Super Admin)
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        // Si es Super Admin (role_id = 1), devuelve todas.
        if ((int)$user['role_id'] === 1) {
            $companies = $this->companyModel->all();
        } else {
            // Usuario normal: devuelve solo su propia empresa.
            $company = $this->companyModel->find($user['company_id']);
            $companies = $company ? [$company] : [];
        }

        $this->success($companies, 'Empresas listadas correctamente');
    }

    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $company = $this->companyModel->find($id);
        if (!$company) {
            $this->error('Empresa no encontrada', 404);
        }

        // Seguridad: Si no es Super Admin, solo puede ver su propia empresa.
        if ((int)$user['role_id'] !== 1 && (int)$company['id'] !== (int)$user['company_id']) {
            $this->error('No autorizado para ver esta empresa', 403);
        }

        $this->success($company, 'Empresa encontrada');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user || (int)$user['role_id'] !== 1) {
            $this->error('Solo el Super Administrador puede crear empresas', 403);
        }

        $data = $this->input();
        if (empty($data['ruc']) || empty($data['business_name'])) {
            $this->error('RUC y razón social son obligatorios', 422);
        }

        $data['uuid'] = $this->generateUuid();
        $id = $this->companyModel->create($data);

        if ($id) {
            $company = $this->companyModel->find($id);
            $this->success($company, 'Empresa creada correctamente', 201);
        } else {
            $this->error('Error al crear la empresa', 500);
        }
    }

    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user || (int)$user['role_id'] !== 1) {
            $this->error('Solo el Super Administrador puede actualizar empresas', 403);
        }

        $company = $this->companyModel->find($id);
        if (!$company) {
            $this->error('Empresa no encontrada', 404);
        }

        $data = $this->input();
        unset($data['uuid']);

        if ($this->companyModel->update($id, $data)) {
            $company = $this->companyModel->find($id);
            $this->success($company, 'Empresa actualizada correctamente');
        } else {
            $this->error('Error al actualizar la empresa', 500);
        }
    }

    public function destroy(int $id): void
    {
        $user = $this->auth();
        if (!$user || (int)$user['role_id'] !== 1) {
            $this->error('Solo el Super Administrador puede eliminar empresas', 403);
        }

        $company = $this->companyModel->find($id);
        if (!$company) {
            $this->error('Empresa no encontrada', 404);
        }

        if ($this->companyModel->delete($id)) {
            $this->success(null, 'Empresa eliminada correctamente');
        } else {
            $this->error('Error al eliminar la empresa', 500);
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