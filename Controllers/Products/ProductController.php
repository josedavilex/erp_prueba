<?php
/**
 * Controller: Product
 * ====================
 * Gestión de productos
 * 
 * CORREGIDO: Manejo robusto de datos NULL para evitar errores 500.
 */
namespace App\Controllers\Products;

use App\Core\Controller;
use App\Models\Product;

class ProductController extends Controller
{
    private Product $productModel;

    public function __construct($app)
    {
        parent::__construct($app);
        $this->productModel = new Product($this->db);
    }

    public function index(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $products = $this->productModel->getByCompany($user['company_id']);
        $warehouseId = $user['default_warehouse_id'] ?? null;
        if ($warehouseId) {
            foreach ($products as &$product) {
                $stock = $this->productModel->getStock($product['id'], $warehouseId);
                $product['stock_official'] = $stock ? (float) $stock['stock_official'] : 0;
                $product['stock_internal'] = $stock ? (float) $stock['stock_internal'] : 0;
            }
        } else {
            foreach ($products as &$product) {
                $product['stock_official'] = 0;
                $product['stock_internal'] = 0;
            }
        }
        $this->success($products, 'Productos listados correctamente');
    }

    public function show($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id; // 🛑 CORRECCIÓN: Cast a entero por strict_types
        $product = $this->productModel->findWithDetails($id);
        if (!$product || $product['company_id'] != $user['company_id']) {
            $this->error('Producto no encontrado', 404);
        }
        $this->success($product, 'Producto encontrado');
    }

