<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Único punto de escritura en la tabla de auditoría. Todas las clases de
 * hooks llaman a log_event() en vez de tocar $wpdb directamente, lo que
 * mantiene el formato de los registros consistente en un solo lugar.
 */
class WC_StoreAuditLogs_Logger
{
    const ACTION_PRICE_CHANGE    = 'price_change';
    const ACTION_STOCK_CHANGE    = 'stock_change';
    const ACTION_PRODUCT_CREATED = 'product_created';
    const ACTION_PRODUCT_DELETED = 'product_deleted';
    const ACTION_COUPON_CHANGE   = 'coupon_change';

    /**
     * @param string     $action_type Una de las constantes ACTION_* de esta clase.
     * @param int|null   $product_id  ID de producto/variación asociado, o null (p.ej. cupones).
     * @param mixed      $old_value   Escalar o array; los arrays se codifican como JSON.
     * @param mixed      $new_value   Escalar o array; los arrays se codifican como JSON.
     * @param array      $extra_data  Contexto adicional opcional, se codifica como JSON.
     * @param int|null   $user_id     Por defecto, el usuario actual.
     * @return int|false ID insertado, o false si falló el insert.
     */
    public static function log_event($action_type, $product_id, $old_value, $new_value, $extra_data = array(), $user_id = null)
    {
        global $wpdb;

        if (is_array($old_value) || is_object($old_value)) {
            $old_value = wp_json_encode($old_value);
        }
        if (is_array($new_value) || is_object($new_value)) {
            $new_value = wp_json_encode($new_value);
        }

        $data = array(
            'user_id'     => null !== $user_id ? absint($user_id) : get_current_user_id(),
            'action_type' => sanitize_key($action_type),
            'product_id'  => $product_id ? absint($product_id) : null,
            'old_value'   => null !== $old_value ? (string) $old_value : null,
            'new_value'   => null !== $new_value ? (string) $new_value : null,
            'extra_data'  => !empty($extra_data) ? wp_json_encode($extra_data) : null,
            'ip_address'  => self::get_client_ip(),
            'user_agent'  => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : null,
            'created_at'  => current_time('mysql'),
        );

        $formats = array('%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s');

        // Insert directo vía $wpdb->insert() para máxima eficiencia, sin ORM.
        // Un fallo al registrar el evento nunca debe interrumpir el guardado
        // del producto/cupón que lo originó, por eso no se lanzan excepciones.
        $wpdb->insert($wpdb->prefix . 'store_audit_logs', $data, $formats);

        return $wpdb->insert_id;
    }

    /**
     * Obtiene la IP del cliente honrando cabeceras de proxy comunes,
     * con fallback a REMOTE_ADDR. Siempre sanitizada y validada como IP.
     */
    private static function get_client_ip()
    {
        $headers = array('HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR');

        foreach ($headers as $header) {
            if (empty($_SERVER[$header])) {
                continue;
            }

            $ip = sanitize_text_field(wp_unslash($_SERVER[$header]));
            $ip = trim(explode(',', $ip)[0]);

            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return '';
    }
}
