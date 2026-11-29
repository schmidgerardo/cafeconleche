// Cliente de la API de Mokka Café: añade el token firmado, la cabecera propia y maneja el vencimiento del token.
(function () {
    'use strict';
    let tokenP = null;

    function pedirToken() {
        return fetch('api.php?action=token', { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (d) { if (!d || !d.ok) throw new Error('No se pudo iniciar la sesión de pedido.'); return d.token; });
    }
    function token(forzar) {
        if (forzar || !tokenP) tokenP = pedirToken().catch(function (e) { tokenP = null; throw e; });
        return tokenP;
    }

    // POST con JSON. Devuelve siempre el objeto de la API (también cuando ok=false); lanza solo si no hay conexión/respuesta válida.
    async function post(action, cuerpo, reintento) {
        const t = await token();
        const ctl = new AbortController();
        const timer = setTimeout(function () { ctl.abort(); }, 25000);
        let res, txt;
        try {
            res = await fetch('api.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: ctl.signal,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'mokka', 'X-Mokka-Token': t },
                body: JSON.stringify(Object.assign({ action: action }, cuerpo || {}))
            });
            txt = await res.text();
        } catch (e) {
            if (e && e.name === 'AbortError') throw new Error('El servidor tardó demasiado en responder.');
            throw e;
        } finally { clearTimeout(timer); }
        let data;
        try { data = JSON.parse(txt); }
        catch (e) { throw new Error('El servidor respondió algo inesperado (código ' + res.status + ').'); }
        if (data && data.token_vencido && !reintento) { await token(true); return post(action, cuerpo, true); }
        return data;
    }

    async function subir(action, campos, archivo, reintento) {
        const t = await token();
        const fd = new FormData();
        fd.append('action', action);
        Object.keys(campos || {}).forEach(function (k) { fd.append(k, campos[k]); });
        if (archivo) fd.append('comprobante', archivo);
        const ctl = new AbortController();
        const timer = setTimeout(function () { ctl.abort(); }, 25000);
        let res, txt;
        try {
            res = await fetch('api.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: ctl.signal,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'mokka', 'X-Mokka-Token': t },
                body: fd
            });
            txt = await res.text();
        } catch (e) {
            if (e && e.name === 'AbortError') throw new Error('El servidor tardó demasiado en responder.');
            throw e;
        } finally { clearTimeout(timer); }
        let data;
        try { data = JSON.parse(txt); }
        catch (e) { throw new Error('El servidor respondió algo inesperado (código ' + res.status + ').'); }
        if (data && data.token_vencido && !reintento) { await token(true); return subir(action, campos, archivo, true); }
        return data;
    }

    window.MokkaApi = { token: token, post: post, subir: subir };
})();