    public function findByBarcode(string $barcode): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $product = $this->productModel->findByBarcode($barcode);
        if (!$product || $product['company_id'] != $user['company_id']) {
            $this->error('Producto no encontrado', 404);
        }
        $this->success($product, 'Producto encontrado');
    }

    public function search(string $query): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $products = $this->productModel->search($query, $user['company_id']);
        $this->success($products, 'Búsqueda completada');
    }

    public function getStock($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id; // 🛑 CORRECCIÓN: Cast a entero por strict_types
        $warehouseId = $_GET['warehouse_id'] ?? null;
        if (!$warehouseId) {
            $warehouseId = $user['default_warehouse_id'] ?? null;
        }
        if (!$warehouseId) {
            $this->error('warehouse_id es obligatorio', 422);
        }
        $product = $this->productModel->find($id);
        if (!$product || $product['company_id'] != $user['company_id']) {
            $this->error('Producto no encontrado', 404);
        }
        $stock = $this->productModel->getStock($id, (int)$warehouseId);
        $this->success($stock, 'Stock del producto');
    }

    public function getPrices($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id; // 🛑 CORRECCIÓN: Cast a entero por strict_types
        $product = $this->productModel->find($id);
        if (!$product || $product['company_id'] != $user['company_id']) {
            $this->error('Producto no encontrado', 404);
        }
        $prices = $this->productModel->getPrices($id);
        $this->success($prices, 'Precios del producto');
    }

    public function store(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $data = $this->input();
        if (empty($data['name']) || empty($data['sku'])) {
            $this->error('Nombre y SKU son obligatorios', 422);
        }
        $this->db->beginTransaction();
        try {
            $productId = $this->productModel->create([
                'company_id' => $user['company_id'],
                'category_id' => $data['category_id'] ?? null,
                'base_unit_id' => $data['base_unit_id'] ?? null,
                'product_type' => $data['product_type'] ?? 'goods',
                'name' => $data['name'],
                'sku' => $data['sku'],
                'barcode' => $data['barcode'] ?? null,
                'fiscal_cost' => $data['fiscal_cost'] ?? 0,
                'internal_cost' => $data['internal_cost'] ?? 0,
                'stock_min' => $data['stock_min'] ?? 0,
                'stock_max' => $data['stock_max'] ?? 0,
                'status' => $data['status'] ?? 'active',
                'created_by' => $user['id'],
                'updated_by' => $user['id']
            ]);
            if (isset($data['prices'])) {
                $this->db->insert(
                    "INSERT INTO product_prices (product_id, purchase_price, retail_price, wholesale_price, credit_price)
                     VALUES (?, ?, ?, ?, ?)",
                    [
                        $productId,
                        (float)($data['prices']['purchase_price'] ?? 0),
                        (float)($data['prices']['retail_price'] ?? 0),
                        (float)($data['prices']['wholesale_price'] ?? 0),
                        (float)($data['prices']['credit_price'] ?? 0)
                    ]
                );
            }
            $this->db->commit();
            $product = $this->productModel->find($productId);
            $this->success($product, 'Producto creado correctamente', 201);
        } catch (\Throwable $e) {
            $this->db->rollback();
            log_error('Error al crear producto: ' . $e->getMessage());
            $this->error('Error al crear el producto: ' . $e->getMessage(), 500);
        }
    }

    public function update($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id; // 🛑 CORRECCIÓN: Cast a entero por strict_types
        $product = $this->productModel->find($id);
        if (!$product || $product['company_id'] != $user['company_id']) {
            $this->error('Producto no encontrado', 404);
        }
        $data = $this->input();
        $updateData = [];
        if (isset($data['name'])) $updateData['name'] = $data['name'];
        if (isset($data['sku'])) $updateData['sku'] = $data['sku'];
        if (isset($data['barcode'])) $updateData['barcode'] = $data['barcode'];
        if (isset($data['category_id'])) $updateData['category_id'] = $data['category_id'];
        if (isset($data['base_unit_id'])) $updateData['base_unit_id'] = $data['base_unit_id'];
        if (isset($data['fiscal_cost'])) $updateData['fiscal_cost'] = $data['fiscal_cost'];
        if (isset($data['internal_cost'])) $updateData['internal_cost'] = $data['internal_cost'];
        if (isset($data['stock_min'])) $updateData['stock_min'] = $data['stock_min'];
        if (isset($data['stock_max'])) $updateData['stock_max'] = $data['stock_max'];
        if (isset($data['status'])) $updateData['status'] = $data['status'];
        $updateData['updated_by'] = $user['id'];
        if (empty($updateData)) {
            $this->error('No hay datos para actualizar', 422);
        }
        $this->db->beginTransaction();
        try {
            $this->productModel->update($id, $updateData);
            if (isset($data['prices'])) {
                $existingPrices = $this->productModel->getPrices($id);
                if ($existingPrices) {
                    $this->db->update(
                        "UPDATE product_prices
                         SET purchase_price = ?, retail_price = ?, wholesale_price = ?, credit_price = ?, updated_at = NOW()
                         WHERE product_id = ?",
                        [
                            (float)($data['prices']['purchase_price'] ?? $existingPrices['purchase_price']),
                            (float)($data['prices']['retail_price'] ?? $existingPrices['retail_price']),
                            (float)($data['prices']['wholesale_price'] ?? $existingPrices['wholesale_price']),
                            (float)($data['prices']['credit_price'] ?? $existingPrices['credit_price']),
                            $id
                        ]
                    );
                } else {
                    $this->db->insert(
                        "INSERT INTO product_prices (product_id, purchase_price, retail_price, wholesale_price, credit_price)
                         VALUES (?, ?, ?, ?, ?)",
                        [
                            $id,
                            (float)($data['prices']['purchase_price'] ?? 0),
                            (float)($data['prices']['retail_price'] ?? 0),
                            (float)($data['prices']['wholesale_price'] ?? 0),
                            (float)($data['prices']['credit_price'] ?? 0)
                        ]
                    );
                }
            }
            $this->db->commit();
            $product = $this->productModel->find($id);
            $this->success($product, 'Producto actualizado correctamente');
        } catch (\Throwable $e) {
            $this->db->rollback();
            log_error('Error al actualizar producto: ' . $e->getMessage());
            $this->error('Error al actualizar el producto: ' . $e->getMessage(), 500);
        }
    }

    public function destroy($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id; // 🛑 CORRECCIÓN: Cast a entero por strict_types
        $product = $this->productModel->find($id);
        if (!$product || $product['company_id'] != $user['company_id']) {
            $this->error('Producto no encontrado', 404);
        }
        $this->productModel->update($id, [
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_by' => $user['id']
        ]);
        $this->success(null, 'Producto eliminado correctamente');
    }

    public function updatePrices($id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);
        $id = (int) $id; // 🛑 CORRECCIÓN: Cast a entero por strict_types
        $product = $this->productModel->find($id);
        if (!$product || $product['company_id'] != $user['company_id']) {
            $this->error('Producto no encontrado', 404);
        }
        $data = $this->input();
        $existingPrices = $this->productModel->getPrices($id);
        if ($existingPrices) {
            $this->db->update(
                "UPDATE product_prices 
                 SET purchase_price = ?, 
                     retail_price = ?, 
                     wholesale_price = ?, 
                     credit_price = ?,
                     updated_at = NOW()
                 WHERE product_id = ?",
                [
                    $data['purchase_price'] ?? $existingPrices['purchase_price'],
                    $data['retail_price'] ?? $existingPrices['retail_price'],
                    $data['wholesale_price'] ?? $existingPrices['wholesale_price'],
                    $data['credit_price'] ?? $existingPrices['credit_price'],
                    $id
                ]
            );
        } else {
            $this->db->insert(
                "INSERT INTO product_prices 
                 (product_id, purchase_price, retail_price, wholesale_price, credit_price)
                 VALUES (?, ?, ?, ?, ?)",
                [
                    $id,
                    $data['purchase_price'] ?? 0,
                    $data['retail_price'] ?? 0,
                    $data['wholesale_price'] ?? 0,
                    $data['credit_price'] ?? 0
                ]
            );
        }
        $prices = $this->productModel->getPrices($id);
        $this->success($prices, 'Precios actualizados correctamente');
    }
}