<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class Product extends Model
{
    protected string $table = 'products';
    protected array $fillable = [
        'company_id',
        'category_id',
        'base_unit_id',
        'product_type',
        'name',
        'sku',
        'barcode',
        'fiscal_cost',
        'internal_cost',
        'stock_min',
        'stock_max',
        'status',
        'created_by',
        'updated_by'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT p.*,
             c.name as category_name,
             um.name as unit_name,
             COALESCE(pp.purchase_price, 0) as purchase_price,
             COALESCE(pp.retail_price, 0) as retail_price,
             COALESCE(pp.wholesale_price, 0) as wholesale_price,
             COALESCE(pp.credit_price, 0) as credit_price
             FROM products p
             LEFT JOIN product_categories c ON p.category_id = c.id
             LEFT JOIN unit_measures um ON p.base_unit_id = um.id
             LEFT JOIN product_prices pp ON p.id = pp.product_id
             WHERE p.company_id = ? AND p.deleted_at IS NULL
             ORDER BY p.name ASC",
            [$companyId]
        );
    }

    public function findWithDetails(int $id): ?array
    {
        $product = $this->db->fetch(
            "SELECT p.*,
             c.name as category_name,
             um.name as unit_name
             FROM products p
             LEFT JOIN product_categories c ON p.category_id = c.id
             LEFT JOIN unit_measures um ON p.base_unit_id = um.id
             WHERE p.id = ? AND p.deleted_at IS NULL",
            [$id]
        );

        if (!$product) {
            return null;
        }

        $product['prices'] = $this->getPrices($id);
        $product['equivalencies'] = $this->getEquivalencies($id);

        return $product;
    }

    public function getPrices(int $productId): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM product_prices WHERE product_id = ?",
            [$productId]
        );
    }

    public function getEquivalencies(int $productId): array
    {
        return $this->db->fetchAll(
            "SELECT pe.*, um.name as unit_name, um.sunat_code
             FROM product_equivalencies pe
             LEFT JOIN unit_measures um ON pe.alternative_unit_id = um.id
             WHERE pe.product_id = ? AND pe.status = 'active'",
            [$productId]
        );
    }

    public function findByBarcode(string $barcode): ?array
    {
        $product = $this->db->fetch(
            "SELECT p.*,
             c.name as category_name,
             um.name as unit_name
             FROM products p
             LEFT JOIN product_categories c ON p.category_id = c.id
             LEFT JOIN unit_measures um ON p.base_unit_id = um.id
             WHERE p.barcode = ? AND p.deleted_at IS NULL",
            [$barcode]
        );

        if (!$product) {
            return null;
        }

        $product['prices'] = $this->getPrices($product['id']);
        $product['equivalencies'] = $this->getEquivalencies($product['id']);

        return $product;
    }

    public function search(string $query, int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT p.*,
             c.name as category_name,
             um.name as unit_name
             FROM products p
             LEFT JOIN product_categories c ON p.category_id = c.id
             LEFT JOIN unit_measures um ON p.base_unit_id = um.id
             WHERE p.company_id = ? AND p.deleted_at IS NULL
             AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)
             ORDER BY p.name ASC",
            [$companyId, "%{$query}%", "%{$query}%", "%{$query}%"]
        );
    }

    public function updateStock(int $productId, int $warehouseId, float $stockOfficial, float $stockInternal): bool
    {
        $existing = $this->db->fetch(
            "SELECT id FROM product_stock WHERE product_id = ? AND warehouse_id = ?",
            [$productId, $warehouseId]
        );

        if ($existing) {
            $this->db->update(
                "UPDATE product_stock
                 SET stock_official = stock_official + ?,
                     stock_internal = stock_internal + ?,
                     updated_at = NOW()
                 WHERE product_id = ? AND warehouse_id = ?",
                [$stockOfficial, $stockInternal, $productId, $warehouseId]
            );
        } else {
            $this->db->insert(
                "INSERT INTO product_stock (product_id, warehouse_id, stock_official, stock_internal, updated_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$productId, $warehouseId, $stockOfficial, $stockInternal]
            );
        }

        return true;
    }

    public function getStock(int $productId, int $warehouseId): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM product_stock
             WHERE product_id = ? AND warehouse_id = ?",
            [$productId, $warehouseId]
        );
    }
}