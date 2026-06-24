<?php
/**
 * Controller: Credit
 * ===================
 * Gestión de créditos y cuentas por cobrar
 *
 * Tabla: accounts_receivable
 */

namespace App\Controllers\Credits;

use App\Core\Controller;
use App\Models\Credit;

class CreditController extends Controller
{
    private Credit $creditModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->creditModel = new Credit($this->db);
    }

    /**
     * Listar créditos
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $credits = $this->creditModel->getByCompany($user['company_id']);
        $this->success($credits, 'Créditos listados correctamente');
    }

    /**
     * Obtener créditos vencidos
     */
    public function getOverdue(): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $overdue = $this->creditModel->getOverdue($user['company_id']);
        $this->success($overdue, 'Créditos vencidos');
    }

    /**
     * Obtener crédito por ID
     */
    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $credit = $this->creditModel->find($id);
        if (!$credit) {
            $this->error('Crédito no encontrado', 404);
        }

        $this->success($credit, 'Crédito encontrado');
    }

    /**
     * Registrar pago de crédito
     */
    public function recordPayment(int $id): void
    {
        $user = $this->auth();
        if (!$user) {
            $this->error('No autorizado', 401);
        }

        $data = $this->input();

        if (empty($data['amount']) || $data['amount'] <= 0) {
            $this->error('Monto de pago inválido', 422);
        }

        $credit = $this->creditModel->find($id);
        if (!$credit) {
            $this->error('Crédito no encontrado', 404);
        }

        // 🛡️ CORRECCIÓN DE SEGURIDAD (IDOR): Validar que el crédito pertenezca a la empresa del usuario
        // Obtenemos el sale_id asociado al crédito para obtener la company_id de la venta
        $sale = $this->db->fetch("SELECT company_id FROM sales WHERE id = ?", [$credit['sale_id']]);
        if (!$sale || $sale['company_id'] != $user['company_id']) {
            $this->error('No autorizado para realizar pagos en este crédito', 403);
        }

        if ($credit['status'] === 'paid') {
            $this->error('El crédito ya está pagado', 400);
        }

        if ($this->creditModel->registerPayment($id, $data['amount'])) {
            $credit = $this->creditModel->find($id);
            $this->success($credit, 'Pago registrado correctamente');
        } else {
            $this->error('Error al registrar el pago', 500);
        }
    }
}