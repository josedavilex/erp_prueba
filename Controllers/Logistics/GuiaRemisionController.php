<?php
declare(strict_types=1);

namespace App\Controllers\Logistics;

use App\Core\Controller;
use App\Models\GuiaRemision;
use App\Models\GuiaRemisionItem;
use App\Models\Product;

class GuiaRemisionController extends Controller
{
    private GuiaRemision $guiaModel;
    private GuiaRemisionItem $itemModel;
    private Product $productModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->guiaModel = new GuiaRemision($this->db);
        $this->itemModel = new GuiaRemisionItem($this->db);
        $this->productModel = new Product($this->db);
    }

    public function index(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $guias = $this->guiaModel->getByCompany($user['company_id']);
        $this->success($guias, 'Guías de remisión listadas');
    }

    public function show($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id;

        $guia = $this->guiaModel->findWithItems($id);
        if (!$guia || $guia['company_id'] != $user['company_id']) {
            $this->error('Guía no encontrada', 404);
        }
        $this->success($guia, 'Guía de remisión encontrada');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();

        if (empty($data['items']) || !is_array($data['items'])) {
            $this->error('Se requieren items en la guía', 422);
        }

        $this->db->beginTransaction();
        try {
            $guiaId = $this->guiaModel->create([
                'company_id' => $user['company_id'],
                'branch_id' => $data['branch_id'] ?? $user['default_branch_id'],
                'origin_warehouse_id' => $data['origin_warehouse_id'] ?? null,
                'dest_warehouse_id' => $data['dest_warehouse_id'] ?? null,
                'sale_id' => $data['sale_id'] ?? null,
                'transportista' => $data['transportista'] ?? null,
                'vehiculo' => $data['vehiculo'] ?? null,
                'conductor' => $data['conductor'] ?? null,
                'tipo_traslado' => $data['tipo_traslado'] ?? 'otro',
                'fecha_traslado' => $data['fecha_traslado'] ?? date('Y-m-d H:i:s'),
                'motivo' => $data['motivo'] ?? '',
                'status' => 'emitido',
                'created_by' => $user['id']
            ]);

            foreach ($data['items'] as $item) {
                $this->itemModel->create([
                    'guia_id' => $guiaId,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_id' => $item['unit_id'],
                    'notes' => $item['notes'] ?? null
                ]);
            }

            $this->db->commit();
            $this->success(['id' => $guiaId], 'Guía de remisión creada exitosamente', 201);
        } catch (\Exception $e) {
            $this->db->rollback();
            $this->error('Error al crear guía: ' . $e->getMessage(), 500);
        }
    }

    public function update($id): void
    {
        $this->error('Método update no implementado en esta versión', 501);
    }

    public function destroy($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id;

        $guia = $this->guiaModel->find($id);
        if (!$guia || $guia['company_id'] != $user['company_id']) {
            $this->error('Guía no encontrada', 404);
        }

        $this->guiaModel->delete($id);
        $this->itemModel->deleteByGuia($id);

        $this->success(null, 'Guía de remisión eliminada');
    }
}