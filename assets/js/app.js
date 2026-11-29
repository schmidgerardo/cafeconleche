// ============================================================
// Mokka Café - Lógica del cliente
// ============================================================

// v2: los ids de productos cambiaron con el menú real; los carritos viejos se descartan
localStorage.removeItem('mokka_cart');
let cart = JSON.parse(localStorage.getItem('mokka_cart_v2') || '[]');
let tipoPedido = 'Delivery';
let tasaBCV = typeof TASA_INICIAL !== 'undefined' ? TASA_INICIAL : 0;

const fmtUSD = n => '$' + n.toFixed(2);
const fmtBs = n => 'Bs. ' + n.toLocaleString('es-VE', {minimumFractionDigits: 2, maximumFractionDigits: 2});
const esc = t => String(t).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

// "$3.50 · Bs. 126,00" (o solo $ si aún no hay tasa)
function fmtDual(usd) {
    return tasaBCV > 0 ? fmtUSD(usd) + ' · ' + fmtBs(usd * tasaBCV) : fmtUSD(usd);
}

// ============================================================
// TASA BCV  (el servidor la refresca solo si tiene más de 2 h)
// ============================================================
async function cargarTasa() {
    try {
        const res = await fetch('api.php?action=tasa');
        const data = await res.json();
        if (data.ok && data.tasa > 0) {
            tasaBCV = data.tasa;
            localStorage.setItem('mokka_tasa', tasaBCV);
            mostrarTasa(data.fecha);
            updateAllPrices();
        }
    } catch (e) {
        const cached = parseFloat(localStorage.getItem('mokka_tasa') || '0');
        if (cached > 0 && tasaBCV <= 0) { tasaBCV = cached; mostrarTasa(''); updateAllPrices(); }
    }
}

