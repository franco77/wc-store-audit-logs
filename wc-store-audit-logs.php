<?php

/**
 * Plugin Name: WC Store Audit Logs
 * Description: Sistema de auditoría ligero para WooCommerce: registra cambios críticos de precio, stock, productos y cupones desde el panel de administración, sin impacto en el frontend ni en el proceso de compra.
 * Version: 1.0.0
 * Author: Juan David Franco
 * Author URI: https://www.francojuandavid.com
 * Text Domain: wc-store-audit-logs
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.6
 * WC requires at least: 3.0
 * WC tested up to: 11.0
 * Requires PHP: 7.4
 * Network: false
 */

// Evitar acceso directo
if (!defined('ABSPATH')) {
    exit;
}

// Definir constantes
define('WC_STOREAUDITLOGS_VERSION', '1.0.0');
define('WC_STOREAUDITLOGS_DB_VERSION', '1.0.0');
define('WC_STOREAUDITLOGS_PLUGIN_FILE', __FILE__);
define('WC_STOREAUDITLOGS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WC_STOREAUDITLOGS_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Declarar compatibilidad con HPOS (High-Performance Order Storage).
 * El plugin no toca datos de pedidos en ningún momento, pero WooCommerce
 * muestra avisos de incompatibilidad a cualquier plugin relacionado que
 * no declare esto explícitamente.
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/class-wc-storeauditlogs-activator.php';

register_activation_hook(__FILE__, array('WC_StoreAuditLogs_Activator', 'activate'));

/**
 * Salvaguarda explícita: solo quien tiene la capacidad de activar/desactivar
 * plugins (administradores) puede desactivar este plugin. WordPress ya
 * restringe esto de forma nativa vía la capability "activate_plugins",
 * pero se deja constancia explícita porque el requisito lo pide.
 */
register_deactivation_hook(__FILE__, function () {
    if (!current_user_can('activate_plugins')) {
        wp_die(esc_html__('No tienes permisos suficientes para desactivar este plugin.', 'wc-store-audit-logs'));
    }
});

/**
 * Verifica/crea la tabla si la versión de esquema cambió (idempotente vía
 * dbDelta). Cubre el caso de reactivar el plugin tras una actualización.
 */
add_action('plugins_loaded', 'wc_storeauditlogs_check_db_version');
function wc_storeauditlogs_check_db_version()
{
    if (!class_exists('WooCommerce')) {
        return;
    }
    if (get_option('wc_storeauditlogs_db_version') !== WC_STOREAUDITLOGS_DB_VERSION) {
        WC_StoreAuditLogs_Activator::create_table();
    }
}

/**
 * Todo lo que sigue solo se carga en el panel de administración. Ni
 * siquiera se hace require_once de estos archivos en el frontend, para
 * garantizar cero impacto en la tienda pública y el checkout.
 */
if (is_admin()) {
    require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/class-wc-storeauditlogs-capabilities.php';
    require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/class-wc-storeauditlogs-logger.php';
    require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/class-wc-storeauditlogs-hooks-product.php';
    require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/class-wc-storeauditlogs-hooks-deletion.php';
    require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/class-wc-storeauditlogs-hooks-coupon.php';
    require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/admin/class-wc-storeauditlogs-admin-menu.php';
    require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/admin/class-wc-storeauditlogs-admin-page.php';

    add_action('init', array('WC_StoreAuditLogs_Hooks_Product', 'register'));
    add_action('init', array('WC_StoreAuditLogs_Hooks_Deletion', 'register'));
    add_action('init', array('WC_StoreAuditLogs_Hooks_Coupon', 'register'));
    add_action('admin_menu', array('WC_StoreAuditLogs_Admin_Menu', 'register_menu'));

    WC_StoreAuditLogs_Admin_Page::register();
}
