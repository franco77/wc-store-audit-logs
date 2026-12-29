<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registra cambios de precio, cambios de stock/inventario manual y
 * creación de productos (incluyendo variaciones de productos variables).
 *
 * Nota de diseño: en vez de "save_post_product" (que se dispara varias
 * veces por cada guardado y no da acceso limpio al valor previo) se usa
 * "woocommerce_before_product_object_save", que WooCommerce dispara una
 * única vez por cada $product->save() real -ya sea desde la pantalla de
 * edición clásica, quick-edit o bulk-edit-, evitando así duplicados y
 * falsos positivos por autosave/revisiones.
 */
class WC_StoreAuditLogs_Hooks_Product
{
    private static $watched_fields = array('regular_price', 'sale_price', 'stock_quantity', 'stock_status', 'manage_stock');

    public static function register()
    {
        add_action('woocommerce_before_product_object_save', array(__CLASS__, 'log_product_changes'), 10, 1);
        add_action('woocommerce_before_product_variation_object_save', array(__CLASS__, 'log_product_changes'), 10, 1);
        add_action('woocommerce_new_product', array(__CLASS__, 'log_product_created'), 10, 1);
    }

    /**
     * Compara el producto que se está guardando contra una lectura fresca
     * desde la base de datos (el estado justo antes de este guardado) para
     * detectar cambios reales de precio y de stock.
     */
    public static function log_product_changes($product)
    {
        if (!$product instanceof WC_Product) {
            return;
        }

        $product_id = $product->get_id();

        // product_id = 0 significa que el producto todavía no existe en BD
        // (se está creando); ese caso lo maneja log_product_created().
        if (!$product_id || !current_user_can('edit_products')) {
            return;
        }

        // Se comprueba antes de leer el original: la mayoría de guardados no
        // tocan precio ni stock y así no cuestan ninguna consulta.
        $changes = $product->get_changes();
        if (!array_intersect_key($changes, array_flip(self::$watched_fields))) {
            return;
        }

        $original = wc_get_product($product_id);
        if (!$original instanceof WC_Product) {
            return;
        }

        self::maybe_log_price_change($product, $original, $changes);
        self::maybe_log_stock_change($product, $original, $changes);
    }

    private static function maybe_log_price_change($product, $original, $changes)
    {
        if (!array_key_exists('regular_price', $changes) && !array_key_exists('sale_price', $changes)) {
            return;
        }

        $old = array(
            'regular_price' => $original->get_regular_price(),
            'sale_price'    => $original->get_sale_price(),
        );
        $new = array(
            'regular_price' => $product->get_regular_price(),
            'sale_price'    => $product->get_sale_price(),
        );

        if ($old === $new) {
            return;
        }

        WC_StoreAuditLogs_Logger::log_event(
            WC_StoreAuditLogs_Logger::ACTION_PRICE_CHANGE,
            $product->get_id(),
            $old,
            $new,
            self::get_extra_data($product)
        );
    }

    private static function maybe_log_stock_change($product, $original, $changes)
    {
        $watched_fields = array('stock_quantity', 'stock_status', 'manage_stock');
        if (!array_intersect($watched_fields, array_keys($changes))) {
            return;
        }

        $old = array(
            'stock_quantity' => $original->get_stock_quantity(),
            'stock_status'   => $original->get_stock_status(),
            'manage_stock'   => $original->get_manage_stock(),
        );
        $new = array(
            'stock_quantity' => $product->get_stock_quantity(),
            'stock_status'   => $product->get_stock_status(),
            'manage_stock'   => $product->get_manage_stock(),
        );

        if ($old === $new) {
            return;
        }

        WC_StoreAuditLogs_Logger::log_event(
            WC_StoreAuditLogs_Logger::ACTION_STOCK_CHANGE,
            $product->get_id(),
            $old,
            $new,
            self::get_extra_data($product)
        );
    }

    public static function log_product_created($product_id)
    {
        if (!current_user_can('edit_products')) {
            return;
        }

        $product = wc_get_product($product_id);
        if (!$product instanceof WC_Product) {
            return;
        }

        WC_StoreAuditLogs_Logger::log_event(
            WC_StoreAuditLogs_Logger::ACTION_PRODUCT_CREATED,
            $product_id,
            null,
            array(
                'name'          => $product->get_name(),
                'sku'           => $product->get_sku(),
                'type'          => $product->get_type(),
                'regular_price' => $product->get_regular_price(),
                'status'        => $product->get_status(),
            )
        );
    }

    /**
     * Para variaciones se guarda el ID del padre en extra_data, ya que
     * product_id apunta a la variación (donde realmente ocurrió el cambio).
     */
    private static function get_extra_data($product)
    {
        if ($product instanceof WC_Product_Variation) {
            return array('parent_id' => $product->get_parent_id());
        }

        return array();
    }
}
