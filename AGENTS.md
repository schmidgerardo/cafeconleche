# AGENTS.md — Mokka Café (guía para Cursor y otros agentes)

Lee este archivo antes de tocar código. No repitas aquí decisiones ya documentadas.

## Objetivo
Plataforma web de cafetería: menú con modal de producto, carrito y pedidos (cliente), más panel admin y CRM. Un solo origen de datos: **MySQL**. Hosting: **InfinityFree** (PHP tradicional).

## Tecnologías y restricciones (obligatorias)
- PHP **7.2+** (el hosting reportó 7.2.22): **sin** funciones flecha `fn`, `??=`, `str_contains`, `match`, tipos de propiedades. Verifica la versión real con `verificar_infinityfree.php` (requiere sesión admin).
- MySQL/MariaDB vía **PDO con consultas preparadas**. **No** SQLite, Docker, Node en producción, workers ni WebSockets. Sin frameworks pesados.
- Sin credenciales en el repositorio: `config.local.php` y `crm/credenciales.php` están en `.gitignore` y bloqueados por `.htaccess`. Hay plantillas `*.sample.php`.
- Nunca publicar directamente en InfinityFree: se entrega un ZIP y el usuario lo sube.

## Estructura (adaptada, plana a propósito)
```
index.php, api.php           Cliente: menú, carrito, chatbot de pedidos y asistente (api.php?action=…)
admin.php, admin_*.php       Panel admin (menú, productos, pedidos, configuración, pagos)
crm/                         CRM: resumen, pedidos, clientes, inventario, conversaciones, respuestas IA
config.php                   Conexión PDO, esquema base, guardarPedido(), tasa BCV
lib/                         Servicios reutilizables (ver abajo)
assets/{css,js}              Estilos y JavaScript sin dependencias
tests/run.php                Pruebas unitarias (requiere pdo_sqlite SOLO en local)
docs/legacy/                 Guías antiguas (solo consulta)
```
## Flujo de pago (v2, conectado)
`assets/js/asistente-pedidos.js` (antes chatbot.js; se incluye inline desde index.php) → `MokkaApi.post('crear_pedido')` (token firmado + cabecera + idempotencia) → `crear_pedido()` recalcula precios, congela la tasa BCV (solo Bs), valida existencias y crea la orden en transacción con historial → `pago.js` muestra monto exacto, datos de cobro y cuenta regresiva → `recotizar` / `reportar_pago` (con código secreto de la orden) → el CRM marca el pago como verificado en `crm/pedidos.php`. Los datos de cobro nunca van en `action=menu`. `guardar_pedido` queda solo como respaldo/CRM.

`lib/` es la semilla de la futura capa `app/Services`: `dinero`, `pedidos` (flujo v2, ver Pendientes), `seguridad`, `csrf`, `validacion`, `estados`, `inventario`, `chat_basico`, `migraciones`, `cfg`, `imagenes`, `admin_ui`.

## Base de datos
- Fuente de verdad: MySQL. El esquema se prepara **una sola vez** por versión: `getDB()` ejecuta `crearEsquemaMySQL` + `migrarDB` + `migrar_v2` + `migrar_v3` + `migrar_v4` + `migrar_v7` solo si `config.bootstrap_ver` < `MOKKA_BOOTSTRAP_VER` (`lib/migraciones.php`). Para un cambio de esquema: añade `migrar_vN` **aditiva** (sin DROP/DELETE) y sube la constante.
- Tablas: `categorias`, `productos` (+`controla_stock`, `stock`, `stock_minimo`), `producto_grupos`, `producto_opciones`, `promos`, `pedidos` (`items` en JSON; +`motivo_cancelacion`), `pedido_estados_historial`, `clientes_notas`, `chatbot_conversaciones` (+`estado`: `ia|pendiente_operador|operador`), `chatbot_mensajes`, `chatbot_faq`, `mensajes` (Instagram), `config`, `tasas`, `intentos`, `admin` (+`rol`, `debe_cambiar`), `perfiles` (cliente web: nombre, teléfono, cédula, dirección y clave con hash).
- Estados de pedido: pendiente → aceptado → en_preparacion → listo → entregado; cancelado (requiere motivo) desde cualquiera salvo los finales. Siempre cambiar con `pedido_cambiar_estado()` (valida, registra historial y repone stock).
- Los pedidos no se borran: solo se pueden eliminar los cancelados.

