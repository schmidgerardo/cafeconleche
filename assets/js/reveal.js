// Botón "ver" de la cédula (admin y CRM): pide el dato completo solo cuando se pulsa.
(function () {
    'use strict';
    document.addEventListener('click', async function (e) {
        var btn = e.target.closest ? e.target.closest('.ver-cedula') : null;
        if (!btn) return;
        var meta = document.querySelector('meta[name="csrf"]');
        var base = btn.getAttribute('data-base') || '';
        btn.disabled = true;
        try {
            var res = await fetch(base + 'ver_cedula.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta ? meta.content : '' },
                body: JSON.stringify({ id: Number(btn.getAttribute('data-id')) }),
                credentials: 'same-origin'
            });
            var data = await res.json();
            var span = btn.parentNode.querySelector('.cedula-mask[data-id="' + btn.getAttribute('data-id') + '"]');
            if (span) span.textContent = data.ok ? data.cedula : (data.error || 'No disponible');
            if (data.ok) btn.remove(); else btn.disabled = false;
        } catch (err) {
            btn.disabled = false;
        }
    });
})();
