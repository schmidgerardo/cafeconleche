# Publicación de la actualización visual de Mokka Café

MOKKA CAFÉ — ACTUALIZACIÓN VISUAL Y DE EXPERIENCIA

Esta entrega sustituye el sistema visual anterior por una experiencia móvil e inmersiva: espresso oscuro, gradientes cálidos, superficies Glassmorphism, fotografía editorial, tipografía de sistema y una navegación más clara.

CAMBIOS DE EXPERIENCIA
- Portada editorial con acciones directas para pedir o explorar el menú.
- Navegación horizontal por categorías y búsqueda instantánea sin recargar la página.
- Tarjetas de catálogo y promociones con mejor jerarquía de fotografía, características y precio.
- Ficha de producto con descripción, ingredientes, precio USD/BCV y acción de compra/consulta.
- Carrito, pago, asistente, CRM y administración con un lenguaje visual consistente.
- Textos de controles sin emojis genéricos y acciones con iconos SVG discretos cuando corresponde.

IDENTIDAD TEMPORAL
Se retiraron de la entrega los archivos gráficos anteriores del logo y el favicon. El encabezado no muestra el logotipo anterior; utiliza solo una descripción neutra de la cafetería. No se incluyó una fuente propietaria: SF Pro se usa de forma nativa mediante -apple-system en dispositivos Apple, con alternativas del sistema en Windows y Android.

PUBLICACIÓN EN INFINITYFREE
1. Descarga una copia de seguridad de htdocs y exporta la base MySQL antes de subir.
2. Sube el contenido del ZIP directamente dentro de htdocs, conservando las rutas.
3. No sobrescribas ni elimines config.local.php, crm/credenciales.php ni la carpeta uploads/. Esos archivos no se incluyen en este ZIP para proteger credenciales y archivos personales.
4. La entrega no incluye database.db ni las bases SQLite antiguas: la web usa la base MySQL configurada. Conserva cualquier base/archivo de producción hasta verificar los datos y pedidos en línea.
5. No se requieren migraciones de base de datos para este rediseño visual.
6. Elimina del servidor los antiguos assets/img/logo-mokka-*.webp, logo-mokka.png, logo.webp, logo.jpg y favicon.png si todavía existen; ya no hay referencias a ellos en las páginas.
7. Limpia la caché del navegador con Ctrl+F5. Prueba búsqueda, categorías, modales, carrito, métodos de pago, chatbot, CRM y panel administrativo.

COMPATIBILIDAD Y VERIFICACIÓN
Se conserva PHP + MySQL + HTML + CSS + JavaScript, sin Node.js, Docker, procesos permanentes ni CDN de fuentes. Se comprobó sintaxis en 29 archivos PHP, 5 archivos JavaScript y análisis CSS en las hojas de estilo principales. No fue posible hacer prueba funcional de extremo a extremo desde este entorno porque no hay controlador PDO MySQL/SQLite disponible ni acceso al hosting.