function mostrarTasa(fecha) {
    const strip = document.getElementById('tasaStrip');
    if (strip) {
        strip.hidden = false;
        document.getElementById('tasaStripValor').textContent = fmtBs(tasaBCV);
        document.getElementById('tasaStripFecha').textContent = fecha ? '· al ' + fecha : '';
    }
    const tasaEl = document.getElementById('tasaDisplay');
    if (tasaEl) tasaEl.textContent = tasaBCV.toLocaleString('es-VE', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const f = document.getElementById('tasaDisplayFecha');
    if (f) f.textContent = fecha ? '(' + fecha + ')' : '';
}

// Cada precio muestra $ y, debajo, Bs a la tasa vigente
function updateAllPrices() {
    document.querySelectorAll('.product-card, .promo-card').forEach(card => {
        const precio = parseFloat(card.dataset.precio);
        if (card.dataset.consultarPrecio === '1' || !Number.isFinite(precio) || precio <= 0) return;
        const el = card.querySelector('.price');
        if (!el) return;
        el.textContent = '';
        const usd = document.createElement('span'); usd.className = 'usd'; usd.textContent = fmtUSD(precio);
        el.appendChild(usd);
        if (tasaBCV > 0) {
            const bs = document.createElement('span'); bs.className = 'bs'; bs.textContent = fmtBs(precio * tasaBCV);
            el.appendChild(bs);
        }
    });
    renderCart();
    refreshProductDetailPrice();
}

// ============================================================
// DETALLE DE PRODUCTOS Y PROMOCIONES
// ============================================================
let detalleActual = null;
let focoAnteriorDetalle = null;

function openProductDetails(card) {
    if (!card) return;
    const nombre = card.dataset.nombre || 'Producto Mokka Café';
    const precio = Number.parseFloat(card.dataset.precio || '0') || 0;
    const precioOriginal = Number.parseFloat(card.dataset.precioOriginal || '0') || 0;
    const consulta = card.dataset.consultarPrecio === '1' || precio <= 0;
    const imagen = card.dataset.imagen || '';
    const esPromo = card.dataset.tipo === 'promo';
    const tipo = esPromo ? 'Promoción Mokka Café' : 'Mokka Café · Menú';
    const img = document.getElementById('productDetailImage');
    const fallback = document.getElementById('productDetailFallback');
    const badge = document.getElementById('productDetailLabel');
    const descWrap = document.getElementById('productDetailDescWrap');
    const ingredientesWrap = document.getElementById('productDetailIngredientsWrap');
    const descripcion = (card.dataset.desc || '').trim();
    const ingredientes = (card.dataset.ingredientes || '').trim();
    const modal = document.getElementById('productModal');

    let grupos = [];
    try { grupos = JSON.parse(card.dataset.grupos || '[]'); } catch (e) { grupos = []; }
    if (!Array.isArray(grupos)) grupos = [];
    detalleActual = {
        id: card.dataset.id || '', nombre, precio, precioOriginal, consulta,
        esPromo, card, grupos: grupos, opciones: {}, qty: 1
    };
    pintarOpcionesDetalle(grupos, consulta);
    focoAnteriorDetalle = document.activeElement;

    document.getElementById('productDetailTitle').textContent = nombre;
    document.getElementById('productDetailKicker').textContent = tipo;
    document.getElementById('productDetailCategory').textContent = card.dataset.categoria || (esPromo ? 'Promoción especial' : 'Menú');
    document.getElementById('productDetailDesc').textContent = descripcion;
    descWrap.hidden = descripcion === '';
    pintarIngredientes(ingredientesWrap, document.getElementById('productDetailIngredients'), ingredientes);

    const service = document.getElementById('productDetailServiceNote');
    service.hidden = !consulta;

    if (imagen) {
        img.onerror = () => {
            img.hidden = true;
            img.removeAttribute('src');
            fallback.textContent = card.dataset.icono || '☕';
            fallback.hidden = false;
        };
        img.src = imagen;
        img.alt = nombre;
        img.hidden = false;
        fallback.hidden = true;
    } else {
        img.onerror = null;
        img.removeAttribute('src');
        img.alt = '';
        img.hidden = true;
        fallback.textContent = card.dataset.icono || '☕';
        fallback.hidden = false;
    }

    badge.hidden = !(consulta || esPromo);
    badge.textContent = consulta ? 'Precio por consultar' : (esPromo ? 'Promoción especial' : '');
    const action = document.getElementById('productDetailAction');
    action.textContent = consulta ? 'Consultar por WhatsApp' : 'Añadir al pedido';
    action.classList.toggle('detail-whatsapp-action', consulta);
    const qtyBox = document.getElementById('productDetailQty');
    const qtyValue = document.getElementById('detailQtyValue');
    if (qtyBox) qtyBox.hidden = consulta;
    if (qtyValue) qtyValue.textContent = '1';

    refreshProductDetailPrice();
    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    const closeButton = modal.querySelector('.detail-close');
    if (closeButton) closeButton.focus({ preventScroll: true });
}

function pintarIngredientes(wrap, nodo, texto) {
    nodo.textContent = '';
    const limpio = String(texto || '').trim();
    if (!limpio) { wrap.hidden = true; return; }
    wrap.hidden = false;
    const partes = limpio.split(/\s*(?:\n|•|;|\|)\s*|\s*,\s*/).map(function (s) {
        return s.replace(/^[-–]\s*/, '').trim();
    }).filter(Boolean);
    if (partes.length < 2) {
        const p = document.createElement('p');
        p.textContent = limpio;
        nodo.appendChild(p);
        return;
    }
    const ul = document.createElement('ul');
    ul.className = 'detail-list';
    partes.forEach(function (item) {
        const li = document.createElement('li');
        li.textContent = item;
        ul.appendChild(li);
    });
    nodo.appendChild(ul);
}

function extraSeleccionadoDetalle() {
    if (!detalleActual || !detalleActual.grupos) return 0;
    let extra = 0;
    detalleActual.grupos.forEach(g => {
        const sel = (detalleActual.opciones && detalleActual.opciones[g.id]) || [];
        (g.opciones || []).forEach(o => {
            if (sel.indexOf(Number(o.id)) !== -1) extra += Number(o.extra || 0);
        });
    });
    return extra;
}

function pintarOpcionesDetalle(grupos, consulta) {
    const wrap = document.getElementById('productDetailOptions');
    if (!wrap) return;
    wrap.innerHTML = '';
    wrap.hidden = consulta || !grupos.length;
    if (consulta || !grupos.length) return;
    grupos.forEach(g => {
        const box = document.createElement('div');
        box.className = 'detail-option-group';
        const title = document.createElement('div');
        title.className = 'detail-section-title';
        title.textContent = g.nombre + (g.obligatorio ? ' (obligatorio)' : '');
        box.appendChild(title);
        const list = document.createElement('div');
        list.className = 'detail-option-list';
        (g.opciones || []).forEach(o => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'detail-option-chip';
            b.textContent = o.nombre + (Number(o.extra) > 0 ? ' (+' + fmtUSD(Number(o.extra)) + ')' : '');
            b.addEventListener('click', () => {
                if (!detalleActual.opciones) detalleActual.opciones = {};
                const cur = detalleActual.opciones[g.id] || [];
                if (g.tipo === 'varias') {
                    const i = cur.indexOf(Number(o.id));
                    if (i === -1) cur.push(Number(o.id)); else cur.splice(i, 1);
                    detalleActual.opciones[g.id] = cur;
                } else {
                    detalleActual.opciones[g.id] = [Number(o.id)];
                }
                list.querySelectorAll('.detail-option-chip').forEach(ch => ch.classList.remove('is-on'));
                const chosen = detalleActual.opciones[g.id] || [];
                (g.opciones || []).forEach((op, idx) => {
                    if (chosen.indexOf(Number(op.id)) !== -1) list.children[idx].classList.add('is-on');
                });
                refreshProductDetailPrice();
            });
            list.appendChild(b);
        });
        box.appendChild(list);
        wrap.appendChild(box);
    });
}

