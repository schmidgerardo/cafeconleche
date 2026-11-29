// ============================================================
// Mokka Café - Un solo asistente: conversación (Gemini/básico) + carrito + pedido.
// El pedido se registra solo en el servidor (crear_pedido).
// ============================================================
(function () {
    'use strict';

    const API = 'api.php';
    const DELAY = typeof window.__CHAT_DELAY__ === 'number' ? window.__CHAT_DELAY__ : 350;
    const SID_KEY = 'mokka_chat_sid';

    const TIPOS = [
        { v: 'Delivery',    l: '🛵 Delivery' },
        { v: 'Para llevar', l: '🏃 Para llevar' },
        { v: 'Local',       l: '🍽️ En el local' },
    ];
    const PASOS = ['tipo', 'cedula', 'nombre', 'telefono', 'direccion', 'items', 'metodo'];

    let menu = null;
    let order = nuevoPedido();
    let pendingNotes = [];
    let textHandler = null;
    let busy = false;
    let enviando = false;
    let iniciado = false;
    let fase = 'conversar';
    let sessionId = '';
    let lastMsgId = 0;
    let pollTimer = null;
    let esperandoOperador = false;
    const el = {};

    try { sessionId = localStorage.getItem(SID_KEY) || ''; } catch (e) { sessionId = ''; }

    function nuevoPedido() {
        return { tipo: '', cedula: '', nombre: '', telefono: '', direccion: '',
                 items: [], itemsListos: false, metodo: '', referencia: '' };
    }

    function aplicarPerfilGuardado() {
        const p = window.MOKKA_PERFIL;
        if (!p || !p.nombre || !p.telefono || !p.cedula) return false;
        order.cedula = p.cedula;
        order.nombre = p.nombre;
        order.telefono = p.telefono;
        if (p.direccion) order.direccion = p.direccion;
        return true;
    }

    const fmtUSD = n => '$' + Number(n).toFixed(2);
    const fmtBs = n => 'Bs. ' + Number(n).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const sleep = ms => new Promise(r => setTimeout(r, ms));

    function normCedula(s) {
        const m = String(s).toUpperCase().replace(/[\s.\-]/g, '').match(/^([VEJG])?(\d{6,9})$/);
        return m ? (m[1] || 'V') + '-' + m[2] : null;
    }
    function normTel(s) {
        let d = String(s).replace(/\D/g, '');
        if (d.length === 12 && d.startsWith('58')) d = '0' + d.slice(2);
        if (!/^0\d{10}$/.test(d)) return null;
        return d.slice(0, 4) + '-' + d.slice(4);
    }

    function totalUSD() { return order.items.reduce((s, i) => s + i.precio * i.qty, 0); }
    function metodoActual() { return menu && menu.metodos.find(m => m.nombre === order.metodo) || null; }
    function precioTexto(usd) {
        const bs = menu && menu.tasa > 0 ? ' · ' + fmtBs(usd * menu.tasa) : '';
        return fmtUSD(usd) + bs;
    }
    function snapshotCarrito() {
        if (typeof cart === 'undefined' || !cart.length) return [];
        return cart.map(function (i) { return { id: i.id, qty: i.qty, nombre: i.nombre }; });
    }
    function extraOpciones(p, ids) {
        let extra = 0;
        const set = {};
        (ids || []).forEach(function (id) { set[Number(id)] = true; });
        (p.grupos || []).forEach(function (g) {
            (g.opciones || []).forEach(function (o) {
                if (set[Number(o.id)]) extra += Number(o.extra || 0);
            });
        });
        return extra;
    }

    async function respuestaJSON(res, contexto) {
        const raw = await res.text();
        let data;
        try { data = JSON.parse(raw); }
        catch (_) {
            console.error('[Mokka chatbot] Respuesta no JSON en ' + contexto, res.status, raw.slice(0, 300));
            throw new Error('El servidor devolvió una respuesta no válida (HTTP ' + res.status + '). Revisa la configuración de la web o inténtalo más tarde.');
        }
        if (!res.ok && data && data.ok !== false) {
            throw new Error('El servidor respondió HTTP ' + res.status + '. Inténtalo de nuevo.');
        }
        return data;
    }

    function h(tag, attrs, text) {
        const e = document.createElement(tag);
        Object.keys(attrs || {}).forEach(k => e.setAttribute(k, attrs[k]));
        if (text !== undefined) e.textContent = text;
        return e;
    }

    function buildUI() {
        el.fab = h('button', { class: 'chat-fab', type: 'button', 'aria-label': 'Abrir asistente Mokka Café' }, '💬');
        el.panel = h('div', { class: 'chat-panel', role: 'dialog', 'aria-label': 'Asistente Mokka Café' });

        const head = h('div', { class: 'chat-head' });
        head.appendChild(h('span', { class: 'chat-ico' }, '☕'));
        const title = h('div', { class: 'chat-title' });
        title.appendChild(h('strong', {}, 'Asistente Mokka'));
        title.appendChild(h('small', {}, 'Una sola conversación · menú real'));
        head.appendChild(title);
        const btnReset = h('button', { type: 'button', 'aria-label': 'Reiniciar', title: 'Empezar de nuevo' }, '↻');
        const btnClose = h('button', { type: 'button', 'aria-label': 'Cerrar' }, '✕');
        head.appendChild(btnReset);
        head.appendChild(btnClose);

        el.msgs = h('div', { class: 'chat-msgs', 'aria-live': 'polite' });
        el.choices = h('div', { class: 'chat-choices' });
        el.form = h('form', { class: 'chat-form', autocomplete: 'off' });
        el.input = h('input', { type: 'text', maxlength: '1200', 'aria-label': 'Tu mensaje' });
        const send = h('button', { type: 'submit', 'aria-label': 'Enviar' }, '➤');
        el.form.appendChild(el.input);
        el.form.appendChild(send);

        el.panel.appendChild(head);
        el.panel.appendChild(el.msgs);
        el.panel.appendChild(el.choices);
        el.panel.appendChild(el.form);
        document.body.appendChild(el.panel);
        document.body.appendChild(el.fab);

        el.fab.addEventListener('click', () => open());
        btnClose.addEventListener('click', close);
        btnReset.addEventListener('click', () => { if (!busy && !enviando) startConversacion({ reset: true }); });
        el.form.addEventListener('submit', onSubmitText);
        document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
    }

    function scrollBottom() { el.msgs.scrollTop = el.msgs.scrollHeight; }

    function userSay(text) {
        el.msgs.appendChild(h('div', { class: 'chat-msg user' }, text));
        scrollBottom();
    }

    async function say(text) {
        const typing = h('div', { class: 'chat-msg bot typing' });
        typing.appendChild(h('i')); typing.appendChild(h('i')); typing.appendChild(h('i'));
        el.msgs.appendChild(typing);
        scrollBottom();
        if (DELAY) await sleep(DELAY);
        const msg = h('div', { class: 'chat-msg bot' }, text);
        el.msgs.replaceChild(msg, typing);
        scrollBottom();
        return msg;
    }

    function clearInput() {
        textHandler = null;
        el.choices.textContent = '';
        el.form.classList.remove('show');
        el.input.value = '';
    }

    function setChoices(list, opts) {
        clearInput();
        list.forEach(c => {
            const b = h('button', { type: 'button', class: 'chat-chip' + (c.cls ? ' ' + c.cls : '') }, c.label);
            b.addEventListener('click', () => onChoice(c));
            el.choices.appendChild(b);
        });
        if (opts && opts.text) showText(opts.text);
        else if (fase === 'conversar') mostrarTextoLibre();
        scrollBottom();
    }

    function showText(cfg) {
        textHandler = cfg.onText;
        el.input.setAttribute('placeholder', cfg.placeholder || 'Escribe aquí…');
        el.input.setAttribute('inputmode', cfg.inputMode || 'text');
        el.form.classList.add('show');
        if (!/Mobi|Android/i.test(navigator.userAgent || '')) el.input.focus();
        scrollBottom();
    }

    function mostrarTextoLibre() {
        el.input.setAttribute('placeholder', 'Pregunta, pide un producto o confirma tu orden…');
        el.input.setAttribute('inputmode', 'text');
        el.form.classList.add('show');
    }

    async function onChoice(c) {
        if (busy) return;
        busy = true;
        try {
            userSay(c.label.replace(/^[^\p{L}\p{N}$]+/u, '') || c.label);
            clearInput();
            await c.fn();
        } finally { busy = false; if (fase === 'conversar') mostrarTextoLibre(); }
    }

    async function onSubmitText(e) {
        e.preventDefault();
        const raw = el.input.value.trim();
        if (!raw || busy) return;
        if (textHandler) {
            busy = true;
            try {
                const handler = textHandler;
                userSay(raw);
                clearInput();
                await handler(raw);
            } finally { busy = false; }
            return;
        }
        if (fase === 'pedido') return;
        busy = true;
        try {
            userSay(raw);
            el.input.value = '';
            await enviarConversacion(raw);
        } finally { busy = false; mostrarTextoLibre(); el.input.focus(); }
    }

    function chipsConversacion() {
        const chips = [
            { label: '✨ Recomiéndame', fn: () => enviarConversacion('¿Qué me recomiendas?') },
            { label: '📋 Ver menú', fn: () => enviarConversacion('¿Qué tienen en el menú?') },
        ];
        if (typeof cart !== 'undefined' && cart.length) {
            chips.push({ label: '🛒 Confirmar pedido', cls: 'primary', fn: () => startPedido({ useCart: true }) });
        }
        chips.push({ label: '👤 Operador', fn: () => enviarConversacion('Quiero hablar con un operador') });
        return setChoices(chips);
    }

    async function enviarConversacion(mensaje) {
        const pending = await say('Estoy revisando el menú de Mokka Café…');
        try {
            const r = await fetch(API + '?action=chat_asistente', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ mensaje: mensaje, session_id: sessionId, carrito: snapshotCarrito() }),
            });
            const data = await respuestaJSON(r, 'chat_asistente');
            if (!data.ok) throw new Error(data.error || 'No se pudo obtener respuesta.');
            sessionId = data.session_id || sessionId;
            try { localStorage.setItem(SID_KEY, sessionId); } catch (e) {}
            lastMsgId = data.last_id || lastMsgId;
            pending.textContent = data.respuesta || 'Listo.';
            if (data.modo === 'operador' || (data.estado && data.estado !== 'ia')) {
                esperandoOperador = true;
                iniciarPoll();
            }
            await aplicarAcciones(data.acciones || []);
        } catch (err) {
            pending.textContent = (err && err.message) ? err.message : 'No pude responder en este momento. Inténtalo de nuevo.';
            chipsConversacion();
        }
    }

    async function aplicarAcciones(acciones) {
        let checkout = false;
        const sugeridos = [];
        for (let i = 0; i < acciones.length; i++) {
            const a = acciones[i];
            if (a.tipo === 'agregar_carrito' && a.producto) {
                await agregarDesdeAsistente(a.producto, a.qty || 1);
            } else if (a.tipo === 'sugerir_productos' && a.productos) {
                a.productos.forEach(function (p) { sugeridos.push(p); });
            } else if (a.tipo === 'iniciar_checkout') {
                checkout = true;
            } else if (a.tipo === 'derivar_operador') {
                esperandoOperador = true;
                iniciarPoll();
            }
        }
        if (checkout) {
            await say('Cuando confirmes, el servidor validará precios, stock y opciones. Todavía no hay una compra registrada.');
            return startPedido({ useCart: true });
        }
        if (sugeridos.length) return chipsProductos(sugeridos);
        return chipsConversacion();
    }

    function chipsProductos(lista) {
        const chips = lista.slice(0, 6).map(function (p) {
            const etiqueta = p.consultar_precio
                ? p.nombre + ' · consultar'
                : (!p.disponible ? p.nombre + ' · agotado' : '➕ ' + p.nombre + ' · ' + fmtUSD(p.precio));
            return {
                label: etiqueta,
                fn: function () {
                    if (!p.disponible) return say('Ese producto está agotado por ahora.').then(chipsConversacion);
                    if (p.consultar_precio) return say('El precio de ' + p.nombre + ' se confirma con el equipo.').then(chipsConversacion);
                    return agregarDesdeAsistente(p, 1);
                },
            };
        });
        if (typeof cart !== 'undefined' && cart.length) {
            chips.push({ label: '✅ Confirmar pedido', cls: 'primary', fn: () => startPedido({ useCart: true }) });
        }
        chips.push({ label: 'Seguir conversando', fn: chipsConversacion });
        return setChoices(chips);
    }

    async function agregarDesdeAsistente(p, qty) {
        const grupos = p.grupos || [];
        if (grupos.length) return pedirGrupos(p, qty, grupos, 0, []);
        return finalizarAgregar(p, qty, []);
    }

    function pedirGrupos(p, qty, grupos, idx, chosen) {
        if (idx >= grupos.length) return finalizarAgregar(p, qty, chosen);
        const g = grupos[idx];
        const oblig = g.obligatorio ? ' (obligatorio)' : '';
        const chips = (g.opciones || []).map(function (o) {
            const extra = Number(o.extra || 0) > 0 ? ' (+' + fmtUSD(o.extra) + ')' : '';
            return {
                label: o.nombre + extra,
                fn: function () {
                    const next = chosen.concat([o.id]);
                    if (g.tipo === 'varias') {
                        return pedirGrupoVarias(p, qty, grupos, idx, next, g);
                    }
                    return pedirGrupos(p, qty, grupos, idx + 1, next);
                },
            };
        });
        if (!g.obligatorio) {
            chips.push({ label: 'Sin ' + g.nombre.toLowerCase(), fn: () => pedirGrupos(p, qty, grupos, idx + 1, chosen) });
        }
        return say('Elige ' + g.nombre + ' para ' + p.nombre + oblig + ':').then(function () { return setChoices(chips); });
    }

    function pedirGrupoVarias(p, qty, grupos, idx, chosen, g) {
        const chips = (g.opciones || []).map(function (o) {
            const ya = chosen.indexOf(o.id) !== -1;
            return {
                label: (ya ? '✓ ' : '') + o.nombre,
                fn: function () {
                    let next = chosen.slice();
                    const pos = next.indexOf(o.id);
                    if (pos === -1) next.push(o.id); else next.splice(pos, 1);
                    return pedirGrupoVarias(p, qty, grupos, idx, next, g);
                },
            };
        });
        chips.push({ label: 'Listo', cls: 'primary', fn: () => pedirGrupos(p, qty, grupos, idx + 1, chosen) });
        return setChoices(chips);
    }

    async function finalizarAgregar(p, qty, opcionesIds) {
        const extra = extraOpciones(p, opcionesIds);
        const precio = Number(p.precio) + extra;
        if (typeof addToCart === 'function') {
            addToCart(p.id, p.nombre, precio, { opciones: opcionesIds, qty: qty || 1 });
        } else {
            if (typeof showToast === 'function') showToast('Añadido: ' + p.nombre);
        }
        await say('Añadí ' + (qty || 1) + '× ' + p.nombre + ' a tu carrito. El pedido aún no está confirmado.');
        return chipsConversacion();
    }

    function iniciarPoll() {
        if (pollTimer) return;
        pollTimer = setInterval(function () {
            if (!el.panel.classList.contains('open') || !sessionId) return;
            fetch(API + '?action=chat_novedades', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ session_id: sessionId, after_id: lastMsgId }),
            }).then(function (r) { return r.json(); }).then(function (data) {
                if (!data || !data.ok || !data.mensajes) return;
                data.mensajes.forEach(function (m) {
                    const n = document.createElement('div');
                    n.className = 'chat-msg bot';
                    n.textContent = (m.rol === 'operador' ? '👤 Equipo Mokka: ' : '') + m.contenido;
                    el.msgs.appendChild(n);
                });
                if (data.last_id) lastMsgId = data.last_id;
                if (data.mensajes.length) scrollBottom();
            }).catch(function () {});
        }, 4000);
    }

    function completo(p) {
        switch (p) {
            case 'tipo':       return !!order.tipo;
            case 'cedula':     return !!order.cedula;
            case 'nombre':     return !!order.nombre;
            case 'telefono':   return !!order.telefono;
            case 'direccion':  return order.tipo !== 'Delivery' || !!order.direccion;
            case 'items':      return order.itemsListos && order.items.length > 0;
            case 'metodo':     return !!order.metodo;
            case 'referencia': { const m = metodoActual(); return !m || !m.ref || !!order.referencia; }
        }
        return true;
    }

    function siguiente() {
        const p = PASOS.find(x => !completo(x));
        return p ? preguntar(p) : confirmar();
    }

    async function preguntar(p) {
        switch (p) {
            case 'tipo':
                await say('¿Cómo quieres tu orden?');
                return setChoices(TIPOS.map(t => ({ label: t.l, fn: () => { order.tipo = t.v; return siguiente(); } })));

            case 'cedula':
                return textStep({
                    pregunta: 'Para registrar tu orden necesito tu cédula (ej: V-12345678).',
                    placeholder: 'V-12345678',
                    validar: v => { const c = normCedula(v); return c ? { ok: true, valor: c } : { ok: false, error: 'Esa cédula no parece válida. Usa de 6 a 9 dígitos, por ejemplo V-12345678.' }; },
                    guardar: v => { order.cedula = v; },
                });

            case 'nombre':
                return textStep({
                    pregunta: '¿A nombre de quién va la orden?',
                    placeholder: 'Nombre y apellido',
                    validar: v => v.length >= 2 ? { ok: true, valor: v.slice(0, 80) } : { ok: false, error: 'Escribe tu nombre, por favor.' },
                    guardar: v => { order.nombre = v; },
                });

            case 'telefono':
                return textStep({
                    pregunta: '¿Cuál es tu número de teléfono? (ej: 0412-1234567)',
                    placeholder: '0412-1234567',
                    inputMode: 'tel',
                    validar: v => { const t = normTel(v); return t ? { ok: true, valor: t } : { ok: false, error: 'Ese teléfono no parece válido. Escríbelo con 11 dígitos, por ejemplo 0412-1234567.' }; },
                    guardar: v => { order.telefono = v; },
                });

            case 'direccion':
                return textStep({
                    pregunta: '¿A qué dirección enviamos tu delivery? Incluye zona y un punto de referencia.',
                    placeholder: 'Av., calle, casa/edificio, referencia',
                    validar: v => v.length >= 8 ? { ok: true, valor: v.slice(0, 200) } : { ok: false, error: 'Necesito una dirección más completa para poder llegar.' },
                    guardar: v => { order.direccion = v; },
                });

            case 'items':
                return pasoItems();

            case 'metodo': {
                await say('¿Cómo vas a pagar? El total de tu orden es ' + precioTexto(totalUSD()) + '.');
                return setChoices(menu.metodos.map(m => ({
                    label: m.nombre,
                    fn: () => { order.metodo = m.nombre; order.referencia = ''; return siguiente(); },
                })));
            }

            case 'referencia': {
                const datos = menu.datos_pago ? 'Datos para pagar:\n' + menu.datos_pago + '\n\n' : '';
                return textStep({
                    pregunta: datos + 'Cuando hayas pagado con ' + order.metodo + ', escribe el número de referencia del pago.',
                    placeholder: 'Nº de referencia',
                    validar: v => v.length >= 4 ? { ok: true, valor: v.slice(0, 40) } : { ok: false, error: 'La referencia debe tener al menos 4 caracteres.' },
                    guardar: v => { order.referencia = v; },
                });
            }
        }
    }

    async function textStep(cfg) {
        if (cfg.pregunta) await say(cfg.pregunta);
        mostrarTextStep(cfg);
    }
    function mostrarTextStep(cfg) {
        setChoices([], {
            text: {
                placeholder: cfg.placeholder, inputMode: cfg.inputMode,
                onText: async raw => {
                    const r = cfg.validar(raw);
                    if (!r.ok) { await say(r.error); return mostrarTextStep(cfg); }
                    cfg.guardar(r.valor);
                    return siguiente();
                },
            },
        });
    }

    async function pasoItems() {
        if (pendingNotes.length) return pedirNota(pendingNotes[0]);
        return menuItems();
    }

    async function menuItems() {
        if (!order.items.length) {
            await say('¿Qué te provoca? Elige una categoría 👇');
            return mostrarCategorias();
        }
        await say(resumenItems() + '\n\n¿Quieres algo más?');
        return setChoices([
            { label: '➕ Agregar otro producto', fn: () => { return say('Elige una categoría 👇').then(mostrarCategorias); } },
            { label: '🗑️ Quitar un producto', fn: quitarMenu },
            { label: '✅ Terminar pedido', cls: 'primary', fn: () => { order.itemsListos = true; return siguiente(); } },
            { label: '💬 Volver al chat', fn: () => startConversacion({}) },
        ]);
    }

    function mostrarCategorias() {
        const chips = [];
        if (menu.promos.length) chips.push({ label: '🔥 Promos', fn: () => mostrarProductos('🔥 Promos', menu.promos) });
        menu.categorias.forEach(c => chips.push({ label: c.icono + ' ' + c.nombre, fn: () => mostrarProductos(c.icono + ' ' + c.nombre, c.productos, c.nota) }));
        if (order.items.length) chips.push({ label: '← Volver', fn: menuItems });
        return setChoices(chips);
    }

    async function mostrarProductos(titulo, lista, nota) {
        const detalle = lista.filter(p => p.descripcion).map(p => '• ' + p.nombre + ': ' + p.descripcion).join('\n');
        await say(titulo + (nota ? ' (' + nota + ')' : '') + (detalle ? '\n' + detalle : '') + '\n\nElige uno:');
        const chips = lista.map(p => ({
            label: p.consultar_precio ? p.nombre + ' — Precio por consultar' : p.nombre + ' — ' + fmtUSD(p.precio),
            fn: () => p.consultar_precio ? consultarPrecio(p) : pedirCantidad(p)
        }));
        chips.push({ label: '← Categorías', fn: mostrarCategorias });
        return setChoices(chips);
    }

    async function consultarPrecio(p) {
        const numero = String(typeof WHATSAPP_NUMBER !== 'undefined' ? WHATSAPP_NUMBER : '').replace(/\D/g, '');
        if (numero) {
            const mensaje = `Hola, Mokka Café. Quisiera consultar el precio y la disponibilidad de ${p.nombre}.`;
            window.open(`https://wa.me/${numero}?text=${encodeURIComponent(mensaje)}`, '_blank', 'noopener,noreferrer');
            await say(`El precio de ${p.nombre} se confirma por WhatsApp. El artículo no se ha añadido a tu pedido.`);
        } else {
            await say(`El precio de ${p.nombre} se confirma directamente con Mokka Café. No hay un WhatsApp configurado en este momento.`);
        }
        return menuItems();
    }

    async function pedirCantidad(p) {
        await say('¿Cuántas unidades de ' + p.nombre + '?');
        const chips = [1, 2, 3, 4].map(n => ({ label: String(n), fn: () => despuesCantidad(p, n) }));
        return setChoices(chips, {
            text: {
                placeholder: 'Otra cantidad (1 a 50)', inputMode: 'numeric',
                onText: async raw => {
                    const n = parseInt(raw, 10);
                    if (!(n >= 1 && n <= 50)) { await say('Escribe una cantidad entre 1 y 50.'); return pedirCantidad(p); }
                    return despuesCantidad(p, n);
                },
            },
        });
    }

    function despuesCantidad(p, qty) {
        const grupos = p.grupos || [];
        if (grupos.length) return pedirGruposPedido(p, qty, grupos, 0, []);
        return agregarItem(p, qty, []);
    }

    function pedirGruposPedido(p, qty, grupos, idx, chosen) {
        if (idx >= grupos.length) return agregarItem(p, qty, chosen);
        const g = grupos[idx];
        const chips = (g.opciones || []).map(function (o) {
            const extra = Number(o.extra || 0) > 0 ? ' (+' + fmtUSD(o.extra) + ')' : '';
            return {
                label: o.nombre + extra,
                fn: function () {
                    return pedirGruposPedido(p, qty, grupos, idx + 1, chosen.concat([o.id]));
                },
            };
        });
        if (!g.obligatorio) chips.push({ label: 'Omitir', fn: () => pedirGruposPedido(p, qty, grupos, idx + 1, chosen) });
        return say('Elige ' + g.nombre + (g.obligatorio ? ' (obligatorio)' : '') + ':').then(function () { return setChoices(chips); });
    }

    function agregarItem(p, qty, opcionesIds) {
        opcionesIds = opcionesIds || [];
        const extra = extraOpciones(p, opcionesIds);
        const item = { id: p.id, nombre: p.nombre, precio: Number(p.precio) + extra, qty: qty, nota: '', opciones: opcionesIds };
        order.items.push(item);
        order.itemsListos = false;
        pendingNotes.push(item);
        if (typeof addToCart === 'function') {
            addToCart(p.id, p.nombre, item.precio, { opciones: opcionesIds, qty: qty, silent: true });
        }
        return pedirNota(item);
    }

    async function pedirNota(item) {
        await say('¿Alguna característica para ' + item.qty + 'x ' + item.nombre + '?\nEj: sin cebolla, extra queso, tamaño grande, leche deslactosada…');
        const terminar = () => { pendingNotes = pendingNotes.filter(x => x !== item); return pasoItems(); };
        return setChoices([{ label: 'Ninguna', fn: terminar }], {
            text: {
                placeholder: 'Ej: sin cebolla, bien caliente',
                onText: async raw => { item.nota = raw.slice(0, 200); return terminar(); },
            },
        });
    }

    async function quitarMenu() {
        await say('¿Cuál quieres quitar?');
        const chips = order.items.map((it, idx) => ({
            label: '✖ ' + it.qty + 'x ' + it.nombre,
            cls: 'danger',
            fn: () => {
                order.items.splice(idx, 1);
                pendingNotes = pendingNotes.filter(x => x !== it);
                order.itemsListos = false;
                return pasoItems();
            },
        }));
        chips.push({ label: '← Volver', fn: menuItems });
        return setChoices(chips);
    }

    function resumenItems() {
        return order.items.map(i =>
            '• ' + i.qty + 'x ' + i.nombre + ' — ' + fmtUSD(i.precio * i.qty) + (i.nota ? '\n    ↳ ' + i.nota : '')
        ).join('\n') + '\nSubtotal: ' + precioTexto(totalUSD());
    }

    function resumenOrden() {
        const l = ['📋 Resumen de tu orden', ''];
        l.push('Tipo: ' + order.tipo);
        l.push('Cédula: ' + order.cedula);
        l.push('Nombre: ' + order.nombre);
        l.push('Teléfono: ' + order.telefono);
        if (order.tipo === 'Delivery') l.push('Dirección: ' + order.direccion);
        l.push('Pago: ' + order.metodo + (order.referencia ? ' (ref. ' + order.referencia + ')' : ''));
        l.push('', 'Productos:', resumenItems().replace(/\nSubtotal:.*$/, ''));
        l.push('', 'Total: ' + precioTexto(totalUSD()));
        l.push('', 'Al confirmar, el servidor valida precios, stock y opciones. Todavía no hay un pago registrado.');
        return l.join('\n');
    }

    async function confirmar() {
        await say(resumenOrden());
        return setChoices([
            { label: '✅ Confirmar pedido', cls: 'primary', fn: enviar },
            { label: '✏️ Corregir algo', fn: menuCorregir },
            { label: '❌ Cancelar', cls: 'danger', fn: cancelar },
        ]);
    }

    async function menuCorregir() {
        order.idem = '';
        await say('¿Qué quieres corregir?');
        const chips = [
            { label: 'Tipo de orden', fn: () => { order.tipo = ''; return siguiente(); } },
            { label: 'Cédula', fn: () => { order.cedula = ''; return siguiente(); } },
            { label: 'Nombre', fn: () => { order.nombre = ''; return siguiente(); } },
            { label: 'Teléfono', fn: () => { order.telefono = ''; return siguiente(); } },
        ];
        if (order.tipo === 'Delivery') chips.push({ label: 'Dirección', fn: () => { order.direccion = ''; return siguiente(); } });
        chips.push({ label: 'Productos', fn: () => { order.itemsListos = false; return siguiente(); } });
        chips.push({ label: 'Método de pago', fn: () => { order.metodo = ''; order.referencia = ''; return siguiente(); } });
        chips.push({ label: '← Volver al resumen', fn: confirmar });
        return setChoices(chips);
    }

    async function cancelar() {
        await say('Orden cancelada. No se guardó nada.');
        fase = 'conversar';
        return chipsConversacion();
    }

    let pedidoActual = null;

    function nuevaIdem() {
        const a = new Uint8Array(16);
        (window.crypto || window.msCrypto).getRandomValues(a);
        return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    function payload() {
        return {
            action: 'crear_pedido',
            idem: order.idem || (order.idem = nuevaIdem()),
            origen: 'chatbot',
            tipo: order.tipo,
            cedula: order.cedula,
            nombre: order.nombre,
            telefono: order.telefono,
            direccion: order.tipo === 'Delivery' ? order.direccion : '',
            metodo_pago: order.metodo,
            referencia_pago: order.referencia,
            items: order.items.map(i => ({ id: i.id, qty: i.qty, nota: i.nota, opciones: i.opciones || [] })),
        };
    }

    function numeroComanda() {
        const configurado = String(typeof WHATSAPP_NUMBER !== 'undefined' ? WHATSAPP_NUMBER : '').replace(/\D/g, '');
        return configurado || '584228899641';
    }

    function textoComanda(data) {
        let m = '*Comanda Mokka Café #' + data.pedido_id + '*\n\n';
        m += '*Tipo:* ' + order.tipo + '\n*Cliente:* ' + order.nombre + '\n*Cédula:* ' + data.cedula + '\n*Teléfono:* ' + data.telefono + '\n';
        if (order.tipo === 'Delivery') m += '*Dirección:* ' + order.direccion + '\n';
        m += '*Pago:* ' + order.metodo + (data.pago && data.pago.referencia ? ' (ref. ' + data.pago.referencia + ')' : '') + (data.pago ? ' · a pagar: ' + data.pago.monto_texto : '') + '\n\n*Productos:*\n';
        data.items.forEach(function (i) {
            m += '• ' + i.qty + 'x ' + i.nombre + ' — ' + fmtUSD(i.precio * i.qty) + (i.nota ? '\n   ' + i.nota : '') + '\n';
        });
        m += '\n*Total USD:* ' + fmtUSD(data.subtotal);
        if (data.tasa > 0) m += '\n*Total Bs:* ' + fmtBs(data.total_bs);
        return m;
    }

    async function enviar() {
        if (enviando) return;
        enviando = true;
        const ventanaComanda = window.open('about:blank', 'mokkaComanda');
        await say('Validando y registrando tu orden en el servidor…');
        let data;
        try {
            if (!window.MokkaApi) throw new Error('Falta cargar api.js. Recarga la página con Ctrl+F5.');
            data = await window.MokkaApi.post('crear_pedido', payload());
        } catch (e) {
            console.error('[Mokka chatbot] Error al guardar pedido:', e);
            if (ventanaComanda && !ventanaComanda.closed) ventanaComanda.close();
            enviando = false;
            const mensaje = (e && e.message && e.message !== 'Failed to fetch')
                ? 'No se pudo guardar la orden. ' + e.message
                : 'No pude conectar con el servidor. Revisa tu conexión e inténtalo de nuevo.';
            await say(mensaje);
            return setChoices([
                { label: '🔄 Reintentar', cls: 'primary', fn: enviar },
                { label: '✏️ Corregir algo', fn: menuCorregir },
            ]);
        }
        enviando = false;

        if (!data.ok) {
            if (ventanaComanda && !ventanaComanda.closed) ventanaComanda.close();
            await say('⚠️ ' + (data.error || 'No se pudo guardar la orden.'));
            const limpiar = {
                tipo: () => { order.tipo = ''; },
                cedula: () => { order.cedula = ''; },
                nombre: () => { order.nombre = ''; },
                telefono: () => { order.telefono = ''; },
                direccion: () => { order.direccion = ''; },
                metodo: () => { order.metodo = ''; order.referencia = ''; },
                referencia: () => { order.referencia = ''; },
                items: () => { order.items = []; order.itemsListos = false; pendingNotes = []; },
            };
            if (data.campo && limpiar[data.campo]) { limpiar[data.campo](); return siguiente(); }
            return setChoices([{ label: '🔄 Reintentar', fn: enviar }, { label: '✏️ Corregir algo', fn: menuCorregir }]);
        }

        if (typeof vaciarCarrito === 'function') vaciarCarrito();
        const tot = data.tasa > 0 ? fmtUSD(data.subtotal) + ' · ' + fmtBs(data.total_bs) : fmtUSD(data.subtotal);
        const urlComanda = 'https://wa.me/' + numeroComanda() + '?text=' + encodeURIComponent(textoComanda(data));
        if (ventanaComanda && !ventanaComanda.closed) ventanaComanda.location.href = urlComanda;
        await say('✅ Orden #' + data.pedido_id + ' registrada. Total: ' + tot + '\nLa comanda se abrió en WhatsApp al 0422-8899641. Pulsa Enviar allí. El pedido ya se puede ver en el CRM.');

        pedidoActual = data;
        if (data.pago && window.MokkaPago) {
            window.MokkaPago.open(data, { onUpdate: function (r) { pedidoActual = r; } });
        }
        return setChoices(chipsPostPedido(data));
    }

    function chipsPostPedido(data) {
        const chips = [];
        if (data.pago && window.MokkaPago) {
            chips.push({
                label: data.pago.ref_requerida ? '💳 Ver datos y reportar pago' : '💳 Ver cómo pagar',
                cls: 'primary',
                fn: () => {
                    window.MokkaPago.open(pedidoActual || data, { onUpdate: function (r) { pedidoActual = r; } });
                    return setChoices(chipsPostPedido(data));
                },
            });
        }
        chips.push({ label: '📲 Reenviar comanda por WhatsApp', cls: 'primary', fn: () => { abrirWhatsApp(numeroComanda(), pedidoActual || data); return despedida(); } });
        chips.push({ label: '🆕 Hacer otra orden', fn: () => startConversacion({ reset: true }) });
        return chips;
    }

    async function despedida() {
        await say('¡Gracias por pedir en Mokka Café! ☕');
        fase = 'conversar';
        return chipsConversacion();
    }

    function abrirWhatsApp(numero, data) {
        window.open('https://wa.me/' + String(numero).replace(/\D/g, '') + '?text=' + encodeURIComponent(textoComanda(data)), 'mokkaComanda');
    }

    async function cargarMenu() {
        const res = await fetch(API + '?action=menu', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
        const data = await respuestaJSON(res, 'menu');
        if (!data.ok) throw new Error(data.error || 'No se pudo cargar el menú.');
        if (!Array.isArray(data.categorias) || !Array.isArray(data.promos) || !Array.isArray(data.metodos)) {
            throw new Error('La respuesta del menú está incompleta. Contacta al administrador.');
        }
        menu = data;
    }

    function copiarCarritoAOrden() {
        if (typeof cart === 'undefined' || !cart.length) return;
        order.items = cart.map(function (i) {
            return {
                id: i.id,
                nombre: i.nombre,
                precio: Number(i.precio),
                qty: i.qty,
                nota: i.nota || '',
                opciones: i.opciones || [],
            };
        });
        pendingNotes = [];
        order.itemsListos = order.items.length > 0;
    }

    async function startConversacion(opts) {
        opts = opts || {};
        fase = 'conversar';
        busy = true;
        try {
            clearInput();
            if (opts.reset || !iniciado) el.msgs.textContent = '';
            order = nuevoPedido();
            pendingNotes = [];
            iniciado = true;
            try { await cargarMenu(); } catch (e) {
                await say('Ahora mismo no puedo cargar el menú. Inténtalo de nuevo en un momento.');
                iniciado = false;
                return setChoices([{ label: '🔄 Reintentar', cls: 'primary', fn: () => startConversacion(opts) }]);
            }
            if (opts.reset || !el.msgs.childNodes.length) {
                await say('¡Hola! Soy el asistente de Mokka Café ☕\nPuedo consultar el menú real, recomendarte y añadir productos a tu carrito. Cuando quieras comprar, confirmamos la orden en el servidor.');
            }
            mostrarTextoLibre();
            return chipsConversacion();
        } finally { busy = false; }
    }

    async function startPedido(opts) {
        opts = opts || {};
        fase = 'pedido';
        busy = true;
        try {
            clearInput();
            order = nuevoPedido();
            pendingNotes = [];
            iniciado = true;
            try { await cargarMenu(); }
            catch (e) {
                console.error('[Mokka chatbot] No se pudo cargar el menú:', e);
                const causa = (e && e.message && e.message !== 'Failed to fetch') ? '\n\nDetalle: ' + e.message : '';
                await say('Ahora mismo no puedo cargar el menú. Inténtalo de nuevo en un momento.' + causa);
                iniciado = false;
                fase = 'conversar';
                return setChoices([{ label: '🔄 Reintentar', cls: 'primary', fn: () => startPedido(opts) }]);
            }
            await say('Vamos a registrar tu orden. El pago no se confirma hasta que el servidor la cree correctamente.');
            if (!menu.abierto) {
                await say('Ojo: ahora mismo el local aparece como cerrado' + (menu.horario ? ' (' + menu.horario + ')' : '') + '. Puedes continuar, pero tu orden quedará pendiente hasta que abramos.');
            }
            if (opts.useCart) copiarCarritoAOrden();
            if (aplicarPerfilGuardado()) {
                await say('Usaré los datos de tu perfil (' + order.nombre + '). No hace falta repetirlos.');
            }
            await siguiente();
        } finally { busy = false; }
    }

    function open(opts) {
        opts = opts || {};
        el.panel.classList.add('open');
        el.fab.classList.add('hidden');
        iniciarPoll();
        if (opts.useCart) return startPedido(opts);
        if (!iniciado) return startConversacion(opts);
        if (fase === 'conversar') mostrarTextoLibre();
    }

    function close() {
        el.panel.classList.remove('open');
        el.fab.classList.remove('hidden');
    }

    window.Chatbot = { open: open, close: close, conversar: startConversacion, checkout: startPedido };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', buildUI);
    else buildUI();
})();
