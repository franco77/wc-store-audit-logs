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
        add_action('woocommerce_coupon_options_save', array(__CLASS__, 'log_coupon_change'), 10, 2);
    }

    /**
     * "woocommerce_coupon_options_save" cubre en un solo disparo todas las
     * pestañas del metabox de cupón. El objeto $coupon recibido ya tiene
     * los valores nuevos aplicados en memoria pero aún no persistidos, así
     * que se compara contra una lectura fresca desde la BD para obtener
     * los valores previos.
     */
    public static function log_coupon_change($post_id, $coupon)
    {
        if (!$post_id || !$coupon instanceof WC_Coupon) {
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
