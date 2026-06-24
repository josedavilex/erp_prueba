<?php
/**
 * Controller: CashSession
 * ========================
 * Gestión de sesiones de caja con arqueo, gastos y reporte PDF
 */

namespace App\Controllers\Cash;

use App\Core\Controller;
use App\Models\CashSession;
use App\Models\CashRegister;

class CashSessionController extends Controller
{
    private CashSession $sessionModel;
    private CashRegister $registerModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->sessionModel = new CashSession($this->db);
        $this->registerModel = new CashRegister($this->db);
    }

    /**
     * Listar sesiones
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $sessions = $this->db->fetchAll(
            "SELECT cs.*, 
                    cr.name as register_name,
                    u.name as user_name,
                    b.name as branch_name
             FROM cash_sessions cs
             INNER JOIN cash_registers cr ON cs.cash_register_id = cr.id
             INNER JOIN branches b ON cr.branch_id = b.id
             INNER JOIN users u ON cs.user_id = u.id
             WHERE b.company_id = ?
             ORDER BY cs.opened_at DESC",
            [$user['company_id']]
        );

        $this->success($sessions, 'Sesiones de caja listadas');
    }

    /**
     * Obtener sesión por ID
     */
    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $session = $this->sessionModel->find($id);
        if (!$session) $this->error('Sesión no encontrada', 404);

        $this->success($session, 'Sesión encontrada');
    }

    /**
     * Aperturar caja
     */
    public function open(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();

        if (empty($data['cash_register_id']) || !isset($data['opening_amount'])) {
            $this->error('Caja registradora y monto de apertura son obligatorios', 422);
        }

        if ($this->sessionModel->isOpen($data['cash_register_id'])) {
            $this->error('Ya existe una sesión abierta para esta caja', 409);
        }

        $id = $this->sessionModel->create([
            'cash_register_id' => $data['cash_register_id'],
            'user_id' => $user['id'],
            'opening_amount' => $data['opening_amount'],
            'status' => 'open'
        ]);

        if ($id) {
            $session = $this->sessionModel->find($id);
            $this->success($session, 'Caja aperturada correctamente', 201);
        } else {
            $this->error('Error al aperturar la caja', 500);
        }
    }

    /**
     * Obtener datos para el arqueo (denominaciones predefinidas)
     * Ruta: api/cash/breakdown-defaults
     */
    public function getBreakdownDefaults(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $denominations = [
            ['value' => 200, 'type' => 'bill', 'label' => 'S/ 200'],
            ['value' => 100, 'type' => 'bill', 'label' => 'S/ 100'],
            ['value' => 50,  'type' => 'bill', 'label' => 'S/ 50'],
            ['value' => 20,  'type' => 'bill', 'label' => 'S/ 20'],
            ['value' => 10,  'type' => 'bill', 'label' => 'S/ 10'],
            ['value' => 5,   'type' => 'coin', 'label' => 'S/ 5'],
            ['value' => 2,   'type' => 'coin', 'label' => 'S/ 2'],
            ['value' => 1,   'type' => 'coin', 'label' => 'S/ 1'],
            ['value' => 0.50,'type' => 'coin', 'label' => 'S/ 0.50'],
            ['value' => 0.20,'type' => 'coin', 'label' => 'S/ 0.20'],
            ['value' => 0.10,'type' => 'coin', 'label' => 'S/ 0.10'],
        ];

        $this->success($denominations, 'Denominaciones predefinidas');
    }
}