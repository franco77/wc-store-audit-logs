=== WC Store Audit Logs ===
Contributors: juandavidfranco
Tags: woocommerce, audit, log, seguridad, auditoria
Requires at least: 5.0
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sistema de auditoría ligero para WooCommerce: registra cambios críticos de precio, stock, productos y cupones desde el panel de administración, sin impacto en el frontend.

== Description ==

WC Store Audit Logs registra únicamente eventos críticos realizados en el panel de administración de WooCommerce:

* Cambios de precio en productos (y variaciones)
* Cambios de stock e inventario, incluyendo ajustes manuales
* Creación de productos
* Eliminación permanente de productos
* Cambios en cupones

El plugin no carga ningún script, estilo ni lógica en el frontend ni en el proceso de compra: todos los hooks y la interfaz de administración se registran únicamente cuando `is_admin()` es verdadero.

Solo los administradores (capability `manage_options`) pueden ver el panel de auditoría "Auditoría de Tienda". No existe ninguna función de edición o borrado individual de registros; solo un formulario de purga masiva por fecha, también restringido a administradores.

El panel permite filtrar por usuario, acción, producto y fechas, y exportar a CSV los registros que coinciden con los filtros activos (hasta 20.000 filas por exportación).

== Installation ==

1. Sube la carpeta `wc-store-audit-logs` a `/wp-content/plugins/`.
2. Activa el plugin desde el menú "Plugins" de WordPress (requiere WooCommerce activo).
3. Accede al menú "Auditoría de Tienda" en el panel de administración.

== Changelog ==

= 1.0.0 =
* Versión inicial.
