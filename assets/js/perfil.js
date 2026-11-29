(function () {
    'use strict';

    var capa = document.getElementById('mokkaProfileLayer');
    var form = document.getElementById('mokkaProfileForm');
    var errorEl = document.getElementById('mokkaProfileError');
    var titulo = document.getElementById('mokkaProfileTitle');
    var lead = document.getElementById('mokkaProfileLead');
    var enviar = document.getElementById('mokkaProfileSubmit');
    var salir = document.getElementById('mokkaProfileLogout');
    var cambiar = document.getElementById('mokkaProfileSwitch');
    if (!capa || !form || !window.MokkaApi) return;

    var modo = 'registro';
    var perfil = null;

    function texto(id, valor) {
        var n = document.getElementById(id);
        if (n) n.textContent = valor;
    }

    function mostrarError(msg) {
        if (!errorEl) return;
        errorEl.hidden = !msg;
        errorEl.textContent = msg || '';
    }

    function pintar() {
        window.MOKKA_PERFIL = perfil;
        var nombre = perfil && perfil.nombre ? perfil.nombre : 'Crear perfil';
        var pista = perfil && perfil.telefono ? perfil.telefono : 'Para no repetir tus datos';
        var inicial = perfil && perfil.nombre ? perfil.nombre.trim().charAt(0).toUpperCase() : '+';
        texto('mokkaProfileName', nombre);
        texto('mokkaProfileHint', pista);
        texto('mokkaProfileAvatar', inicial);
        texto('mokkaProfileChipMark', inicial);
        var chip = document.getElementById('mokkaProfileChip');
        if (chip) chip.setAttribute('aria-label', perfil ? 'Perfil de ' + perfil.nombre : 'Crear perfil');
    }

    function campos(modoNombre) {
        modo = modoNombre;
        form.className = 'mokka-profile-form modo-' + modo;
        form.clave.required = modo !== 'guardar';
        form.nombre.required = modo !== 'entrar';
        form.cedula.required = modo !== 'entrar';
        if (titulo) {
            titulo.textContent = modo === 'entrar' ? 'Entrar' : (modo === 'guardar' ? 'Tu perfil' : 'Crear perfil');
        }
        if (lead) {
            lead.textContent = modo === 'entrar'
                ? 'Entra con el teléfono y la clave de tu perfil.'
                : 'Regístrate una vez. En el próximo pedido el asistente usa tu nombre, cédula y teléfono.';
        }
        if (enviar) enviar.textContent = modo === 'entrar' ? 'Entrar' : (modo === 'guardar' ? 'Guardar' : 'Crear perfil');
        form.clave.placeholder = modo === 'guardar' ? 'Déjala vacía para no cambiarla' : 'Mínimo 6 caracteres';
        if (salir) salir.hidden = modo !== 'guardar';
        if (cambiar) {
            cambiar.hidden = modo === 'guardar';
            cambiar.textContent = modo === 'entrar' ? 'Crear perfil' : 'Ya tengo perfil';
        }
        mostrarError('');
    }

    function abrir(modoNombre) {
        if (perfil && !modoNombre) modoNombre = 'guardar';
        campos(modoNombre || (perfil ? 'guardar' : 'registro'));
        if (perfil) {
            form.nombre.value = perfil.nombre || '';
            form.cedula.value = perfil.cedula || '';
            form.telefono.value = perfil.telefono || '';
            form.direccion.value = perfil.direccion || '';
        }
        form.clave.value = '';
        capa.hidden = false;
        var foco = modo === 'entrar' ? form.telefono : form.nombre;
        if (foco) foco.focus();
    }

    function cerrar() {
        capa.hidden = true;
        mostrarError('');
    }

    var abrirBtn = document.getElementById('mokkaProfileOpen');
    if (abrirBtn) abrirBtn.addEventListener('click', function () { abrir(); });
    var chip = document.getElementById('mokkaProfileChip');
    if (chip) chip.addEventListener('click', function () { abrir(); });
    document.getElementById('mokkaProfileClose').addEventListener('click', cerrar);
    capa.addEventListener('click', function (e) { if (e.target === capa) cerrar(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !capa.hidden) cerrar(); });
    if (cambiar) {
        cambiar.addEventListener('click', function () {
            abrir(modo === 'entrar' ? 'registro' : 'entrar');
        });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        mostrarError('');
        var cuerpo = {
            nombre: form.nombre.value,
            cedula: form.cedula.value,
            telefono: form.telefono.value,
            direccion: form.direccion.value,
            clave: form.clave.value
        };
        var accion = modo === 'entrar' ? 'perfil_entrar' : (modo === 'guardar' ? 'perfil_guardar' : 'perfil_registro');
        enviar.disabled = true;
        window.MokkaApi.post(accion, cuerpo).then(function (data) {
            if (!data || !data.ok) {
                mostrarError((data && data.error) || 'No se pudo guardar el perfil.');
                return;
            }
            perfil = data.perfil || null;
            pintar();
            cerrar();
        }).catch(function (err) {
            mostrarError(err && err.message ? err.message : 'No hubo conexión con el servidor.');
        }).then(function () { enviar.disabled = false; });
    });

    if (salir) {
        salir.addEventListener('click', function () {
            salir.disabled = true;
            window.MokkaApi.post('perfil_salir', {}).then(function () {
                perfil = null;
                form.reset();
                pintar();
                cerrar();
            }).catch(function (err) {
                mostrarError(err && err.message ? err.message : 'No se pudo cerrar la sesión.');
            }).then(function () { salir.disabled = false; });
        });
    }

    pintar();
    window.MokkaApi.post('perfil_actual', {}).then(function (data) {
        if (data && data.ok) {
            perfil = data.perfil || null;
            pintar();
        }
    }).catch(function () {});
})();
