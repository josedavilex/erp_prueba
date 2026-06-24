<?php
/**
 * Controller: Role
 * =================
 * CRUD de roles
 */

namespace App\Controllers\Users;

use App\Core\Controller;
use App\Core\Model;

class RoleController extends Controller
{
    private Model $roleModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->roleModel = new Model($this->db);
        $this->roleModel->setTable('roles');
    }

    /**
     * Listar roles
     * GET /api/roles?company_id=1
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        // Si es Super Admin, permitir filtrar por company_id enviado desde el frontend
        $companyId = $_GET['company_id'] ?? null;

        // Validar que el company_id pertenezca al usuario si no es Super Admin
        if ((int)$user['role_id'] !== 1) {
            $companyId = $user['company_id'];
        }

        if (!$companyId) {
            $companyId = $user['company_id'];
        }

        // Usar el método where del modelo base (debe existir en Core/Model)
        $roles = $this->roleModel->where(['company_id' => $companyId]);

        $this->success($roles, 'Roles listados correctamente');
    }

    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $role = $this->roleModel->find($id);
        if (!$role) {
            $this->error('Rol no encontrado', 404);
        }

        $this->success($role, 'Rol encontrado');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();
        if (empty($data['name'])) {
            $this->error('El nombre del rol es obligatorio', 422);
        }

        $data['company_id'] = $user['company_id'];

        $id = $this->roleModel->create($data);
        if ($id) {
            $role = $this->roleModel->find($id);
            $this->success($role, 'Rol creado correctamente', 201);
        } else {
            $this->error('Error al crear el rol', 500);
        }
    }

    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $role = $this->roleModel->find($id);
        if (!$role) {
            $this->error('Rol no encontrado', 404);
        }

        $data = $this->input();
        unset($data['company_id']);

        if ($this->roleModel->update($id, $data)) {
            $role = $this->roleModel->find($id);
            $this->success($role, 'Rol actualizado correctamente');
        } else {
            $this->error('Error al actualizar el rol', 500);
        }
    }
}