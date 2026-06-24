<?php
declare(strict_types=1);

namespace App\Controllers\Products;

use App\Core\Controller;
use App\Services\CategoryService;

class ProductCategoryController extends Controller
{
    private readonly CategoryService $categoryService;

    public function __construct(\App\Core\Application $app)
    {
        parent::__construct($app);
        $this->categoryService = new CategoryService($app);
    }

    /**
     * Listar categorías en árbol
     */
    public function index(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $tree = $this->categoryService->getTree($user['company_id']);
        $this->success($tree, 'Categorías listadas correctamente');
    }

    /**
     * Obtener categoría por ID
     */
    public function show(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $category = $this->db->fetch(
            "SELECT * FROM product_categories WHERE id = ? AND company_id = ?",
            [$id, $user['company_id']]
        );

        if (!$category) {
            $this->error('Categoría no encontrada', 404);
        }

        $breadcrumb = $this->categoryService->getBreadcrumb($id);
        $category['breadcrumb'] = $breadcrumb;
        $category['product_count'] = $this->db->fetch(
            "SELECT COUNT(*) as total FROM products WHERE category_id = ? AND deleted_at IS NULL",
            [$id]
        )['total'] ?? 0;

        $this->success($category, 'Categoría encontrada');
    }

    /**
     * Crear categoría
     */
    public function store(): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();

        if (empty($data['name'])) {
            $this->error('El nombre es obligatorio', 422);
        }

        try {
            $category = $this->categoryService->createCategory(
                $user['company_id'],
                $data['parent_id'] ?? null,
                $data['name'],
                $data['description'] ?? ''
            );

            $this->success($category, 'Categoría creada correctamente', 201);
        } catch (\Exception $e) {
            $this->error($e->getMessage(), 400);
        }
    }

    /**
     * Actualizar categoría
     */
    public function update(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        $data = $this->input();

        if (empty($data['name'])) {
            $this->error('El nombre es obligatorio', 422);
        }

        try {
            $category = $this->categoryService->updateCategory(
                $id,
                $data['name'],
                $data['description'] ?? ''
            );

            $this->success($category, 'Categoría actualizada correctamente');
        } catch (\Exception $e) {
            $this->error($e->getMessage(), 400);
        }
    }

    /**
     * Eliminar categoría
     */
    public function destroy(int $id): void
    {
        $user = $this->auth();
        if (!$user) $this->error('No autorizado', 401);

        try {
            $this->categoryService->deleteCategory($id);
            $this->success(null, 'Categoría eliminada correctamente');
        } catch (\Exception $e) {
            $this->error($e->getMessage(), 400);
        }
    }
}