<?php
declare(strict_types=1);

namespace App\Controllers\Products;

use App\Core\Controller;
use App\Models\UnitMeasure;

class UnitMeasureController extends Controller
{
    private readonly UnitMeasure $unitModel;

    public function __construct(\App\Core\Application $app)
    {
        parent::__construct($app);
        $this->unitModel = new UnitMeasure($this->db);
    }

    /**
     * Listar unidades de medida
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $units = $this->unitModel->getByCompany($user['company_id']);
        $this->success($units, 'Unidades de medida listadas');
    }

    /**
     * Obtener unidad por ID
     */
    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $unit = $this->unitModel->find($id);

        if (!$unit || (int) $unit['company_id'] !== $user['company_id']) {
            $this->error('Unidad no encontrada', 404);
        }

        $this->success($unit, 'Unidad encontrada');
    }

    /**
     * Crear unidad de medida
     */
    public function store(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();

        if (empty($data['name']) || empty($data['sunat_code'])) {
            $this->error('Nombre y código SUNAT son obligatorios', 422);
        }

        // Verificar duplicado
        $existing = $this->unitModel->findByName($user['company_id'], $data['name']);
        if ($existing) {
            $this->error('Ya existe una unidad con ese nombre', 409);
        }

        $id = $this->unitModel->create([
            'company_id' => $user['company_id'],
            'name' => $data['name'],
            'sunat_code' => strtoupper($data['sunat_code'])
        ]);

        $unit = $this->unitModel->find($id);
        $this->success($unit, 'Unidad de medida creada', 201);
    }

    /**
     * Actualizar unidad
     */
    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $unit = $this->unitModel->find($id);

        if (!$unit || (int) $unit['company_id'] !== $user['company_id']) {
            $this->error('Unidad no encontrada', 404);
        }

        $data = $this->input();

        if (!empty($data['name'])) {
            $existing = $this->unitModel->findByName($user['company_id'], $data['name']);
            if ($existing && (int) $existing['id'] !== $id) {
                $this->error('Ya existe una unidad con ese nombre', 409);
            }
        }

        $updateData = [];
        if (!empty($data['name'])) $updateData['name'] = $data['name'];
        if (!empty($data['sunat_code'])) $updateData['sunat_code'] = strtoupper($data['sunat_code']);

        if (empty($updateData)) {
            $this->error('No hay datos para actualizar', 422);
        }

        $this->unitModel->update($id, $updateData);
        $unit = $this->unitModel->find($id);
        $this->success($unit, 'Unidad actualizada correctamente');
    }

    /**
     * Eliminar unidad
     */
    public function destroy(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $unit = $this->unitModel->find($id);

        if (!$unit || (int) $unit['company_id'] !== $user['company_id']) {
            $this->error('Unidad no encontrada', 404);
        }

        if ($this->unitModel->isUsedAsBaseUnit($id)) {
            $this->error('No se puede eliminar: está en uso como unidad base de productos', 400);
        }

        if ($this->unitModel->isUsedInEquivalencies($id)) {
            $this->error('No se puede eliminar: está en uso en equivalencias', 400);
        }

        $this->unitModel->delete($id);
        $this->success(null, 'Unidad eliminada correctamente');
    }
}