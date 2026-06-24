<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Application;
use App\Core\Database;
use App\Models\ProductCategory;

class CategoryService
{
    private readonly Database $db;
    private readonly ProductCategory $categoryModel;

    public function __construct(Application $app)
    {
        $this->db = $app->make('db');
        $this->categoryModel = new ProductCategory($this->db);
    }

    /**
     * Obtener árbol de categorías
     */
    public function getTree(int $companyId): array
    {
        $categories = $this->categoryModel->getByCompany($companyId);
        return $this->buildTree($categories);
    }

    /**
     * Construir árbol jerárquico
     */
    private function buildTree(array $categories, ?int $parentId = null): array
    {
        $tree = [];

        foreach ($categories as $category) {
            if ($category['parent_id'] == $parentId) {
                $children = $this->buildTree($categories, (int) $category['id']);
                $category['children'] = $children;
                $category['product_count'] = $this->categoryModel->countProducts((int) $category['id']);
                $tree[] = $category;
            }
        }

        return $tree;
    }

    /**
     * Crear categoría con validaciones
     */
    public function createCategory(int $companyId, ?int $parentId, string $name, string $description = ''): array
    {
        if (empty($name)) {
            throw new \Exception('El nombre es obligatorio');
        }

        // Verificar duplicado en el mismo nivel
        $existing = $this->db->fetch(
            "SELECT id FROM product_categories 
             WHERE company_id = ? AND parent_id = ? AND name = ?",
            [$companyId, $parentId, $name]
        );

        if ($existing) {
            throw new \Exception('Ya existe una categoría con ese nombre en este nivel');
        }

        $id = $this->categoryModel->createWithTree($companyId, $parentId, $name, $description);

        return $this->categoryModel->find($id);
    }

    /**
     * Actualizar categoría
     */
    public function updateCategory(int $id, string $name, string $description = ''): array
    {
        $category = $this->categoryModel->find($id);
        if (!$category) {
            throw new \Exception('Categoría no encontrada');
        }

        // Verificar duplicado
        $existing = $this->db->fetch(
            "SELECT id FROM product_categories 
             WHERE company_id = ? AND parent_id = ? AND name = ? AND id != ?",
            [$category['company_id'], $category['parent_id'], $name, $id]
        );

        if ($existing) {
            throw new \Exception('Ya existe una categoría con ese nombre en este nivel');
        }

        $this->categoryModel->update($id, [
            'name' => $name,
            'description' => $description
        ]);

        return $this->categoryModel->find($id);
    }

    /**
     * Eliminar categoría (con validaciones)
     */
    public function deleteCategory(int $id): void
    {
        $category = $this->categoryModel->find($id);
        if (!$category) {
            throw new \Exception('Categoría no encontrada');
        }

        if ($this->categoryModel->hasChildren($id)) {
            throw new \Exception('No se puede eliminar: tiene subcategorías');
        }

        if ($this->categoryModel->hasProducts($id)) {
            throw new \Exception('No se puede eliminar: tiene productos asignados');
        }

        $this->categoryModel->delete($id);
    }

    /**
     * Obtener ruta completa de una categoría
     */
    public function getBreadcrumb(int $categoryId): array
    {
        $category = $this->categoryModel->find($categoryId);
        if (!$category) return [];

        $breadcrumb = [$category];
        $parentId = $category['parent_id'];

        while ($parentId !== null) {
            $parent = $this->categoryModel->find((int) $parentId);
            if (!$parent) break;
            array_unshift($breadcrumb, $parent);
            $parentId = $parent['parent_id'];
        }

        return $breadcrumb;
    }
}