function refreshProductDetailPrice() {
    if (!detalleActual) return;
    const price = document.getElementById('productDetailPrice');
    const priceBs = document.getElementById('productDetailPriceBs');
    const oldPrice = document.getElementById('productDetailOldPrice');
    if (detalleActual.consulta) {
        price.textContent = 'Por consultar';
        priceBs.textContent = 'Confirma el importe por WhatsApp';
        oldPrice.hidden = true;
        oldPrice.textContent = '';
        return;
    }
    const qty = Math.max(1, Number(detalleActual.qty) || 1);
    const unit = detalleActual.precio + extraSeleccionadoDetalle();
    price.textContent = fmtUSD(unit * qty);
    priceBs.textContent = tasaBCV > 0 ? fmtBs(unit * qty * tasaBCV) : 'Precio en USD';
    if (detalleActual.esPromo && detalleActual.precioOriginal > detalleActual.precio) {
        const ahorro = detalleActual.precioOriginal - detalleActual.precio;
        oldPrice.textContent = 'Antes ' + fmtUSD(detalleActual.precioOriginal) + ' · Ahorras ' + fmtUSD(ahorro);
        oldPrice.hidden = false;
    } else {
        oldPrice.hidden = true;
        oldPrice.textContent = '';
    }
}

function detalleQty(delta) {
    if (!detalleActual || detalleActual.consulta) return;
    const siguiente = Math.max(1, Math.min(20, (Number(detalleActual.qty) || 1) + delta));
    detalleActual.qty = siguiente;
    const nodo = document.getElementById('detailQtyValue');
    if (nodo) nodo.textContent = String(siguiente);
    refreshProductDetailPrice();
}

