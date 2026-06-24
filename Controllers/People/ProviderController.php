<?php
declare(strict_types=1);

namespace App\Controllers\People;

use App\Core\Controller;
use App\Models\People;

/**
 * Controller: Provider
 * =====================
 * CRUD de proveedores
 * BD REAL: Tabla `people` con type='supplier'
 */
class ProviderController extends Controller
{
    private People $peopleModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->peopleModel = new People($this->db);
    }

    public function index(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $providers = $this->peopleModel->getSuppliers($user['company_id']);
        $this->success($providers, 'Proveedores listados correctamente');
    }

    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $provider = $this->peopleModel->find($id);
        if (!$provider || $provider['company_id'] != $user['company_id']) {
            $this->error('Proveedor no encontrado', 404);
        }
        $this->success($provider, 'Proveedor encontrado');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $data = $this->input();

        if (empty($data['name']) || empty($data['document_type']) || empty($data['document_number'])) {
            $this->error('Nombre, tipo y número de documento son obligatorios', 422);
        }

        $existing = $this->peopleModel->findByDocument(
            $user['company_id'],
            $data['document_type'],
            $data['document_number']
        );

        if ($existing) {
            $this->error('Ya existe un proveedor con ese documento', 409);
        }

        $data['company_id'] = $user['company_id'];
        $data['type']       = 'supplier';
        $data['created_by'] = $user['id'];
        $data['status']     = $data['status'] ?? 'active';

        $id = $this->peopleModel->create($data);

        if ($id) {
            $provider = $this->peopleModel->find($id);
            $this->success($provider, 'Proveedor creado correctamente', 201);
        } else {
            $this->error('Error al crear el proveedor', 500);
        }
    }

    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $provider = $this->peopleModel->find($id);
        if (!$provider || $provider['company_id'] != $user['company_id']) {
            $this->error('Proveedor no encontrado', 404);
        }

        $data = $this->input();

        if (!empty($data['document_type']) && !empty($data['document_number'])) {
            $existing = $this->peopleModel->findByDocument(
                $user['company_id'],
                $data['document_type'],
                $data['document_number']
            );

            if ($existing && $existing['id'] != $id) {
                $this->error('Ya existe un proveedor con ese documento', 409);
            }
        }

        unset($data['company_id'], $data['type'], $data['created_by']);

        if ($this->peopleModel->update($id, $data)) {
            $provider = $this->peopleModel->find($id);
            $this->success($provider, 'Proveedor actualizado correctamente');
        } else {
            $this->error('Error al actualizar el proveedor', 500);
        }
    }

    public function destroy(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $provider = $this->peopleModel->find($id);
        if (!$provider || $provider['company_id'] != $user['company_id']) {
            $this->error('Proveedor no encontrado', 404);
        }

        $purchasesCount = $this->db->fetch(
            "SELECT COUNT(*) as total FROM purchases WHERE supplier_id = ?",
            [$id]
        );

        if ((int) ($purchasesCount['total'] ?? 0) > 0) {
            $this->error('No se puede eliminar: tiene compras asociadas', 400);
        }

        if ($this->peopleModel->delete($id)) {
            $this->success(null, 'Proveedor eliminado correctamente');
        } else {
            $this->error('Error al eliminar el proveedor', 500);
        }
    }

    public function search(string $query): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        
        $providers = $this->db->fetchAll(
            "SELECT p.* FROM people p
             WHERE p.company_id = ?
             AND p.type IN ('supplier', 'both')
             AND (p.name LIKE ? OR p.document_number LIKE ? OR p.phone LIKE ?)
             LIMIT 50",
            [$user['company_id'], "%{$query}%", "%{$query}%", "%{$query}%"]
        );

        $this->success($providers, 'Búsqueda completada');
    }

    public function searchDocument(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();

        if (empty($data['document_type']) || empty($data['document_number'])) {
            $this->error('Tipo y número de documento son obligatorios', 422);
        }

        $docType = $data['document_type'];
        $docNum = $data['document_number'];
        $apiUrl = '';

        if ($docType === 'DNI') {
            $apiUrl = "https://dniruc.apis.net.pe/v1/dni?numero={$docNum}";
        } elseif ($docType === 'RUC') {
            $apiUrl = "https://dniruc.apis.net.pe/v1/ruc?numero={$docNum}";
        } else {
            $this->success(['name' => '', 'address' => ''], 'Documento no soportado para búsqueda automática');
            return;
        }

        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $apiUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            curl_setopt($ch, CURLOPT_USERAGENT, 'ERP-TUMI/1.0');
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($curlError) {
                // 🛑 MENSAJE MEJORADO PARA ERRORES DE DNS
                if (strpos($curlError, 'Could not resolve host') !== false) {
                    $this->error('No se pudo resolver el host de la API externa (dniruc.apis.net.pe). Verifique que su servidor XAMPP tenga conexión a Internet y que la configuración DNS de Windows esté funcionando correctamente.', 500);
                } else {
                    $this->error('Error de conexión con la API externa: ' . $curlError, 500);
                }
                return;
            }

            if ($httpCode === 200 && $response) {
                $result = json_decode($response, true);

                if ($docType === 'DNI' && isset($result['nombres'])) {
                    $this->success([
                        'name' => trim($result['nombres'] . ' ' . ($result['apellidoPaterno'] ?? '') . ' ' . ($result['apellidoMaterno'] ?? '')),
                        'address' => $result['direccion'] ?? ''
                    ]);
                } elseif ($docType === 'RUC' && isset($result['razonSocial'])) {
                    $this->success([
                        'name' => $result['razonSocial'],
                        'address' => $result['direccion'] ?? $result['direccionCompleta'] ?? ''
                    ]);
                } else {
                    $this->success(['name' => '', 'address' => ''], 'No se encontraron datos en el servicio externo para este documento');
                }
            } else {
                $this->error("La API externa respondió con el código {$httpCode}. Verifique el número de documento.", 400);
            }
        } catch (\Exception $e) {
            $this->error('Error interno al conectar con el servicio externo: ' . $e->getMessage(), 500);
        }
    }
}