<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registra la eliminación permanente de productos. Enviar un producto a
 * la papelera es una acción reversible y deliberadamente NO se registra
 * como eliminación.
 */
class WC_StoreAuditLogs_Hooks_Deletion
{
    public static function register()
    {
        add_action('before_delete_post', array(__CLASS__, 'log_product_deletion'), 10, 1);
    }

    /**
     * "before_delete_post" solo se dispara en borrado permanente (papelera
     * -> eliminar definitivamente, o wp_delete_post($id, true)), nunca al
     * mover un post a la papelera. Se captura el snapshot del producto
     * aquí mismo porque, en este punto, la fila todavía existe en BD.
     */
    public static function log_product_deletion($post_id)
    {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }

        if ('product' !== get_post_type($post_id)) {
            return;
        }

        if (!current_user_can('delete_products')) {
            return;
        }

        $product = wc_get_product($post_id);
        if (!$product instanceof WC_Product) {
            return;
        }

        WC_StoreAuditLogs_Logger::log_event(
            WC_StoreAuditLogs_Logger::ACTION_PRODUCT_DELETED,
            $post_id,
            array(
                'name'          => $product->get_name(),
                'sku'           => $product->get_sku(),
                'type'          => $product->get_type(),
                'regular_price' => $product->get_regular_price(),
                'status'        => $product->get_status(),
            ),
            null
        );
    }
}