function activarAccionDetalle() {
    if (!detalleActual) return;
    if (detalleActual.consulta) {
        const phone = String(typeof WHATSAPP_NUMBER !== 'undefined' ? WHATSAPP_NUMBER : '').replace(/\D/g, '');
        if (!phone) {
            showToast('No hay un WhatsApp configurado para consultas.');
            return;
        }
        const mensaje = `Hola, Mokka Café. Quisiera consultar el precio y la disponibilidad de ${detalleActual.nombre}.`;
        const url = `https://wa.me/${phone}?text=${encodeURIComponent(mensaje)}`;
        window.open(url, '_blank', 'noopener,noreferrer');
        closeModal('productModal');
        return;
    }
    const grupos = detalleActual.grupos || [];
    const idsOp = [];
    for (let i = 0; i < grupos.length; i++) {
        const g = grupos[i];
        const sel = (detalleActual.opciones && detalleActual.opciones[g.id]) || [];
        if (g.obligatorio && !sel.length) {
            showToast('Elige ' + g.nombre + ' para continuar.');
            return;
        }
        sel.forEach(function (id) { idsOp.push(Number(id)); });
    }
    const id = detalleActual.id.startsWith('promo-') ? detalleActual.id : Number(detalleActual.id);
    const unit = detalleActual.precio + extraSeleccionadoDetalle();
    const qty = Math.max(1, Number(detalleActual.qty) || 1);
    addToCart(id, detalleActual.nombre, unit, { opciones: idsOp, qty: qty, silent: true });
    closeModal('productModal');
    if (window.mokkaAbrirCheckout) window.mokkaAbrirCheckout();
}

// ============================================================
// CARRITO
// ============================================================
function saveCart() {
    localStorage.setItem('mokka_cart_v2', JSON.stringify(cart));
    renderCart();
}

function lineaKey(item) {
    const ops = (item.opciones || []).map(Number).sort(function (a, b) { return a - b; }).join(',');
    return String(item.id) + '|' + ops + '|' + (item.nota || '');
}

function addToCart(id, nombre, precio, extra) {
    extra = extra || {};
    const opciones = extra.opciones || [];
    const nota = extra.nota || '';
    const qty = extra.qty || 1;
    const proto = { id: id, opciones: opciones, nota: nota };
    const item = cart.find(function (i) { return lineaKey(i) === lineaKey(proto); });
    if (item) item.qty += qty;
    else cart.push({ id: id, nombre: nombre, precio: precio, qty: qty, opciones: opciones, nota: nota });
    saveCart();
    if (!extra.silent) showToast('✅ ' + nombre + ' añadido');
    if (navigator.vibrate) navigator.vibrate(30);
}

function changeQty(key, delta) {
    const item = cart.find(function (i) { return lineaKey(i) === key; });
    if (!item) return;
    item.qty += delta;
    if (item.qty <= 0) cart = cart.filter(function (i) { return lineaKey(i) !== key; });
    saveCart();
}

function renderCart() {
    const totalUSD = cart.reduce((s, i) => s + i.precio * i.qty, 0);
    const count = cart.reduce((s, i) => s + i.qty, 0);
    
    document.getElementById('cartCount').textContent = count;
    window.dispatchEvent(new Event('mokka:cart-updated'));
    document.getElementById('cartTotal').textContent = fmtUSD(totalUSD);
    
    const bsEl = document.getElementById('cartTotalBs');
    if (bsEl) bsEl.textContent = tasaBCV > 0 ? fmtBs(totalUSD * tasaBCV) : '—';
    
    document.getElementById('cartFab').classList.toggle('hidden', count === 0);

    const container = document.getElementById('cartItems');
    if (cart.length === 0) {
        container.innerHTML = '<p class="empty">Tu carrito está vacío</p>';
        return;
    }
    container.innerHTML = cart.map(i => {
        const key = JSON.stringify(lineaKey(i));
        return `
        <div class="cart-item">
            <div class="cart-item-info">
                <h5>${esc(i.nombre)}</h5>
                <span>${fmtDual(i.precio)} c/u</span>
            </div>
            <div class="qty-ctrl">
                <button onclick='changeQty(${key}, -1)'>−</button>
                <span>${i.qty}</span>
                <button onclick='changeQty(${key}, 1)'>+</button>
            </div>
        </div>`;
    }).join('');
}

