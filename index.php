<?php
require_once 'config.php';
require_once __DIR__ . '/lib/pedidos.php';
$db = getDB();

$categorias = $db->query("SELECT * FROM categorias WHERE activo = 1 ORDER BY orden")->fetchAll();
$promos = $db->query("SELECT * FROM promos WHERE activo = 1")->fetchAll();

$productosPorCat = [];
$idsProductos = [];
foreach ($categorias as $cat) {
    $stmt = $db->prepare("SELECT * FROM productos WHERE categoria_id = ? AND activo = 1 ORDER BY destacado DESC, id");
    $stmt->execute([$cat['id']]);
    $productosPorCat[$cat['id']] = $stmt->fetchAll();
    foreach ($productosPorCat[$cat['id']] as $prod) $idsProductos[] = (int)$prod['id'];
}
$gruposPorProducto = mokka_grupos_por_producto($db, $idsProductos);

$abierto = getConfig('abierto', '1') === '1';
$horarioHoy = mokka_horario_hoy();
$horario = mokka_horario_texto();
$direccion = getConfig('direccion');
$whatsapp = getConfig('whatsapp', WHATSAPP_NUMBER);
$instagram = getConfig('instagram');
$mapaUrl = getConfig('mapa_url');
$tasaBCV = getTasaBCV();
$tasaInfo = getTasaInfo();
$igHandle = ltrim($instagram, '@');
$portada = array();
$rawSlides = json_decode((string)getConfig('hero_slides', '[]'), true);
if (is_array($rawSlides)) {
    foreach ($rawSlides as $slide) {
        if (!is_array($slide) || empty($slide['imagen'])) continue;
        $img = str_replace('\\', '/', (string)$slide['imagen']);
        if (!preg_match('#^uploads/[A-Za-z0-9._-]+$#', $img)) continue;
        if (!is_file(__DIR__ . '/' . $img)) continue;
        $portada[] = $img;
        if (count($portada) >= 5) break;
    }
}
if (!$portada) $portada[] = 'assets/img/fachada.jpg';

