<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Tabla paginada (50 registros por página) de la lista de auditoría, con
 * filtros por usuario, acción, producto y rango de fechas. Sin checkbox
 * ni bulk actions: no existe ninguna acción de borrado/edición por fila.
 */
class WC_StoreAuditLogs_List_Table extends WP_List_Table
{
    const PER_PAGE = 50;

    private $action_labels = array(
        WC_StoreAuditLogs_Logger::ACTION_PRICE_CHANGE    => 'Cambio de precio',
        WC_StoreAuditLogs_Logger::ACTION_STOCK_CHANGE    => 'Cambio de stock',
        WC_StoreAuditLogs_Logger::ACTION_PRODUCT_CREATED => 'Producto creado',
        WC_StoreAuditLogs_Logger::ACTION_PRODUCT_DELETED => 'Producto eliminado',
        WC_StoreAuditLogs_Logger::ACTION_COUPON_CHANGE   => 'Cambio de cupón',
    );

    public function __construct()
    {
        parent::__construct(array(
            'singular' => 'audit_log',
            'plural'   => 'audit_logs',
            'ajax'     => false,
        ));
    }

    public function get_columns()
    {
        return array(
            'created_at'  => __('Fecha', 'wc-store-audit-logs'),
            'user'        => __('Usuario', 'wc-store-audit-logs'),
            'action_type' => __('Acción', 'wc-store-audit-logs'),
            'product'     => __('Producto', 'wc-store-audit-logs'),
            'old_value'   => __('Valor anterior', 'wc-store-audit-logs'),
            'new_value'   => __('Valor nuevo', 'wc-store-audit-logs'),
            'ip_address'  => __('IP', 'wc-store-audit-logs'),
        );
    }

