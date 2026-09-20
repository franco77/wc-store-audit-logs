<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Punto único de configuración del modelo de acceso del plugin. Todo
 * chequeo de permisos para ver el panel de auditoría o purgar registros
 * referencia esta constante, de modo que cambiar el acceso es cuestión
 * de modificar un solo valor.
 */
class WC_StoreAuditLogs_Capabilities
{
    const VIEW = 'manage_options';
}
