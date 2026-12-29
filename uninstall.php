<?php

// Evitar acceso directo: este archivo solo debe ejecutarse cuando
// WordPress desinstala el plugin (Plugins > Eliminar).
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}store_audit_logs");

delete_option('wc_storeauditlogs_db_version');

wp_unschedule_hook('wc_storeauditlogs_daily_cleanup');
wp_unschedule_hook('wc_storeauditlogs_continue_purge');