    /**
     * Consulta indexada y sin JOINs: un solo COUNT y un solo SELECT con
     * LIMIT/OFFSET, filtrados por columnas que ya tienen índice propio
     * (user_id, action_type, product_id, created_at).
     */
    public function prepare_items()
    {
        global $wpdb;

        $table = $wpdb->prefix . 'store_audit_logs';

        $this->_column_headers = array($this->get_columns(), array(), array());

        list($where, $params) = self::build_where_clause();

        $current_page = $this->get_pagenum();
        $offset       = ($current_page - 1) * self::PER_PAGE;

        $total_items = (int) $wpdb->get_var(
            $params
                ? $wpdb->prepare("SELECT COUNT(id) FROM {$table} {$where}", $params)
                : "SELECT COUNT(id) FROM {$table} {$where}"
        );

        $query_params = array_merge($params, array(self::PER_PAGE, $offset));

        $this->items = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $query_params
            ),
            ARRAY_A
        );

        $this->set_pagination_args(array(
            'total_items' => $total_items,
            'per_page'    => self::PER_PAGE,
            'total_pages' => (int) ceil($total_items / self::PER_PAGE),
        ));
    }

    /**
     * Construye el WHERE + parámetros a partir de los filtros activos en
     * $_GET. Estático y sin dependencia del constructor de WP_List_Table
     * (que requiere el bootstrap completo de pantallas de wp-admin) porque
     * WC_StoreAuditLogs_Admin_Page::handle_export() lo reutiliza para que
     * la exportación CSV respete los mismos filtros que la tabla en
     * pantalla, sin duplicar la lógica de filtrado.
     */
    public static function build_where_clause()
    {
        $where  = array('1=1');
        $params = array();

        if (!empty($_GET['filter_user'])) {
            $where[]  = 'user_id = %d';
            $params[] = absint($_GET['filter_user']);
        }

        if (!empty($_GET['filter_action'])) {
            $where[]  = 'action_type = %s';
            $params[] = sanitize_key(wp_unslash($_GET['filter_action']));
        }

        if (!empty($_GET['filter_product'])) {
            $where[]  = 'product_id = %d';
            $params[] = absint($_GET['filter_product']);
        }

        if (!empty($_GET['filter_date_from'])) {
            $date = self::sanitize_date($_GET['filter_date_from']);
            if ($date) {
                $where[]  = 'created_at >= %s';
                $params[] = $date . ' 00:00:00';
            }
        }

        if (!empty($_GET['filter_date_to'])) {
            $date = self::sanitize_date($_GET['filter_date_to']);
            if ($date) {
                $where[]  = 'created_at <= %s';
                $params[] = $date . ' 23:59:59';
            }
        }

        return array('WHERE ' . implode(' AND ', $where), $params);
    }

    private static function sanitize_date($value)
    {
        $value = sanitize_text_field(wp_unslash($value));
        $date  = DateTime::createFromFormat('Y-m-d', $value);
        return $date ? $date->format('Y-m-d') : '';
    }

    public function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'created_at':
                return esc_html($item['created_at']);

            case 'user':
                $user = get_userdata($item['user_id']);
                return $user ? esc_html($user->display_name) : esc_html__('(usuario eliminado)', 'wc-store-audit-logs');

            case 'action_type':
                $label = isset($this->action_labels[$item['action_type']]) ? $this->action_labels[$item['action_type']] : $item['action_type'];
                return esc_html($label);

            case 'product':
                return $this->render_product_column($item);

            case 'old_value':
            case 'new_value':
                return $this->render_value_column($item[$column_name]);

            case 'ip_address':
                return esc_html($item['ip_address']);

            default:
                return '';
        }
    }

    private function render_product_column($item)
    {
        if (empty($item['product_id'])) {
            return '&#8212;';
        }

        $edit_link = get_edit_post_link($item['product_id']);
        $title     = get_the_title($item['product_id']);

        if ($edit_link) {
            return sprintf(
                '<a href="%s">%s</a>',
                esc_url($edit_link),
                esc_html($title ? $title : '#' . $item['product_id'])
            );
        }

        return esc_html('#' . $item['product_id']);
    }

    private function render_value_column($raw)
    {
        if (null === $raw || '' === (string) $raw) {
            return '&#8212;';
        }

        $decoded = json_decode($raw, true);
        if (JSON_ERROR_NONE === json_last_error() && is_array($decoded)) {
            $pretty = wp_json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            return sprintf(
                '<details><summary>%s</summary><pre style="white-space:pre-wrap;max-width:300px;">%s</pre></details>',
                esc_html__('Ver detalle', 'wc-store-audit-logs'),
                esc_html($pretty)
            );
        }

        return esc_html($raw);
    }

    /**
     * Formulario de filtros (GET). Los valores persisten automáticamente
     * al paginar porque WP_List_Table construye los enlaces de paginación
     * a partir de la query string actual.
     */
    public function render_filters()
    {
        global $wpdb;

        $table    = $wpdb->prefix . 'store_audit_logs';
        $user_ids = $wpdb->get_col("SELECT DISTINCT user_id FROM {$table} ORDER BY user_id");

        $filter_user    = isset($_GET['filter_user']) ? absint($_GET['filter_user']) : 0;
        $filter_action  = isset($_GET['filter_action']) ? sanitize_key(wp_unslash($_GET['filter_action'])) : '';
        $filter_product = isset($_GET['filter_product']) ? absint($_GET['filter_product']) : '';
        $filter_from    = isset($_GET['filter_date_from']) ? sanitize_text_field(wp_unslash($_GET['filter_date_from'])) : '';
        $filter_to      = isset($_GET['filter_date_to']) ? sanitize_text_field(wp_unslash($_GET['filter_date_to'])) : '';
        ?>
        <div class="tablenav top" style="margin-bottom: 10px;">
            <select name="filter_user">
                <option value=""><?php esc_html_e('Todos los usuarios', 'wc-store-audit-logs'); ?></option>
                <?php foreach ($user_ids as $uid) :
                    $user = get_userdata($uid);
                    if (!$user) {
                        continue;
                    }
                    ?>
                    <option value="<?php echo esc_attr($uid); ?>" <?php selected($filter_user, $uid); ?>>
                        <?php echo esc_html($user->display_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="filter_action">
                <option value=""><?php esc_html_e('Todas las acciones', 'wc-store-audit-logs'); ?></option>
                <?php foreach ($this->action_labels as $key => $label) : ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected($filter_action, $key); ?>>
                        <?php echo esc_html($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <input type="number" name="filter_product" placeholder="<?php esc_attr_e('ID de producto', 'wc-store-audit-logs'); ?>" value="<?php echo esc_attr($filter_product); ?>" style="width: 120px;" />

            <input type="date" name="filter_date_from" value="<?php echo esc_attr($filter_from); ?>" />
            <input type="date" name="filter_date_to" value="<?php echo esc_attr($filter_to); ?>" />

            <?php submit_button(__('Filtrar', 'wc-store-audit-logs'), 'secondary', '', false); ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=wc-store-audit-logs')); ?>" class="button"><?php esc_html_e('Limpiar', 'wc-store-audit-logs'); ?></a>
            <?php if (current_user_can('manage_options')) : ?>
                <a href="<?php echo esc_url($this->get_export_url()); ?>" class="button"><?php esc_html_e('Exportar CSV', 'wc-store-audit-logs'); ?></a>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * URL de exportación: conserva los filtros activos (mismos parámetros
     * GET de la tabla) y añade el action + nonce que espera admin-post.php.
     */
    private function get_export_url()
    {
        $args = array(
            'action'          => WC_StoreAuditLogs_Admin_Page::EXPORT_ACTION,
            'filter_user'     => isset($_GET['filter_user']) ? absint($_GET['filter_user']) : '',
            'filter_action'   => isset($_GET['filter_action']) ? sanitize_key(wp_unslash($_GET['filter_action'])) : '',
            'filter_product'  => isset($_GET['filter_product']) ? absint($_GET['filter_product']) : '',
            'filter_date_from' => isset($_GET['filter_date_from']) ? sanitize_text_field(wp_unslash($_GET['filter_date_from'])) : '',
            'filter_date_to'  => isset($_GET['filter_date_to']) ? sanitize_text_field(wp_unslash($_GET['filter_date_to'])) : '',
        );

        $url = add_query_arg(array_filter($args), admin_url('admin-post.php'));

        return wp_nonce_url($url, WC_StoreAuditLogs_Admin_Page::EXPORT_ACTION, WC_StoreAuditLogs_Admin_Page::EXPORT_NONCE);
    }
}
