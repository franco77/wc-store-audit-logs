<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registra cambios en cupones (monto, tipo de descuento, expiración,
 * límites y restricciones de uso).
 */
class WC_StoreAuditLogs_Hooks_Coupon
{
    /**
     * Campos de WC_Coupon a comparar entre el estado anterior y el nuevo.
     * Cubren las pestañas "General" y "Restricciones/límites de uso" del
     * metabox de cupón.
     */
    private static $watched_fields = array(
        'amount',
        'discount_type',
        'date_expires',
        'usage_limit',
        'usage_limit_per_user',
        'individual_use',
        'minimum_amount',
        'maximum_amount',
        'free_shipping',
    );

    public static function register()
    {
        // WC_Coupon no define $object_type, así que WooCommerce dispara el hook
        // genérico "data". Se registra también el nombre específico por si una
        // versión futura lo define; en cada guardado solo se dispara uno.
        add_action('woocommerce_before_data_object_save', array(__CLASS__, 'log_coupon_change'), 10, 1);
        add_action('woocommerce_before_coupon_object_save', array(__CLASS__, 'log_coupon_change'), 10, 1);
    }

    /**
     * Se ejecuta justo antes de guardar: $coupon ya tiene los valores nuevos
     * en memoria pero aún no persistidos, así que se compara contra una
     * lectura fresca desde la BD para obtener los valores previos.
     * ("woocommerce_coupon_options_save" no sirve: se dispara después.)
     */
    public static function log_coupon_change($coupon)
    {
        if (!$coupon instanceof WC_Coupon) {
            return;
        }

        $post_id = $coupon->get_id();
        if (!$post_id || !array_intersect_key($coupon->get_changes(), array_flip(self::$watched_fields))) {
            return;
        }

        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }

        if (!current_user_can('edit_shop_coupons')) {
            return;
        }

        $original = new WC_Coupon($post_id);

        $old = array();
        $new = array();

        foreach (self::$watched_fields as $field) {
            $getter = 'get_' . $field;
            if (!method_exists($original, $getter)) {
                continue;
            }

            $old_value = self::normalize_value($original->$getter());
            $new_value = self::normalize_value($coupon->$getter());

            if ($old_value !== $new_value) {
                $old[$field] = $old_value;
                $new[$field] = $new_value;
            }
        }

        if (empty($new)) {
            return;
        }

        WC_StoreAuditLogs_Logger::log_event(
            WC_StoreAuditLogs_Logger::ACTION_COUPON_CHANGE,
            null,
            $old,
            $new,
            array(
                'coupon_id' => $post_id,
                'code'      => $coupon->get_code(),
            )
        );
    }

    private static function normalize_value($value)
    {
        if ($value instanceof WC_DateTime) {
            return $value->date('Y-m-d');
        }

        return $value;
    }
}
