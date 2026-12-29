<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Renderiza la página de auditoría (filtros + tabla paginada) y maneja
 * la purga de registros antiguos, restringida a administradores.
 */
class WC_StoreAuditLogs_Admin_Page
{
    const PURGE_ACTION  = 'wc_storeauditlogs_purge';
    const PURGE_NONCE   = 'wc_storeauditlogs_purge_nonce';
    const EXPORT_ACTION = 'wc_storeauditlogs_export';
    const EXPORT_NONCE  = 'wc_storeauditlogs_export_nonce';

    /**
     * Límite de seguridad para la exportación: evita agotar memoria/tiempo
     * si se exporta sin filtros sobre una tabla muy grande. Es una acción
     * puntual disparada por un administrador, no una consulta de página,
     * así que un límite generoso es aceptable.
     */
    const EXPORT_MAX_ROWS = 20000;

    /** Filas que se leen y envían en cada lote de la exportación. */
    const EXPORT_BATCH_SIZE = 1000;

    /**
     * Se llama de forma temprana (no dentro del callback del menú) porque
     * admin-post.php necesita el hook "admin_post_{action}" registrado
     * antes de procesar la petición.
     */
    public static function register()
    {
        add_action('admin_post_' . self::PURGE_ACTION, array(__CLASS__, 'handle_purge'));
        add_action('admin_post_' . self::EXPORT_ACTION, array(__CLASS__, 'handle_export'));
    }

    public static function render()
    {
        if (!current_user_can(WC_StoreAuditLogs_Capabilities::VIEW)) {
            wp_die(esc_html__('No tienes permisos suficientes para ver esta página.', 'wc-store-audit-logs'));
        }

        require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/admin/class-wc-storeauditlogs-list-table.php';

        $list_table = new WC_StoreAuditLogs_List_Table();
        $list_table->prepare_items();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Auditoría de Tienda', 'wc-store-audit-logs'); ?></h1>

            <?php if (isset($_GET['purged']) && WC_StoreAuditLogs_Maintenance::RESULT_ERROR === $_GET['purged']) : ?>
                <div class="notice notice-error is-dismissible">
                    <p><?php esc_html_e('No se pudieron eliminar los registros por un error de base de datos.', 'wc-store-audit-logs'); ?></p>
                </div>
            <?php elseif (isset($_GET['purged']) && WC_StoreAuditLogs_Maintenance::RESULT_PENDING === $_GET['purged']) : ?>
                <div class="notice notice-info is-dismissible">
                    <p><?php esc_html_e('Se eliminó una parte de los registros. El resto se eliminará en segundo plano en los próximos minutos.', 'wc-store-audit-logs'); ?></p>
                </div>
            <?php elseif (isset($_GET['purged'])) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('Registros antiguos eliminados correctamente.', 'wc-store-audit-logs'); ?></p>
                </div>
            <?php endif; ?>

            <form method="get">
                <input type="hidden" name="page" value="wc-store-audit-logs" />
                <?php
                $list_table->render_filters();
                $list_table->display();
                ?>
            </form>

            <?php if (current_user_can('manage_options')) : ?>
                <hr />
                <h2><?php esc_html_e('Purgar registros antiguos', 'wc-store-audit-logs'); ?></h2>
                <p><?php esc_html_e('Elimina permanentemente los registros de auditoría anteriores a la fecha indicada. Esta acción no se puede deshacer.', 'wc-store-audit-logs'); ?></p>
                <?php $retention_months = WC_StoreAuditLogs_Maintenance::get_retention_months(); ?>
                <?php if ($retention_months) : ?>
                    <p><?php
                        /* translators: %d: número de meses */
                        echo esc_html(sprintf(__('Además, cada día se eliminan automáticamente los registros de más de %d meses.', 'wc-store-audit-logs'), $retention_months));
                    ?></p>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('<?php echo esc_js(__('¿Seguro que deseas eliminar permanentemente estos registros?', 'wc-store-audit-logs')); ?>');">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::PURGE_ACTION); ?>" />
                    <?php wp_nonce_field(self::PURGE_ACTION, self::PURGE_NONCE); ?>
                    <label for="wc_storeauditlogs_purge_before">
                        <?php esc_html_e('Eliminar registros anteriores a:', 'wc-store-audit-logs'); ?>
                    </label>
                    <input type="date" id="wc_storeauditlogs_purge_before" name="purge_before" required="required" max="<?php echo esc_attr(current_time('Y-m-d')); ?>" />
                    <?php submit_button(__('Purgar registros', 'wc-store-audit-logs'), 'delete', 'submit', false); ?>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Handler de admin-post.php para la purga masiva por fecha. No existe
     * ninguna otra ruta (AJAX, REST, fila individual) para borrar o
     * modificar registros de auditoría en todo el plugin.
     */
    public static function handle_purge()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos suficientes para realizar esta acción.', 'wc-store-audit-logs'));
        }

