<?php
declare(strict_types=1);

namespace App\Controllers\Products;

use App\Core\Controller;
use App\Services\EquivalencyService;

class ProductEquivalencyController extends Controller
{
    private EquivalencyService $equivalencyService;

    public function __construct($app)
    {
        parent::__construct($app);
        // 🛑 CORRECCIÓN CRÍTICA: Inyectar la app para que el servicio funcione correctamente en el enrutador
        $this->equivalencyService = new EquivalencyService($app);
    }

    public function index(int $productId): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        try {
            $equivalencies = $this->equivalencyService->getProductEquivalencies($productId);
            $this->success($equivalencies, 'Equivalencias listadas');
        } catch (\Exception $e) {
            $this->error($e->getMessage(), 404);
        }
    }

    public function bulk(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $ids = $_GET['ids'] ?? '';
        if (empty($ids)) {
            $this->success([], 'No se proporcionaron IDs');
            return;
        }

        $productIds = array_map('intval', explode(',', $ids));
        $results = [];

        foreach ($productIds as $productId) {
            try {
                $results[] = $this->equivalencyService->getProductEquivalencies($productId);
            } catch (\Exception $e) {
                continue;
            }
        }

        $this->success($results, 'Equivalencias bulk listadas');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();

        $required = ['product_id', 'alternative_unit_id', 'conversion_factor'];
        foreach ($required as $field) {
            if (!isset($data[$field])) {
                $this->error("El campo {$field} es obligatorio", 422);
            }
        }

        try {
            $equivalency = $this->equivalencyService->createEquivalency(
                (int) $data['product_id'],
                (int) $data['alternative_unit_id'],
                (float) $data['conversion_factor'],
                $data['barcode'] ?? null,
                (float) ($data['retail_price'] ?? 0),
                (float) ($data['wholesale_price'] ?? 0),
                (float) ($data['credit_price'] ?? 0),
                $user['id'],
                $user['company_id']
            );

            $this->success($equivalency, 'Equivalencia creada correctamente', 201);
        } catch (\Exception $e) {
            $this->error($e->getMessage(), 400);
        }
    }

    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();

        if (!isset($data['conversion_factor'])) {
            $this->error('El factor de conversión es obligatorio', 422);
        }

        try {
            $equivalency = $this->equivalencyService->updateEquivalency(
                $id,
                (float) $data['conversion_factor'],
                $data['barcode'] ?? null,
                (float) ($data['retail_price'] ?? 0),
                (float) ($data['wholesale_price'] ?? 0),
                (float) ($data['credit_price'] ?? 0),
                $user['id'],
                $user['company_id']
            );

            $this->success($equivalency, 'Equivalencia actualizada correctamente');
        } catch (\Exception $e) {
            $this->error($e->getMessage(), 400);
        }
    }

    public function destroy(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        try {
            $this->equivalencyService->deactivate($id);
            $this->success(null, 'Equivalencia desactivada correctamente');
        } catch (\Exception $e) {
            $this->error($e->getMessage(), 400);
        }
    }

    public function searchByBarcode(string $barcode): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $result = $this->equivalencyService->findByBarcode($barcode);

        if (!$result) {
            $this->error('Producto no encontrado', 404);
        }

        $this->success($result, 'Producto encontrado');
    }

    public function getStockInAllUnits(int $productId): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $warehouseId = $this->input('warehouse_id');
        if (!$warehouseId) {
            $warehouseId = $user['default_warehouse_id'] ?? null;
        }

        if (!$warehouseId) {
            $this->error('warehouse_id es obligatorio', 422);
        }

        try {
            $stock = $this->equivalencyService->getStockInAllUnits($productId, (int) $warehouseId);
            $this->success($stock, 'Stock en todas las unidades');
        } catch (\Exception $e) {
            $this->error($e->getMessage(), 404);
        }
    }

    public function getFactorHistory(int $productId): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $history = $this->equivalencyService->getFactorHistory($productId);
        $this->success($history, 'Historial de factores');
    }
}