// Precio en $ y, debajo, en bolívares a la tasa BCV vigente
function precioHTML($usd, $tasa) {
    $h = '<span class="usd">$' . number_format($usd, 2) . '</span>';
    if ($tasa > 0) $h .= '<span class="bs">' . fmtBsPHP($usd, $tasa) . '</span>';
    return $h;
}
// Atributo onclick seguro para nombres con comillas
function jsAttr($v) { return htmlspecialchars(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); }
function mokka_foto($ruta) {
    $ruta = str_replace('\\', '/', trim((string)$ruta));
    if ($ruta === '' || strpos($ruta, '..') !== false) return '';
    if (preg_match('#^https?://#i', $ruta)) return $ruta;
    $rel = ltrim($ruta, '/');
    if (!is_file(__DIR__ . '/' . $rel)) return '';
    return $rel;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>Mokka Café · El mejor café en Barinas | Desayunos & Postres</title>
<meta name="description" content="Mokka Café en Barinas: café, desayunos, hamburguesas y postres en un espacio cómodo. Pide en línea con nuestro asistente. C.C. El Nazareno.">
<meta name="theme-color" content="#38271f">
<link rel="icon" type="image/png" href="assets/img/favicon.png?v=6">
<meta property="og:title" content="Mokka Café · El mejor café en Barinas">
<meta property="og:description" content="Desayunos, café y postres en un espacio cómodo. Pide en línea.">
<meta property="og:image" content="assets/img/ice-latte.jpg">
<link rel="stylesheet" href="assets/css/style.css?v=20261105-v15">
<link rel="stylesheet" href="assets/css/ai-assistant.css?v=20261104-v7">
<style>
/* Estilos del asistente dentro de la página: InfinityFree bloquea cualquier URL que contenga "chatbot". */
.chat-fab{position:fixed;bottom:20px;left:20px;width:60px;height:60px;border-radius:50%;border:none;cursor:pointer;background:var(--card-2);color:var(--accent);font-size:26px;border:1px solid var(--border);box-shadow:0 10px 30px rgba(0,0,0,.5);z-index:210;display:flex;align-items:center;justify-content:center;transition:.3s}
.chat-fab:active{transform:scale(.92)}
.chat-fab.hidden{transform:scale(0);opacity:0;pointer-events:none}
.chat-panel{position:fixed;z-index:350;right:0;bottom:0;left:0;height:min(88vh,640px);display:none;flex-direction:column;background:var(--card);border:1px solid var(--border);border-radius:24px 24px 0 0;box-shadow:var(--shadow);overflow:hidden}
.chat-panel.open{display:flex;animation:chatUp .25s ease}
@keyframes chatUp{from{transform:translateY(30px);opacity:0}to{transform:none;opacity:1}}
@media(min-width:640px){.chat-panel{left:20px;right:auto;bottom:20px;width:390px;height:min(80vh,640px);border-radius:24px}}
.chat-head{display:flex;align-items:center;gap:10px;padding:14px 16px;background:var(--card-2);border-bottom:1px solid var(--border)}
.chat-head .chat-ico{font-size:26px}
.chat-head .chat-title{flex:1;line-height:1.2}
.chat-head .chat-title strong{display:block;font-size:15px}
.chat-head .chat-title small{font-size:11px;color:var(--muted)}
.chat-head button{background:none;border:none;color:var(--muted);font-size:18px;cursor:pointer;padding:6px 8px;border-radius:8px;font-family:inherit}
.chat-msgs{flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:10px}
.chat-msg{max-width:86%;padding:10px 14px;border-radius:16px;font-size:14px;line-height:1.45;white-space:pre-wrap;word-wrap:break-word}
.chat-msg.bot{align-self:flex-start;background:var(--card-2);border:1px solid var(--border);border-bottom-left-radius:4px}
.chat-msg.user{align-self:flex-end;background:linear-gradient(135deg,var(--accent),var(--gold));color:var(--on-accent);font-weight:500;border-bottom-right-radius:4px}
.chat-msg.typing{display:flex;gap:4px;padding:14px}
.chat-msg.typing i{width:7px;height:7px;border-radius:50%;background:var(--muted);animation:chatDot 1s infinite}
.chat-msg.typing i:nth-child(2){animation-delay:.15s}
.chat-msg.typing i:nth-child(3){animation-delay:.3s}
@keyframes chatDot{0%,60%,100%{opacity:.3}30%{opacity:1;transform:translateY(-3px)}}
.chat-choices{display:flex;flex-wrap:wrap;gap:8px;padding:0 16px 10px;max-height:34%;overflow-y:auto}
.chat-choices:empty{display:none}
.chat-chip{background:transparent;color:var(--accent);border:1px solid var(--accent);border-radius:20px;padding:8px 14px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;text-align:left}
.chat-chip.primary{background:var(--accent);color:var(--on-accent)}
.chat-chip.danger{color:var(--red);border-color:var(--red)}
.chat-form{display:none;gap:8px;padding:10px 12px;border-top:1px solid var(--border);background:var(--card)}
.chat-form.show{display:flex}
.chat-form input{flex:1;min-width:0;padding:12px 14px;background:var(--card-2);border:1px solid var(--border);border-radius:24px;color:var(--text);font-family:inherit;font-size:14px;outline:none}
.chat-form button{width:44px;height:44px;border-radius:50%;border:none;cursor:pointer;background:var(--accent);color:var(--on-accent);font-size:18px;flex-shrink:0}
</style>
<link rel="stylesheet" href="assets/css/mobile-experience.css?v=20261105-v15">
<link rel="stylesheet" href="assets/css/mokka-unified.css?v=20261105-v15">
<style>
@media(max-width:760px){
  .hero,.chat-fab,.cart-fab{display:none!important}
}
</style>
<link rel="stylesheet" href="assets/css/pago.css?v=20261103-v4">
<link rel="stylesheet" href="assets/css/apple-shell.css?v=20261105-logo2">
<link rel="stylesheet" href="assets/css/liquid-banner.css?v=20261111-claro1">
<link rel="stylesheet" href="assets/css/liquid-theme.css?v=20261111-modal1">
<link rel="stylesheet" href="assets/css/checkout.css?v=20261111-fix1">
<script>
document.documentElement.classList.add('mokka-motion');
try { if (localStorage.getItem('mokka_tema') === 'noche') document.documentElement.setAttribute('data-tema', 'noche'); } catch (e) {}
</script>
<script>
/* Diagnóstico del asistente: si algún archivo no carga o falla, se muestra el motivo en pantalla. */
(function () {
  var errs = [];
  window.__mokkaErrs = errs;
  window.addEventListener('error', function (e) {
    var t = e.target;
    if (t && t !== window && (t.src || t.href)) { errs.push('No cargó: ' + (t.src || t.href)); }
    else { errs.push((e.message || 'Error') + (e.filename ? ' (' + e.filename.split('/').pop() + ':' + e.lineno + ')' : '')); }
  }, true);
  window.mokkaAbrirAsistente = function (opts) {
    if (window.Chatbot && typeof window.Chatbot.open === 'function') { return window.Chatbot.open(opts || {}); }
    var d = errs.length ? errs.slice(0, 4).join('\n') : 'sin detalles (recarga con Ctrl+F5)';
    alert('El asistente no pudo cargarse en este momento.\n\nDetalle técnico:\n' + d + '\n\nEnvíanos este mensaje o pide por WhatsApp mientras lo resolvemos.');
  };
})();
</script>
</head>
<body id="top">

<aside class="mokka-side" aria-label="Navegación">
  <a class="mokka-side-brand" href="#top" aria-label="Mokka Café">
    <span class="mokka-banner-mark" aria-hidden="true"></span>
  </a>
  <nav class="mokka-side-nav" id="mokkaSideNav">
    <a class="mokka-tab is-active" href="#top" data-tab="home">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-5v-6H10v6H5a1 1 0 0 1-1-1z"/></svg>
      <span>Inicio</span>
    </a>
    <a class="mokka-tab" href="#menu" data-tab="menu">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 9h9v5.5A3.5 3.5 0 0 1 12.5 18h-2A3.5 3.5 0 0 1 7 14.5V9z"/><path d="M16 10h1.5a2.2 2.2 0 0 1 0 4.4H16"/><path d="M9 5.2c.5.9.5 1.5 0 2.4M12.2 5.2c.5.9.5 1.5 0 2.4"/></svg>
      <span>Menú</span>
    </a>
    <button class="mokka-tab" type="button" data-tab="orders" onclick="openCart()">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.5 8h11l-.8 11H7.3L6.5 8z"/><path d="M9 8V7a3 3 0 0 1 6 0v1"/></svg>
      <span>Pedidos</span>
      <i class="mokka-tab-count" id="mokkaSideCartCount" hidden>0</i>
    </button>
    <button class="mokka-tab" type="button" data-tab="assistant">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 16.2 4.5 20l3.8-1.2A7.5 7.5 0 1 0 6 16.2z"/></svg>
      <span>Asistente</span>
    </button>
  </nav>
  <button class="mokka-tema" type="button" aria-pressed="false" aria-label="Activar modo nocturno">
    <svg class="mokka-tema-moon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 14.5A7.5 7.5 0 0 1 9.5 4 7 7 0 1 0 20 14.5z"/></svg>
    <svg class="mokka-tema-sun" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3.2"/><path d="M12 3.5v2.2M12 18.3v2.2M3.5 12h2.2M18.3 12h2.2M6 6l1.6 1.6M16.4 16.4 18 18M18 6l-1.6 1.6M7.6 16.4 6 18"/></svg>
    <span class="mokka-tema-label">Nocturno</span>
  </button>
  <button class="mokka-side-profile" id="mokkaProfileOpen" type="button">
    <span class="mokka-profile-avatar" id="mokkaProfileAvatar" aria-hidden="true">+</span>
    <span class="mokka-profile-copy">
      <strong id="mokkaProfileName">Crear perfil</strong>
      <small id="mokkaProfileHint">Para no repetir tus datos</small>
    </span>
  </button>
</aside>

<div class="mokka-profile-layer" id="mokkaProfileLayer" hidden>
  <div class="mokka-profile-card" role="dialog" aria-modal="true" aria-labelledby="mokkaProfileTitle">
    <header class="mokka-profile-head">
      <h2 id="mokkaProfileTitle">Crear perfil</h2>
      <button type="button" id="mokkaProfileClose" aria-label="Cerrar">✕</button>
    </header>
    <p class="mokka-profile-lead" id="mokkaProfileLead">Regístrate una vez. En el próximo pedido el asistente usa tu nombre, cédula y teléfono.</p>
    <p class="mokka-profile-error" id="mokkaProfileError" hidden></p>
    <form class="mokka-profile-form modo-registro" id="mokkaProfileForm">
      <label class="mokka-field" data-modo="registro guardar">Nombre
        <input name="nombre" autocomplete="name" maxlength="80" required>
      </label>
      <label class="mokka-field" data-modo="registro guardar">Cédula
        <input name="cedula" autocomplete="off" maxlength="16" placeholder="V-12345678" required>
      </label>
      <label class="mokka-field" data-modo="registro guardar entrar">Teléfono
        <input name="telefono" type="tel" autocomplete="tel" maxlength="20" placeholder="0412-1234567" required>
      </label>
      <label class="mokka-field" data-modo="registro guardar">Dirección de delivery
        <input name="direccion" autocomplete="street-address" maxlength="200" placeholder="Opcional, si pides a domicilio">
      </label>
      <label class="mokka-field" data-modo="registro guardar entrar">Clave
        <input name="clave" type="password" autocomplete="current-password" maxlength="72" placeholder="Mínimo 6 caracteres">
      </label>
      <button class="btn btn-primary full" id="mokkaProfileSubmit" type="submit">Crear perfil</button>
      <button class="mokka-profile-text" id="mokkaProfileSwitch" type="button">Ya tengo perfil</button>
      <button class="mokka-profile-text" id="mokkaProfileLogout" type="button" hidden>Cerrar sesión</button>
    </form>
  </div>
</div>

<!-- Bienvenida Mokka Café · onboarding móvil -->
<section class="mokka-welcome" id="mokkaWelcome" aria-label="Bienvenido a Mokka Café" aria-modal="true" role="dialog">
  <div class="mokka-welcome-photo" aria-hidden="true">
    <?php foreach ($portada as $i => $img): ?>
      <div class="mokka-welcome-slide<?= $i === 0 ? ' is-on' : '' ?>" style="background-image:url('<?= htmlspecialchars($img, ENT_QUOTES, 'UTF-8') ?>')"></div>
    <?php endforeach; ?>
  </div>
  <div class="mokka-welcome-shade"></div>
  <div class="mokka-welcome-top">
    <span class="mokka-banner-mark" aria-hidden="true"></span>
  </div>
  <div class="mokka-welcome-copy mokka-liquid">
    <span class="mokka-welcome-eyebrow"><i></i> UNA PAUSA, UN BUEN CAFÉ</span>
    <h1>Tu momento<br><em>empieza aquí.</em></h1>
    <p>Café, desayunos y pequeños placeres preparados para disfrutar sin prisa.</p>
    <button class="mokka-welcome-cta" id="mokkaWelcomeEnter" type="button">
      Descubrir Mokka <span aria-hidden="true">↗</span>
    </button>
    <span class="mokka-welcome-foot">CAFÉ CON IDENTIDAD · MOKKA CAFÉ</span>
  </div>
</section>


<!-- Header -->
<header class="header" id="header">
    <div class="container header-inner">
        <a class="logo" href="#top" aria-label="Mokka Café">
            <span class="mokka-banner-mark" aria-hidden="true"></span>
            <img src="assets/img/logo-mokka.png?v=20261105-mark2" alt="" class="logo-img" width="44" height="44">
            <div>
                <h1>Mokka Café</h1>
                <small>Desayunos &amp; Postres</small>
            </div>
        </a>
        <div class="header-tools">
        <button class="mokka-tema mokka-tema-head" type="button" aria-pressed="false" aria-label="Activar modo nocturno">
            <svg class="mokka-tema-moon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 14.5A7.5 7.5 0 0 1 9.5 4 7 7 0 1 0 20 14.5z"/></svg>
            <svg class="mokka-tema-sun" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3.2"/><path d="M12 3.5v2.2M12 18.3v2.2M3.5 12h2.2M18.3 12h2.2M6 6l1.6 1.6M16.4 16.4 18 18M18 6l-1.6 1.6M7.6 16.4 6 18"/></svg>
        </button>
        <button type="button" class="mokka-profile-chip" id="mokkaProfileChip" aria-label="Crear perfil"><span id="mokkaProfileChipMark">+</span></button>
        </div>
    </div>
</header>

<div class="mokka-liquid-defs" aria-hidden="true">
<?php readfile(__DIR__ . '/assets/liquid-glass.svg'); ?>
</div>
<section class="mokka-banner" aria-label="Entrada de Mokka Café">
  <div class="mokka-banner-shade" aria-hidden="true"></div>
  <div class="mokka-banner-slides" aria-hidden="true">
    <?php foreach ($portada as $i => $img): ?>
      <div class="mokka-banner-slide<?= $i === 0 ? ' is-on' : '' ?>" style="background-image:url('<?= htmlspecialchars($img, ENT_QUOTES, 'UTF-8') ?>')"></div>
    <?php endforeach; ?>
  </div>
  <div class="mokka-liquid mokka-banner-card">
    <p class="mokka-banner-status <?= $abierto ? 'is-open' : 'is-closed' ?>"><i></i><?= $abierto ? 'Abierto ahora' : 'Cerrado temporalmente' ?></p>
    <h2>Mokka Café</h2>
    <p class="mokka-banner-sub">Desayunos y postres</p>
    <div class="mokka-banner-actions">
      <button type="button" class="mokka-banner-go" onclick="mokkaIrAPedir()">Ordenar ya</button>
      <a class="mokka-banner-menu" href="#menu">Ver menú</a>
    </div>
    <p class="mokka-banner-hours">
      <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="8"/><path d="M12 8v4.5l3 1.5"/></svg>
      Hoy: <?= htmlspecialchars($horarioHoy) ?>
    </p>
  </div>
  <?php if (count($portada) > 1): ?>
  <div class="mokka-banner-dots">
    <?php foreach ($portada as $i => $img): ?>
      <button type="button" class="mokka-banner-dot<?= $i === 0 ? ' is-on' : '' ?>" data-slide="<?= (int)$i ?>" aria-label="Foto <?= (int)$i + 1 ?> de la portada"></button>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <span class="mokka-banner-hint" aria-hidden="true"></span>
  <?php endif; ?>
</section>

<!-- Hero -->
<section class="hero">
    <div class="hero-overlay"></div>
    <div class="hero-content container">
        <img src="assets/img/logo-mokka.png?v=20261105-mark2" alt="" class="hero-logo" width="120" height="120">
        <span class="hero-tag"><span class="hero-emoji" aria-hidden="true">☕ </span>El mejor café en Barinas</span>
        <h2>Café, desayunos y postres<br><em>en un espacio cómodo.</em></h2>
        <p>Arma tu orden en línea: el asistente te guía paso a paso.</p>
        <div class="hero-actions">
            <button type="button" class="btn btn-primary" onclick="mokkaAbrirAsistente()">💬 Pedir con el asistente</button>
            <a href="#menu" class="btn btn-ghost">Ver menú</a>
            <a href="#ubicacion" class="btn btn-ghost">📍 Cómo llegar</a>
        </div>
        <p class="hero-meta">📍 C.C. El Nazareno &nbsp;·&nbsp; 🕗 <?= htmlspecialchars($horario) ?></p>
    </div>
</section>

<!-- Categorías (filtros) -->
<nav class="cats-nav sticky" id="catsNav">
    <div class="container cats-scroll">
        <?php if ($promos): ?>
            <button class="cat-btn active" data-cat="cat-promos"><span>🔥</span> Promos</button>
        <?php endif; ?>
        <?php foreach ($categorias as $i => $cat): ?>
            <button class="cat-btn <?= (!$promos && $i === 0) ? 'active' : '' ?>" data-cat="cat-<?= $cat['slug'] ?>">
                <span><?= $cat['icono'] ?></span> <?= htmlspecialchars($cat['nombre']) ?>
            </button>
        <?php endforeach; ?>
    </div>
</nav>

<!-- Promos destacadas -->
<?php if ($promos): ?>
<section class="section mokka-reveal" id="cat-promos">
    <div class="container">
        <div class="section-head shelf-head">
            <h3>Promociones</h3>
        </div>
        <div class="promos-scroll">
            <?php foreach ($promos as $p):
                $fotoPromo = mokka_foto(isset($p['imagen']) ? $p['imagen'] : '');
            ?>
                <div class="promo-card" 
                     data-id="promo-<?= $p['id'] ?>"
                     data-tipo="promo"
                     data-categoria="Promoción especial"
                     data-precio-original="<?= (float)($p['precio_original'] ?? 0) ?>"
                     data-nombre="<?= htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                     data-precio="<?= $p['precio'] ?>"
                     data-desc="<?= htmlspecialchars($p['descripcion'], ENT_QUOTES, 'UTF-8') ?>"
                     data-ingredientes=""
                     data-imagen="<?= htmlspecialchars($fotoPromo, ENT_QUOTES, 'UTF-8') ?>"
                     data-icono="🔥"
                     tabindex="0" role="button" aria-label="Ver detalles de <?= htmlspecialchars($p['nombre'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="promo-img <?= $fotoPromo !== '' ? '' : 'no-img' ?>" <?= $fotoPromo !== '' ? 'style="background-image:url(\'' . htmlspecialchars($fotoPromo, ENT_QUOTES, 'UTF-8') . '\')"' : '' ?>>
                        <?php if ($fotoPromo === ''): ?><span class="ph">🔥</span><?php endif; ?>
                        <?php if ($p['precio_original']): ?>
                            <span class="save-tag">Ahorra $<?= number_format($p['precio_original'] - $p['precio'], 2) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="promo-body">
                        <h4><?= htmlspecialchars($p['nombre']) ?></h4>
                        <p><?= htmlspecialchars($p['descripcion']) ?></p>
                        <div class="promo-price">
                            <span class="price" data-precio="<?= $p['precio'] ?>"><?= precioHTML($p['precio'], $tasaBCV) ?></span>
                            <?php if ($p['precio_original']): ?>
                                <span class="price-old">$<?= number_format($p['precio_original'], 2) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Menú por categorías -->
<main id="menu">
<?php foreach ($categorias as $cat): 
    if (empty($productosPorCat[$cat['id']])) continue;
?>
<section class="section cat-section mokka-reveal" id="cat-<?= $cat['slug'] ?>">
    <div class="container">
        <div class="section-head shelf-head">
            <h3><?= htmlspecialchars($cat['nombre']) ?></h3>
            <?php if (!empty($cat['nota'])): ?><p class="cat-note"><?= htmlspecialchars($cat['nota']) ?></p><?php endif; ?>
        </div>
        <div class="products-grid">
            <?php foreach ($productosPorCat[$cat['id']] as $prod):
                $fotoProd = mokka_foto(isset($prod['imagen']) ? $prod['imagen'] : '');
            ?>
                <article class="product-card <?= $fotoProd !== '' ? '' : 'sin-foto' ?> <?= !empty($prod['consultar_precio']) ? 'product-consult' : '' ?>"
                    data-id="<?= (int)$prod['id'] ?>"
                    data-tipo="producto"
                    data-categoria="<?= htmlspecialchars($cat['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                    data-destacado="<?= !empty($prod['destacado']) ? '1' : '0' ?>"
                    data-nombre="<?= htmlspecialchars($prod['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                    data-precio="<?= (float)$prod['precio'] ?>"
                    data-desc="<?= htmlspecialchars($prod['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    data-ingredientes="<?= htmlspecialchars($prod['ingredientes'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    data-imagen="<?= htmlspecialchars($fotoProd, ENT_QUOTES, 'UTF-8') ?>"
                    data-consultar-precio="<?= !empty($prod['consultar_precio']) ? '1' : '0' ?>"
                    data-icono="<?= htmlspecialchars($cat['icono'], ENT_QUOTES, 'UTF-8') ?>"
                    data-grupos="<?= htmlspecialchars(json_encode(isset($gruposPorProducto[(int)$prod['id']]) ? $gruposPorProducto[(int)$prod['id']] : [], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
                    tabindex="0" role="button" aria-label="Ver detalles de <?= htmlspecialchars($prod['nombre'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="product-img <?= $fotoProd !== '' ? '' : 'no-img' ?>" <?= $fotoProd !== '' ? 'style="background-image:url(\'' . htmlspecialchars($fotoProd, ENT_QUOTES, 'UTF-8') . '\')"' : '' ?>>
                        <?php if ($fotoProd === ''): ?><span class="ph"><?= $cat['icono'] ?></span><?php endif; ?>
                        <?php if (!empty($prod['consultar_precio'])): ?>
                            <span class="star-tag seasonal-tag">✦ Especial de temporada</span>
                        <?php elseif ($prod['destacado']): ?>
                            <span class="star-tag">⭐ Top</span>
                        <?php endif; ?>
                    </div>
                    <div class="product-body">
                        <h4><?= htmlspecialchars($prod['nombre']) ?></h4>
                        <p class="product-desc"><?= htmlspecialchars($prod['descripcion']) ?></p>
                        <?php if ($prod['ingredientes']): ?>
                            <p class="product-ing">🌿 <?= htmlspecialchars($prod['ingredientes']) ?></p>
                        <?php endif; ?>
                        <div class="product-footer">
                            <?php if (!empty($prod['consultar_precio'])): ?>
                                <span class="price price-query">Precio por consultar</span>
                                <button type="button" class="add-btn detail-consult-btn view-detail-btn" onclick="event.stopPropagation(); openProductDetails(this.closest('.product-card'))">Ver detalles</button>
                            <?php else: ?>
                                <span class="price" data-precio="<?= $prod['precio'] ?>"><?= precioHTML($prod['precio'], $tasaBCV) ?></span>
                                <button type="button" class="add-btn view-detail-btn" onclick="event.stopPropagation(); openProductDetails(this.closest('.product-card'))" aria-label="Ver detalles de <?= htmlspecialchars($prod['nombre'], ENT_QUOTES, 'UTF-8') ?>">
                                    Ver detalles <span aria-hidden="true">↗</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endforeach; ?>
</main>

<?php
$waDigitos = preg_replace('/\D/', '', (string)$whatsapp);
$reservaUrl = $waDigitos !== '' ? 'https://wa.me/' . $waDigitos . '?text=' . rawurlencode('Hola, Mokka Café. Quiero reservar una mesa.') : '#';
$mapaEmbed = 'https://maps.google.com/maps?q=' . rawurlencode($direccion !== '' ? $direccion : 'Mokka Café Barinas') . '&z=16&output=embed';
?>
<section class="mokka-lugar" id="ubicacion">
    <article class="mokka-reserva" id="reserva">
        <div>
            <p class="mokka-kicker">Vive la experiencia</p>
            <h2>Reserva tu mesa</h2>
            <p>Asegura tu lugar en Mokka Café. Escríbenos el día y la hora y te guardamos mesa.</p>
            <ul>
                <li>Reserva por horas</li>
                <li>Para grupos</li>
                <li>En el local, para llevar o delivery</li>
            </ul>
        </div>
        <a class="mokka-reserva-btn" href="<?= htmlspecialchars($reservaUrl) ?>" target="_blank" rel="noopener">Reservar ahora</a>
    </article>
    <div class="mokka-sobre">
        <div>
            <p class="mokka-kicker">Sobre nosotros</p>
            <h2>Mokka Café</h2>
            <p>En Mokka Café creemos que una buena taza de café puede cambiar tu día. Somos un espacio para encontrarte con amigos, trabajar un rato o simplemente disfrutar. Desayunos y postres hechos en Barinas.</p>
            <p class="mokka-dato"><?= htmlspecialchars($direccion) ?></p>
            <?php if ($waDigitos !== ''): ?><p class="mokka-dato"><a href="https://wa.me/<?= htmlspecialchars($waDigitos) ?>" target="_blank" rel="noopener">WhatsApp</a></p><?php endif; ?>
            <?php if ($igHandle !== ''): ?><p class="mokka-dato"><a href="https://instagram.com/<?= htmlspecialchars($igHandle) ?>" target="_blank" rel="noopener"><?= htmlspecialchars($instagram) ?></a></p><?php endif; ?>
            <h3>Horarios</h3>
            <ul class="mokka-horas">
                <?php foreach (mokka_horario_semana() as $fila): ?>
                <li><span><?= htmlspecialchars($fila['dia']) ?></span><strong><?= htmlspecialchars($fila['horas']) ?></strong></li>
                <?php endforeach; ?>
            </ul>
            <p class="cashea">Cashea disponible en el local: compra en cuotas sin interés.</p>
        </div>
        <div class="mokka-mapa">
            <iframe title="Mapa de Mokka Café" src="<?= htmlspecialchars($mapaEmbed) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
            <a class="mokka-mapa-btn" href="<?= htmlspecialchars($mapaUrl) ?>" target="_blank" rel="noopener">Abrir en Maps</a>
        </div>
    </div>
</section>

<footer class="footer mokka-pie">
    <div class="mokka-pie-grid">
        <div>
            <span class="mokka-banner-mark footer-mark" role="img" aria-label="Mokka Café"></span>
            <p>Desayunos y postres</p>
        </div>
        <div>
            <p class="mokka-kicker">Contacto</p>
            <p><?= htmlspecialchars($direccion) ?></p>
            <?php if ($waDigitos !== ''): ?><p><a href="https://wa.me/<?= htmlspecialchars($waDigitos) ?>" target="_blank" rel="noopener">WhatsApp</a></p><?php endif; ?>
            <?php if ($igHandle !== ''): ?><p><a href="https://instagram.com/<?= htmlspecialchars($igHandle) ?>" target="_blank" rel="noopener"><?= htmlspecialchars($instagram) ?></a></p><?php endif; ?>
        </div>
        <div>
            <p class="mokka-kicker">Enlaces</p>
            <p><a href="#cat-promos">Promociones</a></p>
            <p><a href="#menu">Menú</a></p>
            <p><a href="#reserva">Reservar</a></p>
            <p><a href="#top">Inicio</a></p>
        </div>
        <div>
            <p class="mokka-kicker">Tasa del día</p>
            <p class="tasa-strip" id="tasaStrip" <?= $tasaBCV > 0 ? '' : 'hidden' ?>>
                <strong id="tasaStripValor"><?= $tasaBCV > 0 ? fmtBsPHP(1, $tasaBCV) : '' ?></strong>
                <span id="tasaStripFecha"><?= $tasaInfo['fecha_fmt'] ? 'al ' . htmlspecialchars($tasaInfo['fecha_fmt']) : '' ?></span>
            </p>
        </div>
    </div>
    <p class="mokka-pie-copy">© <?= date('Y') ?> Mokka Café</p>
</footer>


<!-- Navegación móvil Mokka Café: Inicio · Menú · Pedidos · Asistente -->
<nav class="mokka-bottom-nav" id="mokkaBottomNav" aria-label="Navegación principal">
  <a class="mokka-tab is-active" href="#top" data-tab="home" aria-label="Inicio">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-5v-6H10v6H5a1 1 0 0 1-1-1z"/></svg>
    <span>Inicio</span>
  </a>
  <a class="mokka-tab" href="#menu" data-tab="menu" aria-label="Menú">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 9h9v5.5A3.5 3.5 0 0 1 12.5 18h-2A3.5 3.5 0 0 1 7 14.5V9z"/><path d="M16 10h1.5a2.2 2.2 0 0 1 0 4.4H16"/><path d="M9 5.2c.5.9.5 1.5 0 2.4M12.2 5.2c.5.9.5 1.5 0 2.4"/></svg>
    <span>Menú</span>
  </a>
  <button class="mokka-tab" type="button" data-tab="orders" aria-label="Pedidos" onclick="openCart()">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.5 8h11l-.8 11H7.3L6.5 8z"/><path d="M9 8V7a3 3 0 0 1 6 0v1"/></svg>
    <span>Pedidos</span>
    <i class="mokka-tab-count" id="mokkaNavCartCount" hidden>0</i>
  </button>
  <button class="mokka-tab" type="button" data-tab="assistant" aria-label="Asistente">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 16.2 4.5 20l3.8-1.2A7.5 7.5 0 1 0 6 16.2z"/></svg>
    <span>Asistente</span>
  </button>
</nav>

<!-- Carrito flotante -->
<button class="cart-fab" id="cartFab" onclick="openCart()">
    🛒 <span class="cart-count" id="cartCount">0</span>
</button>

<!-- Modal de producto: ficha amplia inspirada en una tienda digital, con identidad Mokka Café -->
<div class="modal product-modal" id="productModal" aria-hidden="true" role="presentation">
    <div class="modal-content product-detail-content" role="dialog" aria-modal="true" aria-labelledby="productDetailTitle" aria-describedby="productDetailDesc" tabindex="-1">
        <section class="product-detail-media" aria-label="Fotografía del producto">
            <div class="detail-photo" id="productDetailPhoto">
                <img id="productDetailImage" alt="" hidden>
                <div class="detail-photo-fallback" id="productDetailFallback" aria-hidden="true">☕</div>
                <span class="detail-photo-label" id="productDetailLabel" hidden>Especial de temporada</span>
            </div>
        </section>
        <section class="product-detail-info">
            <header class="modal-head detail-head">
                <div class="detail-heading-copy">
                    <span class="detail-kicker" id="productDetailKicker">Mokka Café · Menú</span>
                    <span class="detail-category" id="productDetailCategory">Café</span>
                    <h3 id="productDetailTitle">Producto</h3>
                </div>
                <button class="close-btn detail-close" type="button" onclick="closeModal('productModal')" aria-label="Cerrar detalles">✕</button>
            </header>
            <div class="modal-body detail-body">
                <section id="productDetailDescWrap" class="detail-block" hidden>
                    <div class="detail-section-title">Descripción</div>
                    <p id="productDetailDesc" class="detail-description"></p>
                </section>
                <section id="productDetailIngredientsWrap" class="detail-block detail-ingredients-wrap" hidden>
                    <div class="detail-section-title">Ingredientes</div>
                    <div id="productDetailIngredients"></div>
                </section>
                <div id="productDetailOptions" class="detail-options-wrap" hidden></div>
                <div class="detail-service-note" id="productDetailServiceNote" hidden>
                    <span class="detail-note-icon" aria-hidden="true">✦</span>
                    <span>El precio y la disponibilidad se confirman directamente por WhatsApp.</span>
                </div>
            </div>
            <footer class="modal-foot product-detail-foot">
                <div class="detail-price-panel">
                    <div class="detail-price-label">Precio</div>
                    <div class="detail-price-values">
                        <strong id="productDetailPrice"></strong>
                        <span id="productDetailPriceBs"></span>
                        <span id="productDetailOldPrice" hidden></span>
                    </div>
                </div>
                <div class="detail-add-row">
                    <div class="detail-qty" id="productDetailQty">
                        <button type="button" id="detailQtyMinus" aria-label="Menos" onclick="detalleQty(-1)">−</button>
                        <span id="detailQtyValue">1</span>
                        <button type="button" id="detailQtyPlus" aria-label="Más" onclick="detalleQty(1)">+</button>
                    </div>
                    <button class="mokka-glass-btn" type="button" id="productDetailAction">Añadir al pedido</button>
                </div>
                <p class="detail-foot-note" id="productDetailNote">Se agrega y continúas en el checkout.</p>
            </footer>
        </section>
    </div>
</div>

<div class="modal" id="checkoutModal" aria-hidden="true">
    <div class="modal-content checkout-box" role="dialog" aria-modal="true" aria-labelledby="checkoutTitulo">
        <div class="modal-head">
            <h3 id="checkoutTitulo">Checkout</h3>
            <button class="close-btn" type="button" id="checkoutCerrar" aria-label="Cerrar">✕</button>
        </div>
        <form id="checkoutForm" class="checkout-form">
            <div class="checkout-items" id="checkoutItems"></div>
            <fieldset class="checkout-tipos">
                <legend>Cómo lo quieres</legend>
                <label><input type="radio" name="tipo" value="Para llevar" checked> Para llevar</label>
                <label><input type="radio" name="tipo" value="Local"> En el local</label>
                <label><input type="radio" name="tipo" value="Delivery"> Delivery</label>
            </fieldset>
            <label class="mokka-field">Nombre<input name="nombre" autocomplete="name" maxlength="80" required></label>
            <label class="mokka-field">Cédula<input name="cedula" maxlength="16" placeholder="V-12345678" required></label>
            <label class="mokka-field">Teléfono<input name="telefono" type="tel" autocomplete="tel" maxlength="20" placeholder="0412-1234567" required></label>
            <label class="mokka-field" id="checkoutDir" hidden>Dirección de entrega<input name="direccion" maxlength="200" placeholder="Zona, calle y punto de referencia"></label>
            <label class="mokka-field">Método de pago<select name="metodo_pago" id="checkoutMetodo" required></select></label>
            <p class="checkout-error" id="checkoutError" hidden></p>
            <button class="btn btn-primary full" type="submit" id="checkoutEnviar">Confirmar pedido</button>
            <button class="checkout-asistente" type="button" id="checkoutAsistente">Prefiero hacerlo con el asistente</button>
        </form>
    </div>
</div>

<!-- Modal Carrito -->
<div class="modal" id="cartModal">
    <div class="modal-content">
        <div class="modal-head">
            <h3>🛒 Tu pedido</h3>
            <button class="close-btn" onclick="closeCart()">✕</button>
        </div>
        <div class="modal-body" id="cartItems">
            <p class="empty">Tu carrito está vacío</p>
        </div>
        <div class="modal-foot">
            <div class="total-row">
                <span>Total:</span>
                <strong id="cartTotal">$0.00</strong>
            </div>
            <div class="total-row" style="font-size:13px;color:var(--muted)">
                <span>En bolívares:</span>
                <span id="cartTotalBs">—</span>
            </div>
            <p style="font-size:11px;color:var(--muted);text-align:center;margin:0">
                Tasa BCV: <span id="tasaDisplay"><?= $tasaBCV > 0 ? number_format($tasaBCV, 2, ',', '.') : '—' ?></span> Bs/$ <span id="tasaDisplayFecha"><?= $tasaInfo['fecha_fmt'] ? '(' . $tasaInfo['fecha_fmt'] . ')' : '' ?></span>
            </p>
            <button class="btn btn-primary full" type="button" onclick="iniciarPedidoDesdeCarrito()">Ir al checkout</button>
            <button class="checkout-asistente" type="button" onclick="closeCart();mokkaAbrirAsistente({useCart:true})">Prefiero el asistente</button>
        </div>
    </div>
</div>

<div class="toast" id="toast"></div>

<!-- Asistente conversacional Mokka Café · consulta catálogo en vivo -->
<button type="button" id="mokkaAiLauncher" class="mokka-ai-launcher" aria-label="Consultar al asistente Mokka Café">
  <span class="mokka-ai-mark">M</span><span>Consultar</span>
</button>
<section id="mokkaAiPanel" class="mokka-ai-panel" aria-label="Asistente Mokka Café" aria-hidden="true">
  <header class="mokka-ai-head"><span class="mokka-ai-mark">M</span><div><strong>Mokka Café</strong><small>Asistente virtual · Catálogo en vivo</small></div><button type="button" id="mokkaAiClose" aria-label="Cerrar">×</button></header>
  <div id="mokkaAiMessages" class="mokka-ai-messages"><div class="mokka-ai-bubble assistant">¡Hola! Puedo ayudarte a conocer nuestro menú, ingredientes, precios publicados y promociones. ¿Qué te gustaría saber?</div></div>
  <form id="mokkaAiForm" class="mokka-ai-form"><input id="mokkaAiInput" maxlength="1200" autocomplete="off" placeholder="Pregunta sobre el menú…" required><button type="submit" aria-label="Enviar">↑</button></form>
  <small class="mokka-ai-foot">Este panel quedó unificado con «Pedir con el asistente».</small>
</section>


<script>
    const WHATSAPP_NUMBER = <?= json_encode($whatsapp) ?>;
    const TASA_INICIAL = <?= $tasaBCV > 0 ? $tasaBCV : 0 ?>;
</script>
<script src="assets/js/app.js?v=20261111-modal1"></script>
<script src="assets/js/api.js?v=20261111-fix1"></script>
<script src="assets/js/perfil.js?v=20261105-perfil1"></script>
<script src="assets/js/pago.js?v=20261111-fix1"></script>
<script src="assets/js/checkout.js?v=20261111-fix1"></script>
<script>
<?php
// El asistente se incluye dentro de la página (no como archivo aparte): evita el 403 del hosting sobre ese archivo estático.
$jsAsistente = __DIR__ . '/assets/js/asistente-pedidos.js';
if (is_file($jsAsistente)) { readfile($jsAsistente); } else { echo "console.error('Falta assets/js/asistente-pedidos.js');"; }
?>
</script>
<script src="assets/js/ai-assistant.js?v=20261104-v7"></script>
<script src="assets/js/mobile-navigation.js?v=20261105-shelf1"></script>
<script src="assets/js/banner-reveal.js?v=20261111-unif1"></script>
</body>
</html>