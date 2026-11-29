(function () {
    'use strict';
    const launch = document.getElementById('mokkaAiLauncher');
    const panel = document.getElementById('mokkaAiPanel');
    if (panel) {
        panel.setAttribute('hidden', 'hidden');
        panel.setAttribute('aria-hidden', 'true');
        panel.classList.remove('open');
    }
    function abrirUnificado(opts) {
        if (window.Chatbot && typeof window.Chatbot.open === 'function') {
            return window.Chatbot.open(opts || {});
        }
    }
    if (launch) {
        launch.addEventListener('click', function (e) {
            e.preventDefault();
            abrirUnificado({});
        });
    }
    window.mokkaAbrirAsistente = function (opts) {
        if (window.Chatbot && typeof window.Chatbot.open === 'function') {
            return window.Chatbot.open(opts || {});
        }
        const errs = window.__mokkaErrs || [];
        const d = errs.length ? errs.slice(0, 4).join('\n') : 'sin detalles (recarga con Ctrl+F5)';
        alert('El asistente no pudo cargarse en este momento.\n\nDetalle técnico:\n' + d);
    };
})();
