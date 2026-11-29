// Checkout manual. El asistente sigue disponible; esta vía no lo abre.
(function () {
    'use strict';

    var form = document.getElementById('checkoutForm');
    var modal = document.getElementById('checkoutModal');
    var errorEl = document.getElementById('checkoutError');
    var itemsEl = document.getElementById('checkoutItems');
    var dirWrap = document.getElementById('checkoutDir');
    var metodo = document.getElementById('checkoutMetodo');
    var enviar = document.getElementById('checkoutEnviar');
    if (!form || !modal) return;

    var metodosListos = false;
    var idem = '';

    function nuevaIdem() {
        var a = new Uint8Array(16);
        (window.crypto || window.msCrypto).getRandomValues(a);
        return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
    }

    function aviso(msg) {
        if (!errorEl) return;
        errorEl.hidden = !msg;
        errorEl.textContent = msg || '';
    }

    function tipoActual() {
        var marcado = form.querySelector('input[name="tipo"]:checked');
        return marcado ? marcado.value : 'Para llevar';
    }

    function pintarTipo() {
        var delivery = tipoActual() === 'Delivery';
        if (dirWrap) dirWrap.hidden = !delivery;
        var campo = form.elements.direccion;
        if (campo) campo.required = delivery;
    }

    function pintarItems() {
        if (!itemsEl || typeof cart === 'undefined') return;
        itemsEl.textContent = '';
        if (!cart.length) {
            itemsEl.appendChild(document.createTextNode('Todavía no hay productos. Elige uno en el menú.'));
            return;
        }
        cart.forEach(function (i) {
            var fila = document.createElement('p');
            fila.textContent = i.qty + ' × ' + i.nombre;
            itemsEl.appendChild(fila);
        });
    }

    function rellenarPerfil() {
        var p = window.MOKKA_PERFIL;
        if (!p) return;
        if (p.nombre && !form.nombre.value) form.nombre.value = p.nombre;
        if (p.cedula && !form.cedula.value) form.cedula.value = p.cedula;
        if (p.telefono && !form.telefono.value) form.telefono.value = p.telefono;
        if (p.direccion && form.direccion && !form.direccion.value) form.direccion.value = p.direccion;
    }

    function cargarMetodos() {
        if (metodosListos || !metodo) return Promise.resolve();
        return fetch('api.php?action=menu', { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var lista = (data && data.metodos) || [];
                metodo.textContent = '';
                lista.forEach(function (m) {
                    if (!m || m.activo === '0' || m.activo === 0) return;
                    var op = document.createElement('option');
                    op.value = m.nombre;
                    op.textContent = m.nombre;
                    metodo.appendChild(op);
                });
                metodosListos = metodo.options.length > 0;
                if (!metodosListos) aviso('No hay métodos de pago disponibles en este momento.');
            })
            .catch(function () { aviso('No se pudieron cargar los métodos de pago.'); });
    }

    function abrir() {
        if (typeof cart === 'undefined' || !cart.length) {
            if (window.showToast) window.showToast('Elige un producto para continuar.');
            var menu = document.getElementById('menu');
            if (menu) menu.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }
        pintarItems();
        rellenarPerfil();
        pintarTipo();
        aviso('');
        if (!idem) idem = nuevaIdem();
        modal.classList.add('active');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        cargarMetodos();
        var primero = form.querySelector('input, select, button');
        if (primero) primero.focus();
    }

    function cerrar() {
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = document.querySelector('.modal.active') ? 'hidden' : '';
    }

    form.addEventListener('change', function (e) {
        if (e.target && e.target.name === 'tipo') pintarTipo();
    });
    var cerrarBtn = document.getElementById('checkoutCerrar');
    if (cerrarBtn) cerrarBtn.addEventListener('click', cerrar);
    modal.addEventListener('click', function (e) { if (e.target === modal) cerrar(); });
    var asistente = document.getElementById('checkoutAsistente');
    if (asistente) asistente.addEventListener('click', function () {
        cerrar();
        if (window.mokkaAbrirAsistente) window.mokkaAbrirAsistente({ useCart: true });
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!window.MokkaApi || typeof cart === 'undefined' || !cart.length) return;
        aviso('');
        enviar.disabled = true;
        var cuerpo = {
            origen: 'web',
            idem: idem,
            tipo: tipoActual(),
            nombre: form.nombre.value,
            cedula: form.cedula.value,
            telefono: form.telefono.value,
            direccion: tipoActual() === 'Delivery' ? form.direccion.value : '',
            metodo_pago: metodo ? metodo.value : '',
            items: cart.map(function (i) {
                return { id: i.id, qty: i.qty, nota: i.nota || '', opciones: i.opciones || [] };
            })
        };
        window.MokkaApi.post('crear_pedido', cuerpo).then(function (data) {
            enviar.disabled = false;
            if (!data || !data.ok) {
                idem = '';
                aviso((data && data.error) || 'No se pudo registrar el pedido.');
                return;
            }
            idem = '';
            if (window.vaciarCarrito) window.vaciarCarrito();
            cerrar();
            if (data.pago && window.MokkaPago) window.MokkaPago.open(data);
            else if (window.showToast) window.showToast('Pedido registrado.');
        }).catch(function () {
            enviar.disabled = false;
            aviso('No hay conexión. Inténtalo de nuevo.');
        });
    });

    window.mokkaAbrirCheckout = abrir;
    window.mokkaIrAPedir = function () {
        if (typeof cart !== 'undefined' && cart.length) abrir();
        else {
            var menu = document.getElementById('menu');
            if (menu) menu.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };
})();