        check_admin_referer(self::PURGE_ACTION, self::PURGE_NONCE);

        $purge_before = isset($_POST['purge_before']) ? sanitize_text_field(wp_unslash($_POST['purge_before'])) : '';
        $date         = DateTime::createFromFormat('Y-m-d', $purge_before);

        if (!$date) {
            wp_die(esc_html__('Fecha no válida.', 'wc-store-audit-logs'));
        }

        $result = WC_StoreAuditLogs_Maintenance::purge_before($date->format('Y-m-d') . ' 00:00:00');

        wp_safe_redirect(add_query_arg(
            array('page' => 'wc-store-audit-logs', 'purged' => $result),
            admin_url('admin.php')
        ));
        exit;
    }

    /**
     * Exporta a CSV los registros que coinciden con los filtros activos
     * (los mismos usados por la tabla en pantalla), sin paginar. Reutiliza
     * la construcción del WHERE de WC_StoreAuditLogs_List_Table para no
     * duplicar la lógica de filtrado.
     */
    public static function handle_export()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos suficientes para realizar esta acción.', 'wc-store-audit-logs'));
        }

        check_admin_referer(self::EXPORT_ACTION, self::EXPORT_NONCE);

        // Se usa el método estático de filtrado directamente (sin
        // instanciar WC_StoreAuditLogs_List_Table) para no depender del
        // constructor de WP_List_Table, que requiere el bootstrap completo
        // de pantallas de wp-admin y es innecesario para exportar.
        require_once WC_STOREAUDITLOGS_PLUGIN_DIR . 'includes/admin/class-wc-storeauditlogs-list-table.php';

        global $wpdb;
        $table = $wpdb->prefix . 'store_audit_logs';

        list($where, $params) = WC_StoreAuditLogs_List_Table::build_where_clause();

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=auditoria-tienda-' . gmdate('Y-m-d-His') . '.csv');

        $output = fopen('php://output', 'w');
        // BOM UTF-8 para que Excel detecte la codificación correctamente.
        fwrite($output, "\xEF\xBB\xBF");

        fputcsv($output, array('Fecha', 'Usuario', 'Accion', 'Producto ID', 'Valor anterior', 'Valor nuevo', 'Datos adicionales', 'IP', 'User Agent'));

        $usernames = array();
        $exported  = 0;
        $last      = null;

        // Se avanza por (created_at, id) en vez de usar OFFSET: cada lote sigue
        // el índice desde la última fila enviada y cuesta lo mismo que el primero.
        do {
            $batch_where  = $where;
            $batch_params = $params;
            if ($last) {
                $batch_where .= ' AND created_at <= %s AND (created_at < %s OR id < %d)';
                array_push($batch_params, $last['created_at'], $last['created_at'], $last['id']);
            }
            $limit          = min(self::EXPORT_BATCH_SIZE, self::EXPORT_MAX_ROWS - $exported);
            $batch_params[] = $limit;

            $rows = $wpdb->get_results(
                $wpdb->prepare("SELECT * FROM {$table} {$batch_where} ORDER BY created_at DESC, id DESC LIMIT %d", $batch_params),
                ARRAY_A
            );

            foreach ($rows as $row) {
                if (!isset($usernames[$row['user_id']])) {
                    $user                        = get_userdata($row['user_id']);
                    $usernames[$row['user_id']] = $user ? $user->display_name : ('#' . $row['user_id']);
                }

                fputcsv($output, array(
                    self::escape_csv_value($row['created_at']),
                    self::escape_csv_value($usernames[$row['user_id']]),
                    self::escape_csv_value($row['action_type']),
                    self::escape_csv_value($row['product_id']),
                    self::escape_csv_value($row['old_value']),
                    self::escape_csv_value($row['new_value']),
                    self::escape_csv_value($row['extra_data']),
                    self::escape_csv_value($row['ip_address']),
                    self::escape_csv_value($row['user_agent']),
                ));
            }

            $count     = count($rows);
            $exported += $count;
            $last      = $count ? end($rows) : null;
            flush();
        } while ($count === $limit && $exported < self::EXPORT_MAX_ROWS);

        fclose($output);
        exit;
    }

    /**
     * Antepone una comilla simple a valores que empiezan con =, +, -, @ para
     * evitar inyección de fórmulas si el CSV se abre en Excel/Sheets.
     */
    private static function escape_csv_value($value)
    {
        $value = (string) $value;
        if ($value !== '' && in_array($value[0], array('=', '+', '-', '@'), true)) {
            return "'" . $value;
        }
        return $value;
    }
}