function openCart() {
    renderCart();
    document.getElementById('cartModal').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeCart() {
    document.getElementById('cartModal').classList.remove('active');
    document.body.style.overflow = document.querySelector('.modal.active') ? 'hidden' : '';
}

function closeModal(id) {
    const el = document.getElementById(id);
    if (el) {
        el.classList.remove('active');
        if (id === 'productModal') {
            el.setAttribute('aria-hidden', 'true');
            detalleActual = null;
            if (focoAnteriorDetalle && typeof focoAnteriorDetalle.focus === 'function') {
                focoAnteriorDetalle.focus({ preventScroll: true });
            }
            focoAnteriorDetalle = null;
        }
    }
    document.body.style.overflow = document.querySelector('.modal.active') ? 'hidden' : '';
}

function showToast(msg) {
    const t = document.getElementById('toast');
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(t._t);
    t._t = setTimeout(() => t.classList.remove('show'), 2000);
}

// ============================================================
// FLUJO DE PEDIDO -> ahora lo maneja el chatbot (assets/js/chatbot.js)
// ============================================================
function iniciarPedidoDesdeCarrito() {
    if (cart.length === 0) {
        showToast('Tu carrito está vacío');
        return;
    }
    closeCart();
    if (window.mokkaAbrirCheckout) window.mokkaAbrirCheckout();
}

// El chatbot llama a esto cuando el pedido ya quedó guardado
function vaciarCarrito() {
    cart = [];
    saveCart();
}

// ============================================================
// INICIALIZACIÓN
// ============================================================
document.addEventListener('DOMContentLoaded', () => {
    cargarTasa();

    // Radio tipo pedido
    document.querySelectorAll('.radio-opt').forEach(el => {
        el.addEventListener('click', () => {
            document.querySelectorAll('.radio-opt').forEach(x => x.classList.remove('active'));
            el.classList.add('active');
            el.querySelector('input').checked = true;
            tipoPedido = el.dataset.tipo;
        });
    });

    // Cerrar modales click fuera
    document.querySelectorAll('.modal').forEach(m => {
        m.addEventListener('click', e => {
            if (e.target === m) closeModal(m.id);
        });
    });

    // Navegación categorías
    document.querySelectorAll('.cat-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.dataset.cat);
            if (!target) return;
            document.querySelectorAll('.cat-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            const offset = target.getBoundingClientRect().top + window.scrollY - 130;
            window.scrollTo({ top: offset, behavior: 'smooth' });
        });
    });

    // Scroll spy
    window.addEventListener('scroll', () => {
        const sections = document.querySelectorAll('.cat-section');
        let current = '';
        sections.forEach(s => {
            if (window.scrollY >= s.offsetTop - 160) current = s.id;
        });
        if (current) {
            document.querySelectorAll('.cat-btn').forEach(b => {
                b.classList.toggle('active', b.dataset.cat === current);
            });
        }
    });

    // Tarjetas de productos y promociones: abrir detalle con foto ampliada.
    document.querySelectorAll('.product-card, .promo-card').forEach(card => {
        card.addEventListener('click', event => {
            if (event.target.closest('button, a')) return;
            openProductDetails(card);
        });
        card.addEventListener('keydown', event => {
            if ((event.key === 'Enter' || event.key === ' ') && event.target === card) {
                event.preventDefault();
                openProductDetails(card);
            }
        });
    });

    const detailAction = document.getElementById('productDetailAction');
    if (detailAction) detailAction.addEventListener('click', activarAccionDetalle);

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            document.querySelectorAll('.modal.active').forEach(modal => closeModal(modal.id));
        }
    });

    renderCart();
});