<?php
/**
 * Controller: CashRegister
 * =========================
 * Gestión de cajas registradoras
 */

namespace App\Controllers\Cash;

use App\Core\Controller;
use App\Models\CashRegister;

class CashRegisterController extends Controller
{
    private CashRegister $cashRegisterModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->cashRegisterModel = new CashRegister($this->db);
    }

    /**
     * Listar cajas
     */
    public function index(): void
    {
        $user = $this->auth();
        
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $branchId = $this->input('branch_id');
        
        if (!$branchId) {
            $branchId = $user['default_branch_id'] ?? null;
        }

        if (!$branchId) {
            $this->error('branch_id es obligatorio', 422);
        }

        $registers = $this->cashRegisterModel->getByBranch($branchId);

        $this->success($registers, 'Cajas listadas correctamente');
    }

    /**
     * Crear caja
     */
    public function store(): void
    {
        $user = $this->auth();
        
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();

        if (empty($data['branch_id']) || empty($data['name'])) {
            $this->error('Sucursal y nombre son obligatorios', 422);
        }

        $id = $this->cashRegisterModel->create([
            'branch_id' => $data['branch_id'],
            'name' => $data['name'],
            'status' => $data['status'] ?? 'active'
        ]);

        if ($id) {
            $register = $this->cashRegisterModel->find($id);
            $this->success($register, 'Caja creada correctamente', 201);
        } else {
            $this->error('Error al crear la caja', 500);
        }
    }
}