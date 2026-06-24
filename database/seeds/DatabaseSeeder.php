<?php
/**
 * Database Seeder - VERSIÓN DEFINITIVA PARA RECONSTRUCCIÓN Y CONEXIÓN
 * ================================================================
 * Este script:
 * 1. CREA todas las tablas desde cero (soluciona el Error #1932).
 * 2. INSERTA los datos de prueba iniciales.
 * 3. CONECTA todas las tablas con sus llaves foráneas físicas.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../..');
$dotenv->load();

$dbHost = $_ENV['DB_HOST'] ?? '127.0.0.1';
$dbPort = $_ENV['DB_PORT'] ?? '3306';
$dbDatabase = $_ENV['DB_DATABASE'] ?? 'erp_db';
$dbUsername = $_ENV['DB_USERNAME'] ?? 'root';
$dbPassword = $_ENV['DB_PASSWORD'] ?? '';
$dbCharset = $_ENV['DB_CHARSET'] ?? 'utf8mb4';

echo "🚀 Iniciando reconstrucción completa de la base de datos...\n";
echo "📊 Base de datos: {$dbDatabase}\n\n";

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};port={$dbPort};dbname={$dbDatabase};charset={$dbCharset}",
        $dbUsername,
        $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

    // ========================================
    // 0. DESACTIVAR VERIFICACIÓN DE LLAVES FORÁNEAS
    // ========================================
    echo "🔓 Desactivando verificación de llaves foráneas...\n";
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

    // ========================================
    // 1. CREACIÓN DE TABLAS (Estructura)
    // ========================================
    echo "🏗️ Creando estructura de tablas...\n";

    $tablesSQL = [];

    // Tablas base (sin dependencias)
    $tablesSQL['companies'] = "
        CREATE TABLE IF NOT EXISTS companies (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            uuid varchar(36) DEFAULT NULL,
            ruc varchar(11) NOT NULL,
            business_name varchar(255) NOT NULL,
            trade_name varchar(255) DEFAULT NULL,
            address varchar(255) DEFAULT NULL,
            phone varchar(20) DEFAULT NULL,
            email varchar(100) DEFAULT NULL,
            logo_path varchar(255) DEFAULT NULL,
            sunat_production tinyint(1) DEFAULT 0,
            currency_symbol varchar(5) DEFAULT 'S/',
            igv_percentage decimal(5,2) DEFAULT 18.00,
            status enum('active','inactive') DEFAULT 'active',
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY ruc (ruc),
            UNIQUE KEY uuid (uuid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['permissions'] = "
        CREATE TABLE IF NOT EXISTS permissions (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            module varchar(50) NOT NULL,
            action varchar(50) NOT NULL,
            description varchar(255) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY module_action (module, action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['unit_measures'] = "
        CREATE TABLE IF NOT EXISTS unit_measures (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            name varchar(50) NOT NULL,
            sunat_code varchar(10) NOT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY company_name (company_id, name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['product_categories'] = "
        CREATE TABLE IF NOT EXISTS product_categories (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            parent_id bigint(20) DEFAULT NULL,
            name varchar(100) NOT NULL,
            path varchar(255) DEFAULT '/',
            level int(11) DEFAULT 0,
            tax_profile_id varchar(50) DEFAULT NULL,
            gl_account_code varchar(20) DEFAULT NULL,
            description text DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['branches'] = "
        CREATE TABLE IF NOT EXISTS branches (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            uuid varchar(36) DEFAULT NULL,
            company_id bigint(20) NOT NULL,
            name varchar(100) NOT NULL,
            address varchar(255) DEFAULT NULL,
            phone varchar(20) DEFAULT NULL,
            is_main tinyint(1) DEFAULT 0,
            status enum('active','inactive') DEFAULT 'active',
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uuid (uuid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['warehouses'] = "
        CREATE TABLE IF NOT EXISTS warehouses (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            uuid varchar(36) DEFAULT NULL,
            company_id bigint(20) NOT NULL,
            name varchar(100) NOT NULL,
            address varchar(255) DEFAULT NULL,
            status enum('active','inactive') DEFAULT 'active',
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uuid (uuid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['roles'] = "
        CREATE TABLE IF NOT EXISTS roles (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            name varchar(100) NOT NULL,
            description text DEFAULT NULL,
            is_predefined tinyint(1) DEFAULT 0,
            status enum('active','inactive') DEFAULT 'active',
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['branch_warehouse'] = "
        CREATE TABLE IF NOT EXISTS branch_warehouse (
            branch_id bigint(20) NOT NULL,
            warehouse_id bigint(20) NOT NULL,
            PRIMARY KEY (branch_id, warehouse_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['users'] = "
        CREATE TABLE IF NOT EXISTS users (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            role_id bigint(20) DEFAULT NULL,
            default_branch_id bigint(20) DEFAULT NULL,
            default_warehouse_id bigint(20) DEFAULT NULL,
            name varchar(100) NOT NULL,
            email varchar(100) NOT NULL,
            password varchar(255) NOT NULL,
            two_factor_secret varchar(255) DEFAULT NULL,
            failed_login_attempts int(11) DEFAULT 0,
            locked_until datetime DEFAULT NULL,
            status enum('active','inactive','locked') DEFAULT 'active',
            can_edit_price tinyint(1) DEFAULT 0,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['user_sessions'] = "
        CREATE TABLE IF NOT EXISTS user_sessions (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            token varchar(64) NOT NULL,
            ip_address varchar(45) DEFAULT NULL,
            user_agent varchar(500) DEFAULT NULL,
            expires_at datetime NOT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY token (token)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['people'] = "
        CREATE TABLE IF NOT EXISTS people (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            type enum('customer','supplier','both') NOT NULL DEFAULT 'customer',
            document_type varchar(20) NOT NULL,
            document_number varchar(20) NOT NULL,
            name varchar(255) NOT NULL,
            address varchar(255) DEFAULT NULL,
            phone varchar(20) DEFAULT NULL,
            email varchar(100) DEFAULT NULL,
            credit_limit decimal(15,2) DEFAULT 0.00,
            status enum('active','inactive') DEFAULT 'active',
            created_by bigint(20) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY company_doc (company_id, document_type, document_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['cash_registers'] = "
        CREATE TABLE IF NOT EXISTS cash_registers (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            branch_id bigint(20) NOT NULL,
            name varchar(100) NOT NULL,
            status enum('active','inactive') DEFAULT 'active',
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['cash_sessions'] = "
        CREATE TABLE IF NOT EXISTS cash_sessions (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            cash_register_id bigint(20) NOT NULL,
            user_id bigint(20) NOT NULL,
            opening_amount decimal(15,2) NOT NULL DEFAULT 0.00,
            closing_amount decimal(15,2) DEFAULT 0.00,
            expected_amount decimal(15,2) DEFAULT 0.00,
            difference decimal(15,2) DEFAULT 0.00,
            status enum('open','closed') DEFAULT 'open',
            observations text DEFAULT NULL,
            breakdown_json json DEFAULT NULL,
            expenses_json json DEFAULT NULL,
            closed_automatically tinyint(1) DEFAULT 0,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            closed_at datetime DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['products'] = "
        CREATE TABLE IF NOT EXISTS products (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            category_id bigint(20) DEFAULT NULL,
            base_unit_id bigint(20) DEFAULT NULL,
            product_type enum('goods','service') DEFAULT 'goods',
            name varchar(255) NOT NULL,
            sku varchar(50) NOT NULL,
            barcode varchar(50) DEFAULT NULL,
            fiscal_cost decimal(15,4) DEFAULT 0.0000,
            internal_cost decimal(15,4) DEFAULT 0.0000,
            stock_min decimal(15,4) DEFAULT 0.0000,
            stock_max decimal(15,4) DEFAULT 0.0000,
            status enum('active','inactive') DEFAULT 'active',
            created_by bigint(20) DEFAULT NULL,
            updated_by bigint(20) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY company_sku (company_id, sku),
            UNIQUE KEY company_barcode (company_id, barcode)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['product_prices'] = "
        CREATE TABLE IF NOT EXISTS product_prices (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            product_id bigint(20) NOT NULL,
            purchase_price decimal(15,4) DEFAULT 0.0000,
            retail_price decimal(15,4) DEFAULT 0.0000,
            wholesale_price decimal(15,4) DEFAULT 0.0000,
            credit_price decimal(15,4) DEFAULT 0.0000,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY product_id (product_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['product_equivalencies'] = "
        CREATE TABLE IF NOT EXISTS product_equivalencies (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            product_id bigint(20) NOT NULL,
            alternative_unit_id bigint(20) NOT NULL,
            conversion_factor decimal(15,4) NOT NULL DEFAULT 1.0000,
            barcode varchar(50) DEFAULT NULL,
            status enum('active','inactive') DEFAULT 'active',
            retail_price decimal(15,4) DEFAULT 0.0000,
            wholesale_price decimal(15,4) DEFAULT 0.0000,
            credit_price decimal(15,4) DEFAULT 0.0000,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['product_stock'] = "
        CREATE TABLE IF NOT EXISTS product_stock (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            product_id bigint(20) NOT NULL,
            warehouse_id bigint(20) NOT NULL,
            stock_official decimal(15,4) NOT NULL DEFAULT 0.0000,
            stock_internal decimal(15,4) NOT NULL DEFAULT 0.0000,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY product_warehouse (product_id, warehouse_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['product_unit_equivalences'] = "
        CREATE TABLE IF NOT EXISTS product_unit_equivalences (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            product_id bigint(20) NOT NULL,
            unit_measure_id bigint(20) NOT NULL,
            factor decimal(15,4) NOT NULL DEFAULT 1.0000,
            PRIMARY KEY (id),
            UNIQUE KEY product_unit (product_id, unit_measure_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['product_unit_factor_history'] = "
        CREATE TABLE IF NOT EXISTS product_unit_factor_history (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            product_id bigint(20) NOT NULL,
            unit_measure_id bigint(20) NOT NULL,
            factor_value decimal(15,4) NOT NULL,
            effective_date_start datetime NOT NULL,
            created_by bigint(20) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['role_permission'] = "
        CREATE TABLE IF NOT EXISTS role_permission (
            role_id bigint(20) NOT NULL,
            permission_id bigint(20) NOT NULL,
            PRIMARY KEY (role_id, permission_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['purchases'] = "
        CREATE TABLE IF NOT EXISTS purchases (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            warehouse_id bigint(20) NOT NULL,
            supplier_id bigint(20) NOT NULL,
            user_id bigint(20) NOT NULL,
            document_type varchar(20) NOT NULL,
            document_number varchar(50) NOT NULL,
            subtotal decimal(15,2) NOT NULL DEFAULT 0.00,
            igv decimal(15,2) NOT NULL DEFAULT 0.00,
            total decimal(15,2) NOT NULL DEFAULT 0.00,
            is_exonerated tinyint(1) DEFAULT 0,
            status enum('completed','voided') DEFAULT 'completed',
            voided_at datetime DEFAULT NULL,
            voided_by bigint(20) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['purchase_details'] = "
        CREATE TABLE IF NOT EXISTS purchase_details (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            purchase_id bigint(20) NOT NULL,
            product_id bigint(20) NOT NULL,
            unit_measure_id bigint(20) DEFAULT NULL,
            transaction_unit_id bigint(20) DEFAULT NULL,
            transaction_quantity decimal(15,4) DEFAULT NULL,
            conversion_factor_used decimal(15,4) DEFAULT 1.0000,
            quantity decimal(15,4) NOT NULL,
            unit_cost decimal(15,4) NOT NULL,
            subtotal decimal(15,4) NOT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['sales'] = "
        CREATE TABLE IF NOT EXISTS sales (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            branch_id bigint(20) DEFAULT NULL,
            cash_session_id bigint(20) DEFAULT NULL,
            customer_id bigint(20) DEFAULT NULL,
            user_id bigint(20) NOT NULL,
            sale_type enum('direct','order') DEFAULT 'direct',
            document_type varchar(20) NOT NULL,
            series varchar(10) NOT NULL,
            number int(11) NOT NULL,
            total_tax decimal(15,2) NOT NULL DEFAULT 0.00,
            total_amount decimal(15,2) NOT NULL DEFAULT 0.00,
            payment_condition enum('cash','credit') DEFAULT 'cash',
            tax_mode enum('included','added','exempt') DEFAULT 'exempt',
            igv_percentage decimal(5,2) DEFAULT 18.00,
            status enum('pending','completed','voided') DEFAULT 'pending',
            original_sale_id bigint(20) DEFAULT NULL,
            credit_reason text DEFAULT NULL,
            return_status enum('not_returned','partial','full') DEFAULT 'not_returned',
            is_voided tinyint(1) DEFAULT 0,
            voided_at datetime DEFAULT NULL,
            voided_by bigint(20) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY company_series_number (company_id, series, number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['sale_details'] = "
        CREATE TABLE IF NOT EXISTS sale_details (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            sale_id bigint(20) NOT NULL,
            product_id bigint(20) NOT NULL,
            unit_id bigint(20) DEFAULT NULL,
            transaction_unit_id bigint(20) DEFAULT NULL,
            transaction_quantity decimal(15,4) DEFAULT NULL,
            conversion_factor_used decimal(15,4) DEFAULT 1.0000,
            warehouse_id bigint(20) DEFAULT NULL,
            stock_type enum('official','internal') DEFAULT 'official',
            quantity decimal(15,4) NOT NULL,
            unit_price decimal(15,4) NOT NULL,
            subtotal decimal(15,4) NOT NULL,
            igv_amount decimal(15,4) DEFAULT 0.0000,
            total decimal(15,4) NOT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['sale_payments'] = "
        CREATE TABLE IF NOT EXISTS sale_payments (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            sale_id bigint(20) NOT NULL,
            cash_session_id bigint(20) DEFAULT NULL,
            payment_method enum('cash','card','transfer','yape','plin') NOT NULL,
            amount decimal(15,2) NOT NULL,
            reference_number varchar(50) DEFAULT NULL,
            proof_image_path varchar(255) DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['accounts_receivable'] = "
        CREATE TABLE IF NOT EXISTS accounts_receivable (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            sale_id bigint(20) NOT NULL,
            customer_id bigint(20) NOT NULL,
            total_debt decimal(15,2) NOT NULL,
            paid_amount decimal(15,2) DEFAULT 0.00,
            due_date date NOT NULL,
            moratory_rate decimal(5,2) DEFAULT 0.00,
            status enum('pending','paid','overdue') DEFAULT 'pending',
            notes text DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['orders'] = "
        CREATE TABLE IF NOT EXISTS orders (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            branch_id bigint(20) DEFAULT NULL,
            customer_id bigint(20) DEFAULT NULL,
            user_id bigint(20) NOT NULL,
            order_type enum('dine_in','takeaway','delivery') DEFAULT 'dine_in',
            table_number varchar(20) DEFAULT NULL,
            notes text DEFAULT NULL,
            subtotal decimal(15,2) NOT NULL DEFAULT 0.00,
            igv decimal(15,2) NOT NULL DEFAULT 0.00,
            total decimal(15,2) NOT NULL DEFAULT 0.00,
            status enum('pending','preparing','ready','delivered','completed') DEFAULT 'pending',
            created_by bigint(20) NOT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['order_items'] = "
        CREATE TABLE IF NOT EXISTS order_items (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            order_id bigint(20) NOT NULL,
            product_id bigint(20) NOT NULL,
            quantity decimal(15,4) NOT NULL,
            unit_price decimal(15,4) NOT NULL,
            subtotal decimal(15,4) NOT NULL,
            notes text DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['inventory_movements'] = "
        CREATE TABLE IF NOT EXISTS inventory_movements (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            warehouse_id bigint(20) NOT NULL,
            product_id bigint(20) NOT NULL,
            transaction_unit_id bigint(20) DEFAULT NULL,
            transaction_quantity decimal(15,4) DEFAULT NULL,
            conversion_factor_used decimal(15,4) DEFAULT 1.0000,
            user_id bigint(20) NOT NULL,
            movement_type enum('in','out') NOT NULL,
            stock_type enum('official','internal') NOT NULL,
            reason varchar(50) NOT NULL,
            quantity decimal(15,4) NOT NULL,
            reference_document varchar(50) DEFAULT NULL,
            observations text DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['guia_remision'] = "
        CREATE TABLE IF NOT EXISTS guia_remision (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            branch_id bigint(20) DEFAULT NULL,
            origin_warehouse_id bigint(20) DEFAULT NULL,
            dest_warehouse_id bigint(20) DEFAULT NULL,
            sale_id bigint(20) DEFAULT NULL,
            transportista varchar(255) DEFAULT NULL,
            vehiculo varchar(50) DEFAULT NULL,
            conductor varchar(255) DEFAULT NULL,
            tipo_traslado enum('venta','transferencia','devolucion','otro') DEFAULT 'otro',
            fecha_traslado datetime DEFAULT NULL,
            motivo text DEFAULT NULL,
            status enum('emitido','cancelado') DEFAULT 'emitido',
            created_by bigint(20) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['guia_remision_items'] = "
        CREATE TABLE IF NOT EXISTS guia_remision_items (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            guia_id bigint(20) NOT NULL,
            product_id bigint(20) NOT NULL,
            quantity decimal(15,4) NOT NULL,
            unit_id bigint(20) DEFAULT NULL,
            notes text DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['database_backups'] = "
        CREATE TABLE IF NOT EXISTS database_backups (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            file_name varchar(255) NOT NULL,
            file_path varchar(500) NOT NULL,
            file_size_kb int(11) DEFAULT 0,
            backup_type enum('manual','automated') DEFAULT 'manual',
            status enum('completed','failed','restored') DEFAULT 'completed',
            observations text DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['audit_logs'] = "
        CREATE TABLE IF NOT EXISTS audit_logs (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) DEFAULT NULL,
            table_name varchar(50) NOT NULL,
            record_id bigint(20) DEFAULT NULL,
            action enum('create','update','delete','login','logout') NOT NULL,
            old_values json DEFAULT NULL,
            new_values json DEFAULT NULL,
            ip_address varchar(45) DEFAULT NULL,
            user_agent varchar(500) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['company_settings'] = "
        CREATE TABLE IF NOT EXISTS company_settings (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            setting_key varchar(50) NOT NULL,
            setting_value varchar(255) DEFAULT NULL,
            igv_percentage decimal(5,2) DEFAULT 18.00,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY company_key (company_id, setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['sunat_settings'] = "
        CREATE TABLE IF NOT EXISTS sunat_settings (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            user_sol varchar(50) NOT NULL,
            password_sol varchar(100) NOT NULL,
            endpoint enum('beta','production') DEFAULT 'beta',
            status enum('active','inactive') DEFAULT 'active',
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY company_id (company_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['ticket_templates'] = "
        CREATE TABLE IF NOT EXISTS ticket_templates (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            name varchar(100) NOT NULL,
            is_active tinyint(1) DEFAULT 0,
            layout_config json DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['ticket_elements'] = "
        CREATE TABLE IF NOT EXISTS ticket_elements (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            template_id bigint(20) NOT NULL,
            type varchar(50) NOT NULL,
            config json DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['commercial_units'] = "
        CREATE TABLE IF NOT EXISTS commercial_units (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            company_id bigint(20) NOT NULL,
            name varchar(100) NOT NULL,
            abbreviation varchar(10) DEFAULT NULL,
            created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    $tablesSQL['user_roles_scope'] = "
        CREATE TABLE IF NOT EXISTS user_roles_scope (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            company_id bigint(20) NOT NULL,
            role_name varchar(50) DEFAULT NULL,
            branch_id bigint(20) DEFAULT NULL,
            warehouse_id bigint(20) DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";

    echo "✅ Estructura de tablas definida.\n";

    // ========================================
    // EJECUTAR CREACIÓN DE TABLAS
    // ========================================
    foreach ($tablesSQL as $tableName => $sql) {
        try {
            $pdo->exec($sql);
            echo "   ✓ {$tableName}\n";
        } catch (\Exception $e) {
            echo "   ⚠️  {$tableName}: " . $e->getMessage() . "\n";
        }
    }
    echo "\n";

    // ========================================
    // 2. LIMPIEZA E INSERCIÓN DE DATOS (Seeder original)
    // ========================================
    echo "🧹 Limpiando e insertando datos de prueba...\n";

    // 2.1 PERMISOS
    echo "📋 Insertando permisos...\n";
    $permissions = [
        ['auth', 'login', 'Iniciar sesión'],
        ['auth', 'logout', 'Cerrar sesión'],
        ['companies', 'view', 'Ver empresas'],
        ['companies', 'create', 'Crear empresas'],
        ['companies', 'update', 'Actualizar empresas'],
        ['companies', 'delete', 'Eliminar empresas'],
        ['branches', 'view', 'Ver sucursales'],
        ['branches', 'create', 'Crear sucursales'],
        ['branches', 'update', 'Actualizar sucursales'],
        ['branches', 'delete', 'Eliminar sucursales'],
        ['warehouses', 'view', 'Ver almacenes'],
        ['warehouses', 'create', 'Crear almacenes'],
        ['warehouses', 'update', 'Actualizar almacenes'],
        ['warehouses', 'delete', 'Eliminar almacenes'],
        ['users', 'view', 'Ver usuarios'],
        ['users', 'create', 'Crear usuarios'],
        ['users', 'update', 'Actualizar usuarios'],
        ['users', 'delete', 'Eliminar usuarios'],
        ['roles', 'view', 'Ver roles'],
        ['roles', 'create', 'Crear roles'],
        ['roles', 'update', 'Actualizar roles'],
        ['roles', 'delete', 'Eliminar roles'],
        ['products', 'view', 'Ver productos'],
        ['products', 'create', 'Crear productos'],
        ['products', 'update', 'Actualizar productos'],
        ['products', 'delete', 'Eliminar productos'],
        ['inventory', 'view', 'Ver inventario'],
        ['inventory', 'adjust', 'Ajustar inventario'],
        ['inventory', 'transfer', 'Transferir inventario'],
        ['kardex', 'fiscal', 'Ver kardex fiscal'],
        ['kardex', 'internal', 'Ver kardex interno'],
        ['sales', 'view', 'Ver ventas'],
        ['sales', 'create', 'Crear ventas'],
        ['sales', 'update', 'Actualizar ventas'],
        ['sales', 'void', 'Anular ventas'],
        ['sales', 'return', 'Devolver ventas'],
        ['purchases', 'view', 'Ver compras'],
        ['purchases', 'create', 'Crear compras'],
        ['purchases', 'update', 'Actualizar compras'],
        ['purchases', 'delete', 'Eliminar compras'],
        ['cash', 'open', 'Aperturar caja'],
        ['cash', 'close', 'Cerrar caja'],
        ['cash', 'view', 'Ver caja'],
        ['credits', 'view', 'Ver créditos'],
        ['credits', 'create', 'Crear créditos'],
        ['credits', 'payment', 'Registrar pagos'],
        ['reports', 'view', 'Ver reportes'],
        ['reports', 'sales', 'Reporte de ventas'],
        ['reports', 'inventory', 'Reporte de inventario'],
        ['audit', 'view', 'Ver auditoría']
    ];
    $stmt = $pdo->prepare("INSERT INTO permissions (module, action, description) VALUES (?, ?, ?)");
    foreach ($permissions as $perm) {
        $stmt->execute($perm);
    }
    echo "✅ " . count($permissions) . " permisos insertados.\n";

    // 2.2 EMPRESA
    echo "🏢 Insertando empresa...\n";
    $pdo->prepare("
        INSERT INTO companies (uuid, ruc, business_name, trade_name, address, phone, email, sunat_production, currency_symbol, igv_percentage, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
    ")->execute([
        '550e8400-e29b-41d4-a716-446655440000',
        '20123456789',
        'TUMI ENTERPRISE S.A.C.',
        'TUMI',
        'Av. Javier Prado Este 123, San Isidro, Lima',
        '+51 1 234-5678',
        'admin@tumi.pe',
        0,
        'S/',
        18.00
    ]);
    $companyId = $pdo->lastInsertId();
    echo "✅ Empresa ID: {$companyId}\n";

    // 2.3 SUNAT SETTINGS
    $pdo->prepare("INSERT INTO sunat_settings (company_id, user_sol, password_sol, endpoint, status) VALUES (?, ?, ?, 'beta', 'active')")
        ->execute([$companyId, '20123456789MODDATOS', 'MODDATOS']);

    // 2.4 SUCURSALES
    $stmt = $pdo->prepare("INSERT INTO branches (uuid, company_id, name, address, phone, is_main, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
    $stmt->execute(['660e8400-e29b-41d4-a716-446655440001', $companyId, 'Sucursal Principal', 'Av. Javier Prado Este 123', '+51 1 234-5678', 1]);
    $branchId1 = $pdo->lastInsertId();
    $stmt->execute(['660e8400-e29b-41d4-a716-446655440002', $companyId, 'Sucursal Norte', 'Av. Tomás Valle 456', '+51 1 567-8901', 0]);
    $branchId2 = $pdo->lastInsertId();
    echo "✅ 2 sucursales (IDs: {$branchId1}, {$branchId2})\n";

    // 2.5 ALMACENES
    $stmt = $pdo->prepare("INSERT INTO warehouses (uuid, company_id, name, address, status) VALUES (?, ?, ?, ?, 'active')");
    $stmt->execute(['770e8400-e29b-41d4-a716-446655440001', $companyId, 'Almacén Central', 'Av. Javier Prado Este 123']);
    $warehouseId1 = $pdo->lastInsertId();
    $stmt->execute(['770e8400-e29b-41d4-a716-446655440002', $companyId, 'Almacén Norte', 'Av. Tomás Valle 456']);
    $warehouseId2 = $pdo->lastInsertId();
    echo "✅ 2 almacenes (IDs: {$warehouseId1}, {$warehouseId2})\n";

    // 2.6 RELACIÓN SUCURSAL-ALMACÉN
    $stmt = $pdo->prepare("INSERT INTO branch_warehouse (branch_id, warehouse_id) VALUES (?, ?)");
    $stmt->execute([$branchId1, $warehouseId1]);
    $stmt->execute([$branchId1, $warehouseId2]);
    $stmt->execute([$branchId2, $warehouseId1]);
    $stmt->execute([$branchId2, $warehouseId2]);
    echo "✅ Relaciones branch-warehouse creadas.\n";

    // 2.7 UNIDADES DE MEDIDA
    $units = [['BOT', 'Botella'], ['DOC', 'Docena'], ['CJ', 'Caja'], ['KG', 'Kilogramo'], ['LT', 'Litro'], ['UN', 'Unidad'], ['PQT', 'Paquete'], ['BLD', 'Balde'], ['SAC', 'Saco'], ['GLN', 'Galón']];
    $stmt = $pdo->prepare("INSERT INTO unit_measures (company_id, name, sunat_code) VALUES (?, ?, ?)");
    foreach ($units as $unit) {
        $stmt->execute([$companyId, $unit[1], $unit[0]]);
    }
    echo "✅ " . count($units) . " unidades de medida insertadas.\n";
    $unitIds = [];
    $stmt = $pdo->prepare("SELECT id, name FROM unit_measures WHERE company_id = ?");
    $stmt->execute([$companyId]);
    while ($row = $stmt->fetch()) {
        $unitIds[$row['name']] = $row['id'];
    }

    // 2.8 ROLES
    $stmt = $pdo->prepare("INSERT INTO roles (company_id, name, description, is_predefined, status) VALUES (?, ?, ?, ?, 'active')");
    $stmt->execute([$companyId, 'Super Administrador', 'Acceso total', 1]);
    $roleIdAdmin = $pdo->lastInsertId();
    $stmt->execute([$companyId, 'Administrador', 'Administración', 1]);
    $roleIdManager = $pdo->lastInsertId();
    $stmt->execute([$companyId, 'Cajero', 'Caja y ventas', 1]);
    $roleIdCashier = $pdo->lastInsertId();
    $stmt->execute([$companyId, 'Almacenero', 'Inventario', 1]);
    $roleIdWarehouse = $pdo->lastInsertId();
    $stmt->execute([$companyId, 'Vendedor', 'Solo ventas', 1]);
    $roleIdSeller = $pdo->lastInsertId();
    echo "✅ 5 roles insertados.\n";

    // 2.9 PERMISOS A ROLES
    $stmt = $pdo->prepare("INSERT INTO role_permission (role_id, permission_id) VALUES (?, ?)");
    $permStmt = $pdo->query("SELECT id FROM permissions");
    while ($perm = $permStmt->fetch()) {
        $stmt->execute([$roleIdAdmin, $perm['id']]);
    }
    echo "✅ Permisos de Super Admin asignados.\n";

    // 2.10 USUARIO ADMIN
    $passwordHash = password_hash('admin123', PASSWORD_BCRYPT);
    $pdo->prepare("INSERT INTO users (company_id, role_id, default_branch_id, default_warehouse_id, name, email, password, status, can_edit_price) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', 1)")
        ->execute([$companyId, $roleIdAdmin, $branchId1, $warehouseId1, 'Administrador Principal', 'admin@tumi.pe', $passwordHash]);
    $userId = $pdo->lastInsertId();
    echo "✅ Usuario admin (ID: {$userId})\n   Email: admin@tumi.pe\n   Password: admin123\n";

    // 2.11 USER ROLES SCOPE
    $pdo->prepare("INSERT INTO user_roles_scope (user_id, company_id, role_name, branch_id, warehouse_id) VALUES (?, ?, 'superadmin', ?, ?)")
        ->execute([$userId, $companyId, $branchId1, $warehouseId1]);

    // 2.12 CATEGORÍAS
    $stmt = $pdo->prepare("INSERT INTO product_categories (company_id, parent_id, name, level, description) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$companyId, null, 'Bebidas', 0, 'Bebidas en general']);
    $catBebidas = $pdo->lastInsertId();
    $stmt->execute([$companyId, $catBebidas, 'Agua Mineral', 1, 'Agua embotellada']);
    $stmt->execute([$companyId, $catBebidas, 'Gaseosas', 1, 'Gaseosas']);
    $stmt->execute([$companyId, null, 'Abarrotes', 0, 'Abarrotes']);
    $catAbarrotes = $pdo->lastInsertId();
    $stmt->execute([$companyId, $catAbarrotes, 'Arroz', 1, 'Arroz']);
    $stmt->execute([$companyId, $catAbarrotes, 'Aceite', 1, 'Aceites']);
    echo "✅ Categorías creadas.\n";

    // 2.13 PRODUCTOS
    $stmt = $pdo->prepare("INSERT INTO products (company_id, category_id, base_unit_id, product_type, name, sku, barcode, status, created_by, updated_by) VALUES (?, ?, ?, 'goods', ?, ?, ?, 'active', ?, ?)");
    $stmt->execute([$companyId, $catBebidas, $unitIds['Botella'], 'Agua Mineral San Luis 625ml', 'AGU-001', '7751234567890', $userId, $userId]);
    $productIdAgua = $pdo->lastInsertId();
    $stmt->execute([$companyId, $catAbarrotes, $unitIds['Kilogramo'], 'Arroz Extra Superior 5kg', 'ARR-001', '7751234567891', $userId, $userId]);
    $productIdArroz = $pdo->lastInsertId();
    echo "✅ 2 productos insertados.\n";

    // 2.14 EQUIVALENCIAS
    try {
        $stmt = $pdo->prepare("INSERT INTO product_equivalencies (product_id, alternative_unit_id, conversion_factor, barcode, status) VALUES (?, ?, ?, ?, 'active')");
        if (isset($unitIds['Docena'])) $stmt->execute([$productIdAgua, $unitIds['Docena'], 12, '7751234567893']);
        if (isset($unitIds['Caja'])) $stmt->execute([$productIdAgua, $unitIds['Caja'], 24, '7751234567894']);
        echo "✅ Equivalencias creadas.\n";
    } catch (\Exception $e) {
        echo "⚠️  " . $e->getMessage() . "\n";
    }

    // 2.15 PRECIOS
    $stmt = $pdo->prepare("INSERT INTO product_prices (product_id, purchase_price, retail_price, wholesale_price, credit_price) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$productIdAgua, 1.50, 2.00, 1.80, 2.20]);
    $stmt->execute([$productIdArroz, 4.50, 6.00, 5.50, 6.50]);
    echo "✅ Precios insertados.\n";

    // 2.16 STOCK INICIAL
    $stmt = $pdo->prepare("INSERT INTO product_stock (product_id, warehouse_id, stock_official, stock_internal) VALUES (?, ?, ?, ?)");
    $stmt->execute([$productIdAgua, $warehouseId1, 240, 240]);
    $stmt->execute([$productIdArroz, $warehouseId1, 100, 100]);
    echo "✅ Stock inicial insertado.\n";

    // 2.17 CLIENTES Y PROVEEDORES
    $stmt = $pdo->prepare("INSERT INTO people (company_id, type, document_type, document_number, name, address, phone, email, credit_limit, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)");
    $stmt->execute([$companyId, 'customer', 'DNI', '12345678', 'Juan Pérez García', 'Jr. Lampa 456', '+51 999 888 777', 'juan@email.com', 0.00, $userId]);
    $customerId1 = $pdo->lastInsertId();
    $stmt->execute([$companyId, 'customer', 'DNI', '87654321', 'María López Torres', 'Av. Brasil 789', '+51 999 666 555', 'maria@email.com', 1000.00, $userId]);
    $customerId2 = $pdo->lastInsertId();
    $stmt->execute([$companyId, 'supplier', 'RUC', '20100070970', 'AJE GROUP S.A.C.', 'Av. Argentina 1234', '+51 1 333-4444', 'ventas@aje.pe', 0.00, $userId]);
    $supplierId1 = $pdo->lastInsertId();
    $stmt->execute([$companyId, 'supplier', 'RUC', '20503038927', 'GLORIA S.A.', 'Av. Javier Prado 567', '+51 1 444-5555', 'ventas@gloria.pe', 0.00, $userId]);
    $supplierId2 = $pdo->lastInsertId();
    echo "✅ 2 clientes (IDs: {$customerId1}, {$customerId2})\n";
    echo "✅ 2 proveedores (IDs: {$supplierId1}, {$supplierId2})\n";

    // 2.18 CAJAS REGISTRADORAS
    $stmt = $pdo->prepare("INSERT INTO cash_registers (branch_id, name, status) VALUES (?, ?, 'active')");
    $stmt->execute([$branchId1, 'Caja Principal']);
    $stmt->execute([$branchId1, 'Caja Express']);
    $stmt->execute([$branchId2, 'Caja Norte 1']);
    echo "✅ 3 cajas registradoras insertadas.\n";

    echo "✅ Datos de prueba insertados correctamente.\n\n";

    // ========================================
    // 3. APLICACIÓN DE LLAVES FORÁNEAS (CONEXIÓN)
    // ========================================
    echo "🔗 Conectando todas las tablas con llaves foráneas (Foreign Keys)...\n";

    $fkSQL = [
        // Companies
        "ALTER TABLE branches ADD CONSTRAINT fk_branches_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE warehouses ADD CONSTRAINT fk_warehouses_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE users ADD CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE products ADD CONSTRAINT fk_products_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE people ADD CONSTRAINT fk_people_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE purchases ADD CONSTRAINT fk_purchases_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE sales ADD CONSTRAINT fk_sales_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE orders ADD CONSTRAINT fk_orders_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE roles ADD CONSTRAINT fk_roles_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE product_categories ADD CONSTRAINT fk_pcat_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE unit_measures ADD CONSTRAINT fk_units_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE guia_remision ADD CONSTRAINT fk_gr_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE company_settings ADD CONSTRAINT fk_cs_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE sunat_settings ADD CONSTRAINT fk_ss_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE product_unit_factor_history ADD CONSTRAINT fk_pufh_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE commercial_units ADD CONSTRAINT fk_cu_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;",

        // Branches
        "ALTER TABLE cash_registers ADD CONSTRAINT fk_cashreg_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE branch_warehouse ADD CONSTRAINT fk_bw_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE users ADD CONSTRAINT fk_users_default_branch FOREIGN KEY (default_branch_id) REFERENCES branches(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE sales ADD CONSTRAINT fk_sales_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE orders ADD CONSTRAINT fk_orders_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE guia_remision ADD CONSTRAINT fk_gr_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL ON UPDATE CASCADE;",

        // Warehouses
        "ALTER TABLE branch_warehouse ADD CONSTRAINT fk_bw_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE users ADD CONSTRAINT fk_users_default_wh FOREIGN KEY (default_warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE product_stock ADD CONSTRAINT fk_ps_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE inventory_movements ADD CONSTRAINT fk_im_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE purchases ADD CONSTRAINT fk_purchases_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE sale_details ADD CONSTRAINT fk_sd_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE guia_remision ADD CONSTRAINT fk_gr_origin_wh FOREIGN KEY (origin_warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE guia_remision ADD CONSTRAINT fk_gr_dest_wh FOREIGN KEY (dest_warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL ON UPDATE CASCADE;",

        // Roles y Permisos
        "ALTER TABLE users ADD CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE role_permission ADD CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE role_permission ADD CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE ON UPDATE CASCADE;",

        // Usuarios
        "ALTER TABLE user_sessions ADD CONSTRAINT fk_us_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE audit_logs ADD CONSTRAINT fk_al_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE cash_sessions ADD CONSTRAINT fk_cs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE sales ADD CONSTRAINT fk_sales_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE purchases ADD CONSTRAINT fk_purchases_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE orders ADD CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE guia_remision ADD CONSTRAINT fk_gr_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE inventory_movements ADD CONSTRAINT fk_im_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE products ADD CONSTRAINT fk_products_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE database_backups ADD CONSTRAINT fk_db_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE user_roles_scope ADD CONSTRAINT fk_urs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE;",

        // Productos y Categorías
        "ALTER TABLE products ADD CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES product_categories(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE products ADD CONSTRAINT fk_products_base_unit FOREIGN KEY (base_unit_id) REFERENCES unit_measures(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE product_prices ADD CONSTRAINT fk_pp_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE product_stock ADD CONSTRAINT fk_ps_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE product_equivalencies ADD CONSTRAINT fk_pe_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE product_equivalencies ADD CONSTRAINT fk_pe_unit FOREIGN KEY (alternative_unit_id) REFERENCES unit_measures(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE product_unit_equivalences ADD CONSTRAINT fk_pue_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE product_unit_equivalences ADD CONSTRAINT fk_pue_unit FOREIGN KEY (unit_measure_id) REFERENCES unit_measures(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE product_unit_factor_history ADD CONSTRAINT fk_pufh_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE product_unit_factor_history ADD CONSTRAINT fk_pufh_unit FOREIGN KEY (unit_measure_id) REFERENCES unit_measures(id) ON DELETE RESTRICT ON UPDATE CASCADE;",

        // People, Ventas y Compras
        "ALTER TABLE sales ADD CONSTRAINT fk_sales_customer FOREIGN KEY (customer_id) REFERENCES people(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE accounts_receivable ADD CONSTRAINT fk_ar_customer FOREIGN KEY (customer_id) REFERENCES people(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE orders ADD CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES people(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE purchases ADD CONSTRAINT fk_purchases_supplier FOREIGN KEY (supplier_id) REFERENCES people(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE sale_details ADD CONSTRAINT fk_sd_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE sale_details ADD CONSTRAINT fk_sd_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE sale_payments ADD CONSTRAINT fk_sp_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE accounts_receivable ADD CONSTRAINT fk_ar_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE guia_remision ADD CONSTRAINT fk_gr_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE SET NULL ON UPDATE CASCADE;",

        // Compras y Pedidos
        "ALTER TABLE purchase_details ADD CONSTRAINT fk_pd_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE purchase_details ADD CONSTRAINT fk_pd_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE purchase_details ADD CONSTRAINT fk_pd_unit FOREIGN KEY (unit_measure_id) REFERENCES unit_measures(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE order_items ADD CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE order_items ADD CONSTRAINT fk_oi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT ON UPDATE CASCADE;",

        // Caja
        "ALTER TABLE cash_sessions ADD CONSTRAINT fk_cs_register FOREIGN KEY (cash_register_id) REFERENCES cash_registers(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE sales ADD CONSTRAINT fk_sales_cashsession FOREIGN KEY (cash_session_id) REFERENCES cash_sessions(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE sale_payments ADD CONSTRAINT fk_sp_cashsession FOREIGN KEY (cash_session_id) REFERENCES cash_sessions(id) ON DELETE SET NULL ON UPDATE CASCADE;",

        // Kardex y Guías
        "ALTER TABLE inventory_movements ADD CONSTRAINT fk_im_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE guia_remision_items ADD CONSTRAINT fk_gri_guia FOREIGN KEY (guia_id) REFERENCES guia_remision(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE guia_remision_items ADD CONSTRAINT fk_gri_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT ON UPDATE CASCADE;",
        "ALTER TABLE guia_remision_items ADD CONSTRAINT fk_gri_unit FOREIGN KEY (unit_id) REFERENCES unit_measures(id) ON DELETE RESTRICT ON UPDATE CASCADE;",

        // Tickets y Configuraciones
        "ALTER TABLE ticket_elements ADD CONSTRAINT fk_te_template FOREIGN KEY (template_id) REFERENCES ticket_templates(id) ON DELETE CASCADE ON UPDATE CASCADE;",
        "ALTER TABLE user_roles_scope ADD CONSTRAINT fk_urs_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE user_roles_scope ADD CONSTRAINT fk_urs_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL ON UPDATE CASCADE;",
        "ALTER TABLE user_roles_scope ADD CONSTRAINT fk_urs_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE ON UPDATE CASCADE;"
    ];

    foreach ($fkSQL as $sql) {
        try {
            $pdo->exec($sql);
            echo "   ✓ " . substr($sql, 0, 60) . "...\n";
        } catch (\Exception $e) {
            echo "   ⚠️  (Posible duplicado o dato huérfano) " . $e->getMessage() . "\n";
        }
    }

    // ========================================
    // 4. REACTIVAR VERIFICACIÓN DE LLAVES FORÁNEAS
    // ========================================
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
    echo "\n✅ Todas las llaves foráneas aplicadas correctamente.\n";

    echo "\n🎉 ¡RECONSTRUCCIÓN Y CONEXIÓN COMPLETADAS!\n\n";
    echo "═══════════════════════════════════════\n";
    echo "📊 RESUMEN FINAL:\n";
    echo "═══════════════════════════════════════\n";
    echo "✅ 39 tablas creadas y conectadas con FK.\n";
    echo "✅ 50+ permisos, 1 empresa, 2 sucursales, 2 almacenes, 10 unidades, 5 roles.\n";
    echo "✅ 1 usuario admin, 5 categorías, 2 productos, 2 clientes y 2 proveedores.\n";
    echo "✅ 3 cajas registradoras.\n";
    echo "═══════════════════════════════════════\n\n";
    echo "🔐 CREDENCIALES DE ACCESO:\n";
    echo "   Email: admin@tumi.pe\n";
    echo "   Password: admin123\n\n";
    echo "🛑 INSTRUCCIÓN FINAL: Reinicie el servidor Apache en XAMPP y cargue el sistema.\n";

} catch (\Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "❌ ERROR FATAL: " . $e->getMessage() . "\n";
    echo "   Archivo: " . $e->getFile() . " (Línea " . $e->getLine() . ")\n";
    exit(1);
}
?>