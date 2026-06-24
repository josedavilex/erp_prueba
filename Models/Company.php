<?php
/**
 * Modelo: Company
 * ================
 * Gestión de empresas
 * 
 * Tabla: companies
 */

namespace App\Models;

use App\Core\Model;
use App\Core\Database;

class Company extends Model
{
    protected string $table = 'companies';
    protected array $fillable = [
        'uuid',
        'ruc',
        'business_name',
        'trade_name',
        'address',
        'phone',
        'email',
        'logo_path',
        'sunat_production',
        'currency_symbol',
        'igv_percentage',
        'status'
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    /**
     * Obtener empresa por UUID
     */
    public function findByUuid(string $uuid): ?array
    {
        return $this->findBy('uuid', $uuid);
    }

    /**
     * Obtener empresa por RUC
     */
    public function findByRuc(string $ruc): ?array
    {
        return $this->findBy('ruc', $ruc);
    }

    /**
     * Obtener empresas activas
     */
    public function getActive(): array
    {
        return $this->all(['status' => 'active']);
    }

    /**
     * Obtener configuración SUNAT
     */
    public function getSunatSettings(int $companyId): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM sunat_settings WHERE company_id = ?",
            [$companyId]
        );
    }

    /**
     * Obtener configuración de empresa
     */
    public function getSetting(int $companyId, string $key): ?string
    {
        $result = $this->db->fetch(
            "SELECT setting_value FROM company_settings WHERE company_id = ? AND setting_key = ?",
            [$companyId, $key]
        );
        
        return $result['setting_value'] ?? null;
    }

    /**
     * Actualizar configuración
     */
    public function updateSetting(int $companyId, string $key, string $value): bool
    {
        $existing = $this->db->fetch(
            "SELECT id FROM company_settings WHERE company_id = ? AND setting_key = ?",
            [$companyId, $key]
        );

        if ($existing) {
            return $this->db->update(
                "UPDATE company_settings SET setting_value = ? WHERE company_id = ? AND setting_key = ?",
                [$value, $companyId, $key]
            ) > 0;
        }

        return $this->db->insert(
            "INSERT INTO company_settings (company_id, setting_key, setting_value) VALUES (?, ?, ?)",
            [$companyId, $key, $value]
        ) > 0;
    }
}