<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

/**
 * Model: CompanySetting
 * ======================
 * Configuración de empresa
 * 
 * BASADO EN EVIDENCIA de phpMyAdmin:
 * - id, company_id, setting_key, setting_value, igv_percentage, updated_at
 * - NO tiene columna 'description'
 */
class CompanySetting extends Model
{
    protected string $table = 'company_settings';
    protected array $fillable = [
        'company_id',
        'setting_key',
        'setting_value',
        'igv_percentage'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener valor de configuración por key
     */
    public function getSetting(int $companyId, string $key, $default = null)
    {
        $result = $this->db->fetch(
            "SELECT setting_value FROM company_settings 
             WHERE company_id = ? AND setting_key = ? LIMIT 1",
            [$companyId, $key]
        );
        
        return $result ? $result['setting_value'] : $default;
    }

    /**
     * Obtener porcentaje de IGV
     * BASADO EN EVIDENCIA: columna igv_percentage existe con default 18.00
     */
    public function getIgvPercentage(int $companyId): float
    {
        $result = $this->db->fetch(
            "SELECT igv_percentage FROM company_settings 
             WHERE company_id = ? LIMIT 1",
            [$companyId]
        );
        
        if ($result && $result['igv_percentage'] !== null) {
            return (float) $result['igv_percentage'];
        }
        
        return 18.00; // Default según estructura de BD
    }

    /**
     * Actualizar porcentaje de IGV
     */
    public function setIgvPercentage(int $companyId, float $percentage): bool
    {
        if ($percentage < 0 || $percentage > 100) {
            return false;
        }

        // Verificar si ya existe registro para la empresa
        $existing = $this->db->fetch(
            "SELECT id FROM company_settings WHERE company_id = ? LIMIT 1",
            [$companyId]
        );

        if ($existing) {
            $this->db->update(
                "UPDATE company_settings 
                 SET igv_percentage = ?, 
                     setting_value = CAST(? AS CHAR),
                     updated_at = NOW()
                 WHERE company_id = ?",
                [$percentage, (string)$percentage, $companyId]
            );
        } else {
            $this->db->insert(
                "INSERT INTO company_settings (company_id, setting_key, setting_value, igv_percentage)
                 VALUES (?, 'igv_percentage', ?, ?)",
                [$companyId, (string)$percentage, $percentage]
            );
        }
        
        return true;
    }

    /**
     * Obtener todas las configuraciones de la empresa
     */
    public function getAllSettings(int $companyId): array
    {
        return $this->db->fetchAll(
            "SELECT setting_key, setting_value, igv_percentage 
             FROM company_settings 
             WHERE company_id = ?
             ORDER BY setting_key",
            [$companyId]
        );
    }
}