## Seguridad (reglas)
- Precios, totales y stock se recalculan en servidor (`construirItems`, `inventario_*`); nunca confiar en el navegador.
- Admin: `iniciar_sesion_segura()` en toda página con sesión; CSRF en todo POST (`admin.php` lo inyecta con `admin_csrf_inyectar()`; el CRM usa `csrf_token()/csrf_check()`); login con límite por IP y usuario; sin contraseña predeterminada: el primer admin se crea en `admin.php` con `setup_key` de `config.local.php`.
- Escapar toda salida (`e()`/`htmlspecialchars`). Subidas de imagen: extensión y tamaño validados.
- Gemini: la clave solo en servidor; presupuesto total de 12 s por consulta; tras un fallo la IA se pausa 5 min y responde el modo básico.

## Asistente
Un solo chat web (`assets/js/asistente-pedidos.js` + `api.php?action=chat_asistente`). El botón «Pedir con el asistente» abre esa ventana. Gemini (o el modo básico) consulta el catálogo MySQL, puede proponer ids reales y el cliente añade al carrito; la compra solo se registra con `crear_pedido` (precios, stock y opciones obligatorias en servidor). `chat_novedades` recibe las respuestas del operador escritas en `crm/conversaciones.php`. InfinityFree responde 403 a cualquier URL que contenga la palabra chatbot, así que el estilo del asistente vive en `assets/css/asistente.css`. Gemini nunca inventa ids, precios ni disponibilidad: PHP descarta cualquier id que no exista.

## Pruebas
- `php tests/run.php` (local, con `pdo_sqlite`; usa SQLite en memoria, nunca en producción).
- Manual tras cada despliegue: menú y modal, carrito, pedido de prueba, cambio de estados en CRM, cancelación con motivo, login (y bloqueo tras 8 intentos), asistente con y sin Gemini, `api.php?action=menu`.

## Despliegue (por el usuario)
1. Exportar copia de MySQL (phpMyAdmin) y de `htdocs`.
2. Subir el ZIP sin pisar `config.local.php`; añadir en él `setup_key` y, si aplica, `gemini_api_key` **nueva**.
3. Abrir el sitio una vez: se aplican las migraciones aditivas (`bootstrap_ver` = 7). Si cambia `menu_real.json`, al abrir el sitio se vuelven a copiar descripción e ingredientes (sin cambiar precios ni fotos).
4. Entrar a `admin.php`; si la clave era la heredada, el sistema obliga a cambiarla.
5. Probar el checklist y revisar `crm/test_gemini.php`.

## Pendientes conocidos
- No se ejecutó PHP contra InfinityFree en esta versión; ejecutar `tests/run.php` en local y el checklist en el hosting (Gemini, modo básico, carrito, pedido, respuesta del operador).
- Tests aún en SQLite en memoria (solo local); migrarlos a MySQL de pruebas si se quiere cumplir la regla al 100 %.
- Fechas: `created_at` usa la hora de MySQL; el dashboard calcula «hoy» en hora de Caracas con `mokka_inicio_dia_db()`, pero las listas muestran la hora de MySQL.
- `admin.rol` existe sin uso (roles/permisos por implementar); `pedido_items` normalizado sigue pendiente.
- `crm/gemini.php` prueba varios modelos; si la API responde 404, ajustar `GEMINI_MODELOS` o `gemini_model` en credenciales.
