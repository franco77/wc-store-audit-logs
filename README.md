# WC Store Audit Logs

> Sistema de auditoría ligero para WooCommerce. Registra únicamente las acciones críticas hechas en el panel de administración (precios, stock, productos y cupones) sin añadir carga al frontend ni al proceso de compra.

![Version](https://img.shields.io/badge/version-1.1.0-blue)
![WordPress](https://img.shields.io/badge/WordPress-5.0%2B-21759b?logo=wordpress&logoColor=white)
![WooCommerce](https://img.shields.io/badge/WooCommerce-3.0%2B-96588a?logo=woocommerce&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/license-GPLv2%2B-green)

---

## Tabla de contenidos

- [¿Qué problema resuelve?](#qué-problema-resuelve)
- [Características](#características)
- [Eventos registrados](#eventos-registrados)
- [Requisitos](#requisitos)
- [Instalación](#instalación)
- [Uso](#uso)
- [Seguridad y permisos](#seguridad-y-permisos)
- [Rendimiento](#rendimiento)
- [Arquitectura](#arquitectura)
- [Esquema de base de datos](#esquema-de-base-de-datos)
- [Desinstalación](#desinstalación)
- [Preguntas frecuentes](#preguntas-frecuentes)
- [Hoja de ruta](#hoja-de-ruta)
- [Licencia](#licencia)
- [Autor](#autor)

---

## ¿Qué problema resuelve?

En una tienda con varios usuarios que administran productos, tarde o temprano surge la pregunta: *¿quién cambió este precio?*, *¿quién dejó el stock en cero?*, *¿quién eliminó ese producto?*

**WC Store Audit Logs** responde esas preguntas dejando un rastro claro y consultable: quién hizo el cambio, qué valor tenía antes, cuál tiene ahora, desde qué IP y cuándo. Y lo hace sin penalizar a los clientes: todo el código se ejecuta únicamente dentro del panel de administración.

## Características

- **Auditoría enfocada:** solo eventos críticos, sin ruido. No registra autosaves, revisiones, guardados sin cambios reales ni acciones del frontend.
- **Valores antes/después:** cada cambio guarda el valor anterior y el nuevo (en JSON cuando hay varios campos).
- **Cero impacto en el frontend:** no carga scripts, estilos ni clases en la tienda pública ni en el checkout.
- **Panel nativo de WordPress:** tabla paginada (50 registros por página) basada en `WP_List_Table`, con filtros por usuario, acción, producto y rango de fechas.
- **Exportación a CSV:** exporta los registros que coinciden con los filtros activos, listo para abrir en Excel.
- **Purga controlada:** los administradores pueden eliminar registros anteriores a una fecha; no existe borrado ni edición fila por fila.
- **Limpieza automática:** cada día se eliminan los registros de más de 12 meses (plazo configurable).
- **Soporte de variaciones:** los cambios de precio y stock en variaciones de productos variables también se auditan.
- **Compatible con HPOS:** declara compatibilidad con *High-Performance Order Storage*.
- **Escrituras eficientes:** un único `INSERT` por evento vía `$wpdb->insert()`, sin ORM.

## Eventos registrados

| Acción (`action_type`) | Se dispara cuando… | Hook utilizado |
| --- | --- | --- |
| `price_change` | Cambia el precio regular o de oferta de un producto o variación | `woocommerce_before_product_object_save`, `woocommerce_before_product_variation_object_save` |
| `stock_change` | Cambia la cantidad, el estado de stock o la gestión de inventario (incluye ajustes manuales, edición rápida y edición en lote) | `woocommerce_before_product_object_save`, `woocommerce_before_product_variation_object_save` |
| `product_created` | Se crea un producto nuevo | `woocommerce_new_product` |
| `product_deleted` | Se elimina un producto **de forma permanente** (enviar a la papelera no se registra, porque es reversible) | `before_delete_post` |
| `coupon_change` | Se modifica un cupón (monto, tipo, expiración, límites y restricciones de uso) | `woocommerce_before_data_object_save` (filtrado por `WC_Coupon`) |

> **¿Por qué no `save_post_product`?**
> `save_post_product` se dispara varias veces por guardado y no ofrece el valor anterior de forma limpia. `woocommerce_before_product_object_save` se ejecuta una sola vez por cada `$product->save()` real (pantalla de edición, edición rápida o en lote) y permite comparar contra el estado persistido en la base de datos, evitando duplicados y falsos positivos.

## Requisitos

| Componente | Versión mínima |
| --- | --- |
| WordPress | 5.0 |
| WooCommerce | 3.0 (probado con 11.0) |
| PHP | 7.4 |

## Instalación

### Desde GitHub

1. Descarga o clona el repositorio dentro de `wp-content/plugins/`:

   ```bash
   cd wp-content/plugins
   git clone https://github.com/franco77/wc-store-audit-logs.git
   ```

2. En el panel de WordPress, ve a **Plugins** y activa **WC Store Audit Logs** (WooCommerce debe estar activo).
3. Al activarse, el plugin crea automáticamente la tabla `{prefijo}store_audit_logs`.

### Como archivo ZIP

1. Comprime la carpeta `wc-store-audit-logs`.
2. En WordPress: **Plugins → Añadir nuevo → Subir plugin**.
3. Sube el ZIP y activa el plugin.

## Uso

Tras activarlo aparece el menú **Auditoría de Tienda** en el panel de administración (visible solo para administradores).

### Consultar registros

La tabla muestra, por cada evento: fecha, usuario, acción, producto (con enlace a su edición), valor anterior, valor nuevo e IP. Los valores con varios campos se muestran en JSON dentro de un bloque desplegable.

### Filtrar

| Filtro | Descripción |
| --- | --- |
| Usuario | Lista solo los usuarios que tienen registros |
| Acción | Precio, stock, producto creado/eliminado, cupón |
| Producto | ID numérico del producto o variación |
| Fechas | Rango desde/hasta |

Los filtros se conservan al navegar entre páginas.

### Exportar a CSV

Pulsa **Exportar CSV** junto a los filtros. El archivo incluye los registros que coinciden con los filtros activos (no solo la página visible).

- Codificación UTF-8 con BOM (compatible con Excel).
- Límite de seguridad de **20.000 filas** por exportación; usa filtros de fecha para exportar rangos más grandes por partes.
- Los valores que empiezan por `=`, `+`, `-` o `@` se escapan para evitar inyección de fórmulas al abrir el archivo en una hoja de cálculo.

### Purgar registros antiguos

En la parte inferior de la página, elige una fecha y pulsa **Purgar registros** para eliminar de forma permanente todo lo anterior a ella. Requiere confirmación y es una acción exclusiva de administradores. Se borra por lotes; si hay muchos registros, el resto se elimina en segundo plano mediante WP-Cron.

### Limpieza automática

Una tarea diaria de WP-Cron elimina de forma permanente los registros de más de **12 meses**. Para cambiar el plazo (o usar `0` para desactivarla):

```php
add_filter('wc_storeauditlogs_retention_months', function () {
    return 24;
});
```

## Seguridad y permisos

- **Solo administradores** (capability `manage_options`) pueden ver el panel, exportar y purgar. Los gerentes de tienda (`shop_manager`) no ven el menú ni pueden acceder por URL directa.
- El modelo de acceso está centralizado en una sola constante (`WC_StoreAuditLogs_Capabilities::VIEW`), por lo que cambiarlo es cuestión de editar un valor.
- **No hay edición de registros** ni borrado individual, ni por interfaz, ni por AJAX, ni por REST. Los registros solo se borran con la purga masiva por fecha, restringida a administradores, y con la limpieza automática diaria.
- Exportación y purga usan **nonces** y comprobación de capability en el servidor.
- Todas las consultas usan `$wpdb->prepare()`; toda la salida se escapa (`esc_html`, `esc_attr`, `esc_url`).
- Desactivar el plugin requiere la capability `activate_plugins` (además de la restricción nativa de WordPress).

## Rendimiento

El plugin está diseñado para no ser un lastre:

- **Frontend intacto:** las clases de auditoría y del panel solo se cargan bajo `is_admin()`; en visitas públicas y en el checkout no se registra ningún evento ni se añaden consultas.
- **Sin ruido:** se ignoran autosaves, revisiones y guardados donde ningún valor auditado cambió realmente.
- **Un `INSERT` por evento**. Si no cambian el precio ni el stock, guardar un producto no añade ninguna consulta.
- **Purga y exportación por lotes**, para no bloquear la tabla ni agotar la memoria.
- **Sin `JOIN`** en ninguna consulta. El listado usa un `COUNT` y un `SELECT ... LIMIT/OFFSET`, ambos apoyados en índices.
- **Índices** sobre `user_id`, `(action_type, created_at)`, `product_id` y `created_at`, las columnas usadas para filtrar.
- La clase de la tabla (`WP_List_Table`) se carga de forma diferida, solo al abrir la página de auditoría.

## Arquitectura

```
wc-store-audit-logs/
├── wc-store-audit-logs.php                  # Bootstrap: cabecera, constantes, guard is_admin(), activación, compatibilidad HPOS
├── uninstall.php                            # Elimina la tabla y las opciones al desinstalar
├── readme.txt                               # Readme en formato WordPress.org
├── README.md                                # Este archivo
├── languages/                               # Reservado para traducciones (.pot)
└── includes/
    ├── class-wc-storeauditlogs-activator.php    # Creación/actualización del esquema vía dbDelta()
    ├── class-wc-storeauditlogs-capabilities.php # Capability única de acceso
    ├── class-wc-storeauditlogs-maintenance.php  # Limpieza automática y purga por lotes
    ├── class-wc-storeauditlogs-logger.php       # log_event(): único punto de escritura en la tabla
    ├── class-wc-storeauditlogs-hooks-product.php   # Precio, stock y creación de productos/variaciones
    ├── class-wc-storeauditlogs-hooks-deletion.php  # Eliminación permanente de productos
    ├── class-wc-storeauditlogs-hooks-coupon.php    # Cambios en cupones
    └── admin/
        ├── class-wc-storeauditlogs-admin-menu.php  # Menú "Auditoría de Tienda"
        ├── class-wc-storeauditlogs-admin-page.php  # Página, exportación CSV y purga
        └── class-wc-storeauditlogs-list-table.php  # Tabla paginada y filtros (WP_List_Table)
```

Todos los manejadores de eventos delegan en `WC_StoreAuditLogs_Logger::log_event()`, de modo que el formato de los registros se define en un solo lugar.

## Esquema de base de datos

Tabla `{prefijo}store_audit_logs`, creada con `dbDelta()` (idempotente, apta para futuras migraciones):

| Columna | Tipo | Descripción |
| --- | --- | --- |
| `id` | `BIGINT UNSIGNED` AUTO_INCREMENT | Clave primaria |
| `user_id` | `BIGINT UNSIGNED` | Usuario que realizó la acción |
| `action_type` | `VARCHAR(50)` | Tipo de evento (ver tabla de eventos) |
| `product_id` | `BIGINT UNSIGNED` NULL | Producto o variación afectados (`NULL` en cupones) |
| `old_value` | `TEXT` NULL | Valor anterior (JSON si son varios campos) |
| `new_value` | `TEXT` NULL | Valor nuevo (JSON si son varios campos) |
| `extra_data` | `TEXT` NULL | Contexto adicional en JSON (p. ej. `parent_id` de una variación, `coupon_id`) |
| `ip_address` | `VARCHAR(45)` NULL | IP del cliente (soporta IPv6) |
| `user_agent` | `TEXT` NULL | Navegador del usuario |
| `created_at` | `DATETIME` | Fecha y hora del evento |

Índices: `user_id`, `(action_type, created_at)`, `product_id`, `created_at`.

### Ejemplo de registro

```json
{
  "action_type": "price_change",
  "product_id": 22605,
  "old_value": { "regular_price": "10.00", "sale_price": "" },
  "new_value": { "regular_price": "15.00", "sale_price": "" }
}
```

## Desinstalación

- **Desactivar** el plugin conserva la tabla y todos los registros.
- **Eliminar** el plugin desde *Plugins → Eliminar* ejecuta `uninstall.php`, que borra la tabla `{prefijo}store_audit_logs` y la opción `wc_storeauditlogs_db_version`, y cancela las tareas programadas. **Esta acción es irreversible**; exporta a CSV antes si necesitas conservar el historial.

## Preguntas frecuentes

**¿Registra las compras de los clientes o los cambios de stock por pedidos?**
No. Solo audita acciones de usuarios con permisos de edición dentro del panel de administración. Las reducciones de stock generadas por pedidos en el checkout no se registran.

**¿Qué pasa si envío un producto a la papelera?**
No se registra, porque es una acción reversible. Solo se audita la eliminación permanente.

**¿Puedo permitir que los gerentes de tienda vean los registros?**
Sí: cambia la constante `VIEW` en `includes/class-wc-storeauditlogs-capabilities.php` (por ejemplo, a `manage_woocommerce`). Todos los chequeos del plugin usan esa constante.

**¿Se auditan los cambios hechos por importadores o por código?**
Se auditan los guardados de productos que pasan por `$product->save()` ejecutados por un usuario con la capability `edit_products`. Los procesos sin usuario autenticado (por ejemplo, tareas programadas) no se registran.

**¿Funciona en multisitio?**
No está diseñado ni probado para redes multisitio (`Network: false`).

## Hoja de ruta

Ideas para futuras versiones:

- [ ] Traducciones (`.pot`) y soporte multilenguaje completo.
- [ ] Registro de cambios en pedidos e inventario por variaciones masivas.
- [ ] Buscador de producto por nombre/SKU en el filtro.
- [ ] Exportación a otros formatos.

## Licencia

Distribuido bajo la licencia **GPLv2 o posterior**. Consulta el archivo [LICENSE](LICENSE) para más detalles.

## Autor

**Juan David Franco** — [francojuandavid.com](https://www.francojuandavid.com)

¿Encontraste un error o tienes una idea? Abre un [issue](https://github.com/franco77/wc-store-audit-logs/issues).
