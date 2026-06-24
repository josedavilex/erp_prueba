<?php
declare(strict_types=1);

namespace App\Controllers\Users;

use App\Core\Controller;
use App\Models\User;

class UserController extends Controller
{
    private User $userModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->userModel = new User($this->db);
    }

    /**
     * Listar usuarios (Multiempresa para Super Admin)
     */
    public function index(): void
    {
        $authUser = $this->auth();
        if (!$authUser) {
            $this->error('No autorizado', 401);
        }

        // Si es Super Admin (role_id = 1), devolver TODOS los usuarios
        if ((int)$authUser['role_id'] === 1) {
            $users = $this->userModel->all();
        } else {
            // Usuario normal: solo los de su propia empresa
            $users = $this->userModel->getByCompany($authUser['company_id']);
        }

        $this->success($users, 'Usuarios listados correctamente');
    }

    public function show(int $id): void
    {
        $authUser = $this->auth();
        if (!$authUser) {
            $this->error('No autorizado', 401);
        }

        $userData = $this->userModel->find($id);
        if (!$userData) {
            $this->error('Usuario no encontrado', 404);
        }

        unset($userData['password']);
        
        $this->success($userData, 'Usuario encontrado');
    }

    public function store(): void
    {
        $authUser = $this->auth();
        if (!$authUser) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();

        if (empty($data['name']) || empty($data['email']) || empty($data['password'])) {
            $this->error('Nombre, email y contraseña son obligatorios', 422);
        }

        if ($this->userModel->emailExists($data['email'])) {
            $this->error('El email ya está registrado', 409);
        }

        // 🛠️ CORRECCIÓN: Si es Super Admin, permite elegir la empresa. Si no, usa la suya.
        $companyId = $data['company_id'] ?? $authUser['company_id'];
        if ((int)$authUser['role_id'] !== 1) {
            $companyId = $authUser['company_id'];
        }

        // Validar que la empresa exista (si se envió)
        if ($companyId) {
            $companyExists = $this->db->fetch("SELECT id FROM companies WHERE id = ?", [$companyId]);
            if (!$companyExists) {
                $this->error('La empresa seleccionada no existe', 422);
            }
        }

        $hashedPassword = password_hash($data['password'], PASSWORD_BCRYPT);

        $userId = $this->userModel->create([
            'company_id' => $companyId,
            'role_id' => $data['role_id'] ?? null,
            'default_branch_id' => $data['default_branch_id'] ?? null,
            'default_warehouse_id' => $data['default_warehouse_id'] ?? null,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $hashedPassword,
            'status' => $data['status'] ?? 'active',
            'can_edit_price' => $data['can_edit_price'] ?? 0
        ]);

        if ($userId) {
            $newUser = $this->userModel->find($userId);
            unset($newUser['password']);
            $this->success($newUser, 'Usuario creado correctamente', 201);
        } else {
            $this->error('Error al crear el usuario', 500);
        }
    }

    public function update(int $id): void
    {
        $authUser = $this->auth();
        if (!$authUser) {
            $this->error('No autorizado', 401);
        }

        $userData = $this->userModel->find($id);
        if (!$userData) {
            $this->error('Usuario no encontrado', 404);
        }

        // 🛡️ SEGURIDAD MULTIEMPRESA
        if ((int)$authUser['role_id'] !== 1 && $userData['company_id'] != $authUser['company_id']) {
            $this->error('No tienes permiso para editar este usuario', 403);
        }

        $data = $this->input();

        if (!empty($data['email']) && $data['email'] !== $userData['email']) {
            if ($this->userModel->emailExists($data['email'], $id)) {
                $this->error('El email ya está registrado', 409);
            }
        }

        $updateData = [
            'name' => $data['name'] ?? $userData['name'],
            'role_id' => $data['role_id'] ?? $userData['role_id'],
            'default_branch_id' => $data['default_branch_id'] ?? $userData['default_branch_id'],
            'default_warehouse_id' => $data['default_warehouse_id'] ?? $userData['default_warehouse_id'],
            'status' => $data['status'] ?? $userData['status'],
            'can_edit_price' => $data['can_edit_price'] ?? $userData['can_edit_price'],
            'updated_at' => date('Y-m-d H:i:s')
        ];

        // Solo Super Admin puede cambiar la empresa
        if ((int)$authUser['role_id'] === 1 && isset($data['company_id'])) {
            $updateData['company_id'] = $data['company_id'];
        }

        if (!empty($data['email']) && $data['email'] !== $userData['email']) {
            $updateData['email'] = $data['email'];
        }

        if ($this->userModel->update($id, $updateData)) {
            $updatedUser = $this->userModel->find($id);
            unset($updatedUser['password']);
            $this->success($updatedUser, 'Usuario actualizado correctamente');
        } else {
            $this->error('Error al actualizar el usuario', 500);
        }
    }

    public function changePassword(int $id): void
    {
        $authUser = $this->auth();
        if (!$authUser) {
            $this->error('No autorizado', 401);
        }

        $userData = $this->userModel->find($id);
        if (!$userData) {
            $this->error('Usuario no encontrado', 404);
        }

        if ((int)$authUser['role_id'] !== 1 && $userData['company_id'] != $authUser['company_id']) {
            $this->error('No tienes permiso para cambiar la contraseña de este usuario', 403);
        }

        $data = $this->input();

        if (empty($data['current_password']) || empty($data['new_password'])) {
            $this->error('Contraseña actual y nueva contraseña son obligatorias', 422);
        }

        if (!password_verify($data['current_password'], $userData['password'])) {
            $this->error('Contraseña actual incorrecta', 400);
        }

        if (strlen($data['new_password']) < 6) {
            $this->error('La nueva contraseña debe tener al menos 6 caracteres', 422);
        }

        $hashedPassword = password_hash($data['new_password'], PASSWORD_BCRYPT);

        if ($this->userModel->updatePassword($id, $hashedPassword)) {
            $this->userModel->invalidateAllSessions($id);
            $this->success(null, 'Contraseña actualizada correctamente. Todos los dispositivos han sido desconectados.');
        } else {
            $this->error('Error al actualizar la contraseña', 500);
        }
    }

    public function destroy(int $id): void
    {
        $authUser = $this->auth();
        if (!$authUser) {
            $this->error('No autorizado', 401);
        }

        if ($id === $authUser['id']) {
            $this->error('No puedes eliminar tu propio usuario', 400);
        }

        $userData = $this->userModel->find($id);
        if (!$userData) {
            $this->error('Usuario no encontrado', 404);
        }

        if ((int)$authUser['role_id'] !== 1 && $userData['company_id'] != $authUser['company_id']) {
            $this->error('No tienes permiso para eliminar este usuario', 403);
        }

        if ($this->userModel->delete($id)) {
            $this->success(null, 'Usuario eliminado correctamente');
        } else {
            $this->error('Error al eliminar el usuario', 500);
        }
    }
}