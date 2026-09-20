<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registra el menú "Auditoría de Tienda" en el panel de administración.
 */
class WC_StoreAuditLogs_Admin_Menu
{
    public static function register_menu()
    {
        add_menu_page(
            __('Auditoría de Tienda', 'wc-store-audit-logs'),
            __('Auditoría de Tienda', 'wc-store-audit-logs'),
            WC_StoreAuditLogs_Capabilities::VIEW,
            'wc-store-audit-logs',
            array(__CLASS__, 'render_page'),
            'dashicons-list-view',
            56
        );
    }

    public static function render_page()
    {
        // Defensa en profundidad: add_menu_page() ya bloquea el acceso por
        // capability, pero se verifica de nuevo explícitamente aquí.
        if (!current_user_can(WC_StoreAuditLogs_Capabilities::VIEW)) {
            wp_die(esc_html__('No tienes permisos suficientes para ver esta página.', 'wc-store-audit-logs'));
        }

        WC_StoreAuditLogs_Admin_Page::render();
    }
}
