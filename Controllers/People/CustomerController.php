<?php
declare(strict_types=1);

namespace App\Controllers\People;

use App\Core\Controller;
use App\Models\Customer;

class CustomerController extends Controller
{
    private Customer $customerModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->customerModel = new Customer($this->db);
    }

    public function index(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $customers = $this->customerModel->getByCompany($user['company_id']);
        $this->success($customers, 'Clientes listados correctamente');
    }

    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $customer = $this->customerModel->find($id);
        if (!$customer || $customer['company_id'] != $user['company_id']) {
            $this->error('Cliente no encontrado', 404);
        }
        $this->success($customer, 'Cliente encontrado');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $data = $this->input();
        if (empty($data['type']) || empty($data['document_type']) || empty($data['document_number']) || empty($data['name'])) {
            $this->error('Tipo, documento, número y nombre son obligatorios', 422);
        }
        if ($data['type'] !== 'customer') {
            $this->error('El tipo debe ser customer', 422);
        }
        $existing = $this->db->fetch(
            "SELECT id FROM people WHERE document_type = ? AND document_number = ? AND company_id = ?",
            [$data['document_type'], $data['document_number'], $user['company_id']]
        );
        if ($existing) {
            $this->error('Ya existe un cliente con ese documento', 409);
        }
        $customerId = $this->customerModel->create([
            'company_id' => $user['company_id'],
            'type' => 'customer',
            'document_type' => $data['document_type'],
            'document_number' => $data['document_number'],
            'name' => $data['name'],
            'address' => $data['address'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'credit_limit' => $data['credit_limit'] ?? 0,
            'status' => 'active',
            'created_by' => $user['id']
        ]);
        $customer = $this->customerModel->find($customerId);
        $this->success($customer, 'Cliente creado correctamente', 201);
    }

    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $customer = $this->customerModel->find($id);
        if (!$customer || $customer['company_id'] != $user['company_id']) {
            $this->error('Cliente no encontrado', 404);
        }
        $data = $this->input();
        if (isset($data['document_type']) && isset($data['document_number'])) {
            $existing = $this->db->fetch(
                "SELECT id FROM people WHERE document_type = ? AND document_number = ? AND company_id = ? AND id != ?",
                [$data['document_type'], $data['document_number'], $user['company_id'], $id]
            );
            if ($existing) {
                $this->error('Ya existe otro cliente con ese documento', 409);
            }
        }
        $this->customerModel->update($id, [
            'name' => $data['name'] ?? $customer['name'],
            'address' => $data['address'] ?? $customer['address'],
            'phone' => $data['phone'] ?? $customer['phone'],
            'email' => $data['email'] ?? $customer['email'],
            'credit_limit' => $data['credit_limit'] ?? $customer['credit_limit'],
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        $customer = $this->customerModel->find($id);
        $this->success($customer, 'Cliente actualizado correctamente');
    }

    public function search(string $query): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $customers = $this->customerModel->search($query, $user['company_id']);
        $this->success($customers, 'Búsqueda completada');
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
                // 🛡️ ERROR CONTROLADO: En lugar de fallar, devolvemos un mensaje amigable para el frontend
                if (strpos($curlError, 'Could not resolve host') !== false) {
                    $this->error('No se pudo conectar con el servicio externo. Verifique su conexión a Internet y la configuración de DNS de XAMPP.', 500);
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