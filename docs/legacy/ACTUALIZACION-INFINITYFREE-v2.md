# Mokka Café — Actualización InfinityFree v2

## Qué cambia

- Modal de producto de gran formato, inspirado en una ficha de tienda digital: fotografía ampliada a la izquierda, categoría, nombre, descripción e ingredientes a la derecha, precio en USD/bolívares y acción principal.
- En móviles, el modal pasa a una vista vertical con el botón de acción visible en pantalla.
- Todas las tarjetas muestran **Ver detalles**; la acción de añadir al pedido queda dentro del modal. Si el producto tiene precio por consultar (como el panettone), el botón abre una consulta de WhatsApp y no lo agrega con precio cero.
- Se cambiaron las URL de CSS/JavaScript con una nueva versión para evitar que el navegador reutilice archivos antiguos en caché.
- El chatbot detecta respuestas que no son JSON y errores de servidor, y muestra un mensaje de diagnóstico útil sin exponer trazas de PHP al cliente.
- Los errores de configuración/conexión de `api.php` se devuelven como JSON para que el chatbot pueda explicarlos correctamente.
- El CRM incluye un resumen de pedidos recientes, pendientes, completados y pedidos creados desde el chatbot.
- `CRM > Pedidos web/chatbot` muestra pedidos del sitio y del asistente porque comparten la tabla MySQL `pedidos`.
- La bandeja de Instagram queda diferenciada: requiere credenciales válidas de Meta y cURL. No es la misma cosa que los pedidos del chatbot.
- En Nueva orden del CRM, los productos que no tienen precio fijo no aparecen como artículos vendibles.
- Se añadió un acceso directo al CRM desde el panel Admin Mokka.

## Archivos principales actualizados

`index.php`, `assets/css/style.css`, `assets/js/app.js`, `assets/js/chatbot.js`, `api.php`, `config.php`, `admin.php`, `crm/database.php`, `crm/index.php`, `crm/order.php`, `crm/pedidos.php`.

## Cómo actualizar en InfinityFree sin perder la configuración

1. Haz una copia de seguridad de tu carpeta `htdocs`.
2. Sube este ZIP a **File Manager → htdocs** y usa **Upload & Unzip** directamente en `htdocs`.
3. Acepta reemplazar los archivos del paquete.
4. **No borres ni reemplaces `config.local.php`**. Ese archivo no se incluye en el ZIP, porque contiene tus credenciales MySQL privadas.
5. Abre la web y recarga con `Ctrl + F5` (Windows) o `Cmd + Shift + R` (Mac).
6. Entra al panel Admin Mokka y pulsa **CRM / pedidos del chatbot**.

El código no elimina ni reinicializa tus pedidos de MySQL. No importes de nuevo `menu_real.json` si ya tienes el menú configurado y visible; el modal toma la descripción, ingredientes, imagen y precio de los productos que existen en la base de datos.

## Comprobación del chatbot

Abre `https://mokka-cafe.freeddev.app/api.php?action=menu`. Debe responder un JSON que empiece con `{"ok":true,...}`. Si devuelve `{"ok":false,...}`, el propio campo `error` indica la causa general. Después prueba el asistente desde la web hasta llegar al resumen y confirmar una orden de prueba.

Los pedidos confirmados deben aparecer en `admin.php` y en `crm/pedidos.php`. En el resumen del CRM, el campo **Desde chatbot** cuenta los pedidos cuyo origen es `chatbot`.

## Límite de la verificación

Se validaron la sintaxis de los archivos PHP/JavaScript y 13 comprobaciones de interfaz y flujo conversacional en Chromium usando una respuesta API simulada. No se ha ejecutado esta versión dentro de la cuenta real de InfinityFree, por lo que falta la prueba final contra su MySQL real y sus credenciales.


## Integración conversacional IA + catálogo + CRM (v3)
- El asistente conversacional consulta directamente `productos`, `categorias`, `promos` y `config` de la misma base MySQL usada por la tienda, el modal y el carrito.
- No existe una segunda tabla ni JSON paralelo de productos para la IA: su contexto se construye en cada consulta con el catálogo activo en MySQL.
- Las órdenes se siguen registrando mediante `guardarPedido()` en la tabla `pedidos`, con origen `chatbot`; el CRM conserva la vista `Pedidos web/chatbot`.
- Se añadieron `chatbot_conversaciones` y `chatbot_mensajes` únicamente para historial de atención (no duplican productos ni pedidos). El CRM tiene una nueva sección `Conversaciones IA`.
- El asistente responde preguntas generales del menú y deriva la compra al flujo seguro de pedidos existente. El backend valida precios desde MySQL; nunca confía en precios enviados por el navegador.
- Se añadió un panel conversacional flotante con superficies translúcidas y acentos dorados, sin sustituir el flujo guiado de pedidos.

### Configuración IA
En `config.local.php` agrega `gemini_api_key` y, opcionalmente, `gemini_model` (por defecto `gemini-2.5-flash`). El archivo de ejemplo actualizado es `config.local.sample.php`. La API Key no está incluida en el ZIP. Si cURL o las conexiones salientes no están disponibles en el hosting, el asistente muestra un aviso y el flujo de pedidos del sitio sigue siendo independiente.


## Experiencia móvil Mokka Café
Se añadió la navegación inferior Inicio / Menú / Pedidos / Asistente, con superficie translúcida cálida, safe areas, estado activo y contador del carrito. En móvil las tarjetas usan cuadrícula compacta de dos columnas y reservan la descripción e ingredientes para el modal de detalles. Véase ESPECIFICACION-EXPERIENCIA-MOVIL-MOKKA.txt.
