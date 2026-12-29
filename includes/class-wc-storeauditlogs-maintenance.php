<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Limpieza de registros antiguos. Borra siempre por lotes pequeños y con un
 * presupuesto de tiempo, para no bloquear la tabla ni agotar la petición; si
 * queda trabajo pendiente, continúa en un evento de cron posterior.
 */
class WC_StoreAuditLogs_Maintenance
{
    const DAILY_HOOK    = 'wc_storeauditlogs_daily_cleanup';
    const CONTINUE_HOOK = 'wc_storeauditlogs_continue_purge';

    const RETENTION_MONTHS = 12;
    const BATCH_SIZE       = 2000;
    const TIME_BUDGET      = 10;

    const RESULT_DONE    = 'done';
    const RESULT_PENDING = 'pending';
    const RESULT_ERROR   = 'error';

    /**
     * Meses que se conservan los registros. Con el filtro
     * "wc_storeauditlogs_retention_months" se puede cambiar; 0 desactiva
     * la limpieza automática.
     */
    public static function get_retention_months()
    {
        return absint(apply_filters('wc_storeauditlogs_retention_months', self::RETENTION_MONTHS));
    }

    public static function schedule()
    {
        if (!wp_next_scheduled(self::DAILY_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::DAILY_HOOK);
        }
    }

    public static function unschedule()
    {
        wp_unschedule_hook(self::DAILY_HOOK);
        wp_unschedule_hook(self::CONTINUE_HOOK);
    }

    public static function run_daily_cleanup()
    {
        $months = self::get_retention_months();
        if (!$months) {
            return;
        }

        // created_at se guarda en la hora local del sitio, igual que este corte.
        self::purge_before(gmdate('Y-m-d H:i:s', strtotime("-{$months} months", current_time('timestamp'))));
    }

    /**
     * Elimina los registros anteriores a $cutoff (Y-m-d H:i:s, hora local).
     *
     * @return string Una de las constantes RESULT_*.
     */
    public static function purge_before($cutoff)
    {
        global $wpdb;

        $started = microtime(true);

        do {
            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->prefix}store_audit_logs WHERE created_at < %s ORDER BY created_at LIMIT %d",
                    $cutoff,
                    self::BATCH_SIZE
                )
            );

            if (false === $deleted) {
                return self::RESULT_ERROR;
            }
            if ($deleted < self::BATCH_SIZE) {
                return self::RESULT_DONE;
            }
        } while (microtime(true) - $started < self::TIME_BUDGET);

        if (!wp_next_scheduled(self::CONTINUE_HOOK, array($cutoff))) {
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::CONTINUE_HOOK, array($cutoff));
        }

        return self::RESULT_PENDING;
    }
}
