// Ventana de pago de Mokka Café: monto exacto, cuenta regresiva de la tasa congelada, datos de cobro y reporte del pago.
// Se abre después de crear la orden (los datos de cobro nunca viajan en el HTML de la página).
(function () {
    'use strict';
    let overlay = null, timer = null, previo = null, actual = null, hooks = {}, fin = 0;

    function h(tag, attrs, text) {
        const e = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
        if (text !== undefined) e.textContent = text;
        return e;
    }
    function mmss(seg) {
        seg = Math.max(0, seg);
        return String(Math.floor(seg / 60)).padStart(2, '0') + ':' + String(seg % 60).padStart(2, '0');
    }

    function cerrar() {
        if (!overlay) return;
        clearInterval(timer);
        overlay.remove(); overlay = null;
        document.removeEventListener('keydown', onKey, true);
        document.body.style.overflow = '';
        if (previo && previo.focus) { try { previo.focus(); } catch (e) {} }
        if (typeof hooks.onClose === 'function') hooks.onClose(actual);
    }

    function onKey(e) {
        if (!overlay) return;
        if (e.key === 'Escape') { e.stopPropagation(); cerrar(); return; }
        if (e.key !== 'Tab') return;
        const f = Array.prototype.filter.call(
            overlay.querySelectorAll('button, input, a[href], textarea'),
            function (x) { return !x.disabled && x.offsetParent !== null; });
        if (!f.length) return;
        const primero = f[0], ultimo = f[f.length - 1];
        if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
        else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
    }

    function estado(msg, tipo) {
        const s = overlay && overlay.querySelector('.pago-estado');
        if (!s) return;
        s.textContent = msg || '';
        s.className = 'pago-estado' + (tipo ? ' ' + tipo : '');
    }

    async function copiar(texto) {
        try { await navigator.clipboard.writeText(texto); estado(' Datos copiados.', 'ok'); }
        catch (e) { estado('No se pudo copiar automáticamente: selecciona el texto y cópialo.', 'error'); }
    }

    async function llamar(accion, extra, btn) {
        if (btn) btn.disabled = true;
        estado('Un momento…');
        try {
            const r = await window.MokkaApi.post(accion, Object.assign({ pedido_id: actual.pedido_id, codigo: actual.codigo }, extra || {}));
            if (!r.ok) { estado(r.error || 'No se pudo completar la acción.', 'error'); if (btn) btn.disabled = false; return; }
            actual = r;
            if (typeof hooks.onUpdate === 'function') hooks.onUpdate(r);
            render(accion === 'reportar_pago' ? ' ¡Pago reportado! Mokka Café lo verificará.' : ' Orden actualizada con la tasa BCV de hoy.');
        } catch (e) {
            estado((e && e.message && e.message !== 'Failed to fetch') ? e.message : 'No hay conexión. Inténtalo de nuevo.', 'error');
            if (btn) btn.disabled = false;
        }
    }

    function render(mensajeInicial) {
        const p = actual.pago;
        const box = overlay.querySelector('.pago-body');
        box.textContent = '';
        clearInterval(timer);

        const resumen = h('p', { 'class': 'pago-resumen' }, 'Total de la orden: ' + actual.total_usd_texto + (actual.total_bs_texto ? ' · ' + actual.total_bs_texto : ''));
        box.appendChild(resumen);

        const monto = h('div', { 'class': 'pago-monto' });
        monto.appendChild(h('span', { 'class': 'pago-monto-et' }, 'Paga exactamente'));
        monto.appendChild(h('strong', { 'class': 'pago-monto-val' }, p.monto_texto));
        if (p.nota_monto) monto.appendChild(h('span', { 'class': 'pago-nota' }, p.nota_monto));
        box.appendChild(monto);

        // Cuenta regresiva de la tasa congelada (solo pagos en Bs)
        let vencida = false;
        if (p.segundos_restantes !== null && p.segundos_restantes !== undefined) {
            fin = Date.now() + p.segundos_restantes * 1000;
            const cd = h('p', { 'class': 'pago-cuenta', role: 'timer', 'aria-live': 'off' });
            const accion = h('button', { type: 'button', 'class': 'pago-btn sec' }, 'Actualizar orden con la tasa de hoy');
            accion.hidden = true;
            accion.addEventListener('click', function () { llamar('recotizar', {}, accion); });
            const tick = function () {
                const seg = Math.round((fin - Date.now()) / 1000);
                if (seg > 0) { cd.textContent = ' Tasa BCV congelada por ' + mmss(seg); cd.className = 'pago-cuenta' + (seg < 120 ? ' poco' : ''); }
                else { cd.textContent = ' La cotización venció. Actualiza la orden para recalcular el monto en Bs.'; cd.className = 'pago-cuenta vencida'; accion.hidden = false; clearInterval(timer); }
            };
            tick(); timer = setInterval(tick, 1000);
            box.appendChild(cd); box.appendChild(accion);
            vencida = (fin - Date.now()) <= 0;
        }

        const inst = h('div', { 'class': 'pago-inst' });
        inst.appendChild(h('p', {}, p.desc));
        if (p.datos) {
            inst.appendChild(h('pre', { 'class': 'pago-datos', tabindex: '0', 'aria-label': 'Datos para pagar' }, p.datos));
            const cp = h('button', { type: 'button', 'class': 'pago-btn sec' }, ' Copiar datos');
            cp.addEventListener('click', function () { copiar(p.datos); });
            inst.appendChild(cp);
        } else if (p.ref_requerida) {
            inst.appendChild(h('p', { 'class': 'pago-nota' }, 'Mokka Café te confirma por WhatsApp los datos para pagar con ' + p.metodo + '.'));
        }
        if (p.qr) {
            const fig = h('figure', { 'class': 'pago-qr' });
            const img = h('img', { src: p.qr, alt: 'Código QR para pagar con ' + p.metodo, width: '180', height: '180', loading: 'lazy' });
            fig.appendChild(img); fig.appendChild(h('figcaption', {}, 'También puedes escanear este código.'));
            inst.appendChild(fig);
        }
        box.appendChild(inst);

        box.appendChild(h('p', { 'class': 'pago-como' }, p.como_reportar));

        if (p.ref_requerida && p.estado !== 'verificado') {
            const f = h('form', { 'class': 'pago-form', novalidate: 'novalidate' });
            const id = 'pagoRef' + Date.now();
            f.appendChild(h('label', { 'for': id }, p.ref_label));
            const inp = h('input', { id: id, type: 'text', maxlength: '64', autocomplete: 'off', autocapitalize: 'characters', spellcheck: 'false' });
            if (p.estado === 'reportado' && p.referencia) inp.value = p.referencia;
            const b = h('button', { type: 'submit', 'class': 'pago-btn' }, p.estado === 'reportado' ? 'Corregir referencia' : 'Reportar pago');
            f.appendChild(inp); f.appendChild(b);
            f.addEventListener('submit', function (e) { e.preventDefault(); llamar('reportar_pago', { referencia: inp.value }, b); });
            box.appendChild(f);

            const cap = h('div', { 'class': 'pago-captura' });
            cap.appendChild(h('p', {}, 'Si quieres, envía también la captura del pago.'));
            const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', 'aria-label': 'Captura del pago' });
            const enviarCap = h('button', { type: 'button', 'class': 'pago-btn sec' }, 'Enviar captura');
            enviarCap.addEventListener('click', function () {
                const foto = file.files && file.files[0];
                if (!foto) { estado('Elige la captura primero.', 'error'); return; }
                if (foto.size > 4 * 1024 * 1024) { estado('La captura debe pesar menos de 4 MB.', 'error'); return; }
                enviarCap.disabled = true;
                estado('Enviando la captura…');
                window.MokkaApi.subir('subir_comprobante', { pedido_id: actual.pedido_id, codigo: actual.codigo }, foto).then(function (r) {
                    if (!r || !r.ok) { estado((r && r.error) || 'No se pudo enviar la captura.', 'error'); enviarCap.disabled = false; return; }
                    actual = r;
                    if (typeof hooks.onUpdate === 'function') hooks.onUpdate(r);
                    estado('Captura enviada. Mokka Café la revisará.', 'ok');
                }).catch(function () {
                    estado('No hay conexión. Inténtalo de nuevo.', 'error');
                    enviarCap.disabled = false;
                });
            });
            cap.appendChild(file);
            cap.appendChild(enviarCap);
            box.appendChild(cap);
        }
        if (p.estado === 'verificado') box.appendChild(h('p', { 'class': 'pago-estado ok' }, ' Pago verificado. ¡Gracias!'));
        else if (p.estado === 'reportado' && !mensajeInicial) box.appendChild(h('p', { 'class': 'pago-nota' }, 'Pago reportado con la referencia ' + p.referencia + '. Mokka Café lo está verificando.'));

        const st = h('p', { 'class': 'pago-estado', role: 'status', 'aria-live': 'polite' });
        box.appendChild(st);
        if (mensajeInicial) { st.textContent = mensajeInicial; st.className = 'pago-estado ok'; }

        const cerrarBtn = h('button', { type: 'button', 'class': 'pago-btn sec pago-cerrar-fin' }, 'Cerrar');
        cerrarBtn.addEventListener('click', cerrar);
        box.appendChild(cerrarBtn);
        return vencida;
    }

    function abrir(resp, opciones) {
        if (!resp || !resp.pago) return;
        hooks = opciones || {};
        actual = resp;
        previo = document.activeElement;
        if (overlay) { clearInterval(timer); overlay.remove(); }

        overlay = h('div', { 'class': 'pago-overlay' });
        const caja = h('div', { 'class': 'pago-box', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'pagoTitulo' });
        const cab = h('div', { 'class': 'pago-cab' });
        cab.appendChild(h('h2', { id: 'pagoTitulo' }, 'Paga tu orden #' + resp.pedido_id));
        const x = h('button', { type: 'button', 'class': 'pago-x', 'aria-label': 'Cerrar' }, '✕');
        x.addEventListener('click', cerrar);
        cab.appendChild(x);
        caja.appendChild(cab);
        caja.appendChild(h('div', { 'class': 'pago-body' }));
        overlay.appendChild(caja);
        overlay.addEventListener('mousedown', function (e) { if (e.target === overlay) cerrar(); });
        document.body.appendChild(overlay);
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', onKey, true);
        render('');
        x.focus();
    }

    window.MokkaPago = { open: abrir, close: cerrar };
})();
