<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class ProductCategory extends Model
{
    protected string $table = 'product_categories';
    protected string $primaryKey = 'id';
    protected array $fillable = [
        'company_id', 'parent_id', 'name', 'path',
        'level', 'tax_profile_id', 'gl_account_code', 'description'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener categorías por empresa
     */
    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM product_categories 
             WHERE company_id = ? 
             ORDER BY level ASC, name ASC",
            [$companyId]
        );
    }

    /**
     * Obtener categorías raíz (nivel 0)
     */
    public function getRootCategories(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM product_categories 
             WHERE company_id = ? AND parent_id IS NULL 
             ORDER BY name ASC",
            [$companyId]
        );
    }

    /**
     * Obtener subcategorías de una categoría padre
     */
    public function getChildren(int $parentId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM product_categories 
             WHERE parent_id = ? 
             ORDER BY name ASC",
            [$parentId]
        );
    }

    /**
     * Obtener ruta completa de una categoría (todos sus descendientes)
     */
    public function getTree(int $categoryId): array
    {
        $category = $this->find($categoryId);
        if (!$category) return [];

        return $this->db->fetchAll(
            "SELECT * FROM product_categories 
             WHERE company_id = ? 
             AND (id = ? OR path LIKE ?)
             ORDER BY level ASC, name ASC",
            [$category['company_id'], $categoryId, $category['path'] . '%']
        );
    }

    /**
     * Crear categoría con path automático
     */
    public function createWithTree(int $companyId, ?int $parentId, string $name, string $description = ''): int
    {
        $level = 0;
        $path = '/';

        if ($parentId !== null) {
            $parent = $this->find($parentId);
            if (!$parent) {
                throw new \Exception('Categoría padre no encontrada');
            }
            $level = (int) $parent['level'] + 1;
            $path = $parent['path'] . $parentId . '/';
        }

        $id = $this->create([
            'company_id' => $companyId,
            'parent_id' => $parentId,
            'name' => $name,
            'path' => $path,
            'level' => $level,
            'description' => $description
        ]);

        // Actualizar path con el ID propio
        $this->update($id, ['path' => $path . $id . '/']);

        return $id;
    }

    /**
     * Contar productos en una categoría (incluye subcategorías)
     */
    public function countProducts(int $categoryId): int
    {
        $category = $this->find($categoryId);
        if (!$category) return 0;

        $result = $this->db->fetch(
            "SELECT COUNT(*) as total FROM products 
             WHERE category_id IN (
                 SELECT id FROM product_categories 
                 WHERE company_id = ? AND (id = ? OR path LIKE ?)
             ) AND deleted_at IS NULL",
            [$category['company_id'], $categoryId, $category['path'] . '%']
        );

        return (int) ($result['total'] ?? 0);
    }

    /**
     * Verificar si tiene subcategorías
     */
    public function hasChildren(int $categoryId): bool
    {
        $result = $this->db->fetch(
            "SELECT COUNT(*) as total FROM product_categories WHERE parent_id = ?",
            [$categoryId]
        );
        return ((int) ($result['total'] ?? 0)) > 0;
    }

    /**
     * Verificar si tiene productos
     */
    public function hasProducts(int $categoryId): bool
    {
        return $this->countProducts($categoryId) > 0;
    }
}