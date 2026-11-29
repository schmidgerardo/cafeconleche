# Mokka Café — instalación para InfinityFree (sin Docker ni SQLite)

Esta versión está adaptada para el alojamiento compartido de InfinityFree. Usa el servicio **MySQL del panel** y el controlador PHP `PDO MySQL`; no necesita Docker, `pdo_sqlite` ni los archivos `database.db` / `crm_cafeteria.sqlite`.

## 1. Crear una base MySQL en InfinityFree

1. Entra en el panel de InfinityFree y abre **MySQL Databases**.
2. Crea una base de datos si todavía no tienes una destinada a Mokka Café.
3. Copia exactamente los cuatro datos que muestra el panel: **MySQL Hostname**, **Database Name**, **Username** y **Password**. No supongas que el host es `localhost`.

## 2. Crear el archivo de credenciales

1. En `htdocs`, duplica `config.local.sample.php` y llama a la copia `config.local.php`. Si el gestor no permite duplicar, pulsa **New File** y pega el contenido de la plantilla.
2. Sustituye los cuatro valores `REEMPLAZA_...` por los datos reales del panel. El puerto normalmente es `3306`; cámbialo solo si InfinityFree muestra otro.
3. Guarda. No compartas ni publiques `config.local.php`; el `.htaccess` de esta versión bloquea el acceso web directo a ese archivo.

La forma del archivo debe quedar así (valores ilustrativos; no copies estos marcadores como credenciales válidas):

```php
<?php
return [
    'db_host' => 'HOST_MYSQL_DEL_PANEL',
    'db_name' => 'NOMBRE_DE_BASE_DEL_PANEL',
    'db_user' => 'USUARIO_MYSQL_DEL_PANEL',
    'db_pass' => 'CONTRASENA_MYSQL_DEL_PANEL',
    'db_port' => 3306,
];
```

## 3. Subir los archivos en el lugar correcto

1. Guarda una copia de seguridad de los archivos actuales, especialmente `database.db`, `crm/crm_cafeteria.sqlite`, `config.php` y `crm/`.
2. Sube el ZIP de esta entrega y descomprímelo directamente dentro de **`htdocs`**. Los archivos `index.php`, `admin.php`, `api.php`, `config.php`, las carpetas `assets/` y `crm/` deben quedar inmediatamente dentro de `htdocs`, no dentro de otra carpeta `mokka/`.
3. Comprueba que `index.php` está en `htdocs`. Esto atiende el aviso del panel que decía que no encontraba un archivo índice.
4. No subas los antiguos archivos SQLite a esta versión. La aplicación utilizará MySQL. Conserva la copia de seguridad hasta verificar que todo está funcionando y que no necesitas migrar pedidos antiguos.

## 4. Primer acceso y creación de tablas

Al abrir la web por primera vez después de configurar `config.local.php`, Mokka Café conecta con MySQL, crea las tablas necesarias y carga el menú inicial desde `menu_real.json` si la base está vacía. No hay que ejecutar un importador SQL ni cambiar el código por una ruta local.

La base inicial incluye las categorías, los 44 productos, la promoción y el panettone con la marca **precio por consultar**. El CRM comparte la misma base MySQL y crea la tabla de mensajes cuando sea necesario.

## 5. Panel de administración

Primer acceso del panel:

- Usuario: `admin`
- Contraseña inicial: `mokka2024`

Entra en `admin.php` y cambia la contraseña inmediatamente en **Seguridad de la cuenta** por una de al menos 12 caracteres. No dejes la contraseña inicial en producción.

Después, usa el enlace **Verificar hosting** dentro del panel o visita `verificar_infinityfree.php` con la sesión iniciada. El informe revisa la conexión PDO MySQL, tablas, número de productos, panettone, JSON y favicon.

## 6. Qué pasa con los archivos SQLite anteriores

El código nuevo no abre `database.db` ni `crm_cafeteria.sqlite`; todo se guarda en MySQL. Las bases SQLite que venían en el paquete de trabajo revisado tenían **0 pedidos** y **0 mensajes/órdenes antiguas del CRM**, así que el menú se puede inicializar sin perder registros presentes en esas copias.

Sin embargo, si la web que ya está en línea recibió pedidos reales desde que se subieron esas copias, conserva los archivos originales y no los elimines: esos pedidos no se copian automáticamente a MySQL en esta entrega.

## 7. Notas sobre funciones externas

- La web, los productos, las promociones y los pedidos usan PDO MySQL.
- La actualización automática de la tasa requiere que el alojamiento permita conexiones HTTP salientes. Si una fuente no responde, el sistema conserva la última tasa guardada y puede actualizarse manualmente desde el admin.
- La importación y respuesta de mensajes de Instagram requieren credenciales válidas de Meta y la extensión cURL. Si cURL no está disponible, el módulo muestra un aviso claro; eso no impide que funcionen la web y los pedidos.

## Diagnóstico rápido

- **“No se pudo conectar con MySQL”**: revisa host, nombre de base, usuario y contraseña en `config.local.php`; usa el hostname que aparece en MySQL Databases.
- **“No se pudieron preparar las tablas”**: confirma que la base se creó desde el panel y que el usuario asociado tiene permisos para crear tablas.
- **Sigue apareciendo “No index file”**: verifica que `index.php` está directamente dentro de `htdocs` y no en una subcarpeta.
- **La web se ve, pero no hay productos**: inicia sesión en el admin y abre `actualizar_menu.php` una sola vez para reconstruir categorías/productos/promociones desde el JSON. Este botón reemplaza el menú actual; no borra pedidos.
