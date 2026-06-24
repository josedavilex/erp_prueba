<?php
/**
 * Controller: Permission
 * =======================
 * Listar permisos del sistema
 */

namespace App\Controllers\Users;

use App\Core\Controller;
use App\Core\Model;

class PermissionController extends Controller
{
    private Model $permissionModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->permissionModel = new Model($this->db);
        $this->permissionModel->setTable('permissions');
    }

    /**
     * Listar todos los permisos
     */
    public function index(): void
    {
        $user = $this->auth();
        
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $permissions = $this->permissionModel->all([], 'module ASC, action ASC');
        $this->success($permissions, 'Permisos listados correctamente');
    }
}