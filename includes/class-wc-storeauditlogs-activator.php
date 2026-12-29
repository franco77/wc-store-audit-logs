<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Encargada de la creación/actualización del esquema de base de datos
 * del plugin y de verificar la dependencia de WooCommerce en activación.
 */
class WC_StoreAuditLogs_Activator
{
    public static function activate()
    {
        if (!class_exists('WooCommerce')) {
            deactivate_plugins(plugin_basename(WC_STOREAUDITLOGS_PLUGIN_FILE));
            wp_die(
                esc_html__('WC Store Audit Logs requiere que WooCommerce esté instalado y activo.', 'wc-store-audit-logs'),
                esc_html__('Error de activación del plugin', 'wc-store-audit-logs'),
                array('back_link' => true)
            );
        }

        self::create_table();
        WC_StoreAuditLogs_Maintenance::schedule();
    }

    /**
     * Crea (o actualiza, vía dbDelta) la tabla de auditoría. Idempotente:
     * puede llamarse en cada activación/actualización sin efectos adversos.
     */
    public static function create_table()
    {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'store_audit_logs';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            action_type VARCHAR(50) NOT NULL,
            product_id BIGINT UNSIGNED NULL,
            old_value TEXT NULL,
            new_value TEXT NULL,
            extra_data TEXT NULL,
            ip_address VARCHAR(45) NULL,
            user_agent TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY action_created (action_type,created_at),
            KEY product_id (product_id),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        // El índice simple de la versión 1.0.0 sobra: action_created ya cubre
        // las búsquedas por action_type. dbDelta nunca elimina índices.
        $indexes = $wpdb->get_col("SHOW INDEX FROM {$table_name}", 2);
        if (in_array('action_type', $indexes, true) && in_array('action_created', $indexes, true)) {
            $wpdb->query("ALTER TABLE {$table_name} DROP INDEX action_type");
        }

        update_option('wc_storeauditlogs_db_version', WC_STOREAUDITLOGS_DB_VERSION);
    }
}
