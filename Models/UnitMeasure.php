<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class UnitMeasure extends Model
{
    protected string $table = 'unit_measures';
    protected string $primaryKey = 'id';
    protected array $fillable = [
        'company_id', 'name', 'sunat_code'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener unidades por empresa
     */
    public function getByCompany(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM unit_measures 
             WHERE company_id = ? 
             ORDER BY name ASC",
            [$companyId]
        );
    }

    /**
     * Buscar por nombre
     */
    public function findByName(int $companyId, string $name): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM unit_measures 
             WHERE company_id = ? AND name = ? 
             LIMIT 1",
            [$companyId, $name]
        );
    }

    /**
     * Buscar por código SUNAT
     */
    public function findBySunatCode(int $companyId, string $code): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM unit_measures 
             WHERE company_id = ? AND sunat_code = ? 
             LIMIT 1",
            [$companyId, $code]
        );
    }

    /**
     * Verificar si está en uso por algún producto como unidad base
     */
    public function isUsedAsBaseUnit(int $unitId): bool
    {
        $result = $this->db->fetch(
            "SELECT COUNT(*) as total FROM products 
             WHERE base_unit_id = ? AND deleted_at IS NULL",
            [$unitId]
        );
        return ((int) ($result['total'] ?? 0)) > 0;
    }

    /**
     * Verificar si está en uso en equivalencias
     */
    public function isUsedInEquivalencies(int $unitId): bool
    {
        $result = $this->db->fetch(
            "SELECT COUNT(*) as total FROM product_equivalencies 
             WHERE alternative_unit_id = ? AND status = 'active'",
            [$unitId]
        );
        return ((int) ($result['total'] ?? 0)) > 0;
    }

    /**
     * Obtener unidades disponibles para un producto (excluyendo la base)
     */
    public function getAvailableForProduct(int $companyId, int $productId): array
    {
        return $this->db->fetchAll(
            "SELECT um.*, 
                    COALESCE(pue.factor, 0) as existing_factor,
                    CASE WHEN pue.id IS NOT NULL THEN 1 ELSE 0 END as has_equivalence
             FROM unit_measures um
             LEFT JOIN product_unit_equivalences pue 
                 ON um.id = pue.unit_measure_id AND pue.product_id = ?
             WHERE um.company_id = ? 
             AND um.id != (SELECT base_unit_id FROM products WHERE id = ?)
             ORDER BY um.name ASC",
            [$productId, $companyId, $productId]
        );
    }
}