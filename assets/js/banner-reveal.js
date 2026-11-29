(function () {
    'use strict';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var revealAt = Math.max(280, Math.round(window.innerHeight * 0.38));

    function side() {
        if (reduce) {
            document.body.classList.add('mokka-side-in');
            return;
        }
        document.body.classList.toggle('mokka-side-in', window.scrollY > revealAt);
    }

    var nodes = document.querySelectorAll('.mokka-reveal');
    if (reduce || !('IntersectionObserver' in window)) {
        for (var i = 0; i < nodes.length; i++) nodes[i].classList.add('is-in');
    } else {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-in');
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.16, rootMargin: '0px 0px -8% 0px' });
        for (var n = 0; n < nodes.length; n++) io.observe(nodes[n]);
    }

    side();
    window.addEventListener('scroll', side, { passive: true });

    var slides = document.querySelectorAll('.mokka-banner-slide');
    var dots = document.querySelectorAll('.mokka-banner-dot');
    var slideAt = 0;
    function showSlide(i) {
        if (!slides.length) return;
        slideAt = (i + slides.length) % slides.length;
        for (var s = 0; s < slides.length; s++) {
            if (slides[s].classList) slides[s].classList.toggle('is-on', s === slideAt);
            if (dots[s] && dots[s].classList) dots[s].classList.toggle('is-on', s === slideAt);
        }
    }
    for (var d = 0; d < dots.length; d++) {
        dots[d].addEventListener('click', function () {
            showSlide(parseInt(this.getAttribute('data-slide'), 10) || 0);
        });
    }
    if (slides.length > 1 && !reduce) {
        setInterval(function () { showSlide(slideAt + 1); }, 6500);
    }
    var bienvenida = document.querySelectorAll('.mokka-welcome-slide');
    var bienvenidaEn = 0;
    if (bienvenida.length > 1 && !reduce) {
        setInterval(function () {
            bienvenidaEn = (bienvenidaEn + 1) % bienvenida.length;
            for (var w = 0; w < bienvenida.length; w++) {
                bienvenida[w].classList.toggle('is-on', w === bienvenidaEn);
            }
        }, 6500);
    }

    var temas = document.querySelectorAll('.mokka-tema');
    function pintarTema(noche) {
        if (noche) document.documentElement.setAttribute('data-tema', 'noche');
        else document.documentElement.removeAttribute('data-tema');
        for (var t = 0; t < temas.length; t++) {
            temas[t].setAttribute('aria-pressed', noche ? 'true' : 'false');
            temas[t].setAttribute('aria-label', noche ? 'Activar modo claro' : 'Activar modo nocturno');
            var lab = temas[t].querySelector('.mokka-tema-label');
            if (lab) lab.textContent = noche ? 'Claro' : 'Nocturno';
        }
        try { localStorage.setItem('mokka_tema', noche ? 'noche' : 'claro'); } catch (e) {}
    }
    pintarTema(document.documentElement.getAttribute('data-tema') === 'noche');
    for (var b = 0; b < temas.length; b++) {
        temas[b].addEventListener('click', function () {
            pintarTema(document.documentElement.getAttribute('data-tema') !== 'noche');
        });
    }

    var flecha = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.5 6.5 9 12l5.5 5.5"/></svg>';
    var flechaDer = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9.5 6.5 15 12l-5.5 5.5"/></svg>';
    var filas = document.querySelectorAll('.promos-scroll, .products-grid');
    for (var f = 0; f < filas.length; f++) {
        (function (scroller) {
            if (!scroller.parentNode || (scroller.parentNode.classList && scroller.parentNode.classList.contains('shelf-row'))) return;
            var wrap = document.createElement('div');
            wrap.className = 'shelf-row';
            scroller.parentNode.insertBefore(wrap, scroller);
            wrap.appendChild(scroller);
            var prev = document.createElement('button');
            var next = document.createElement('button');
            prev.type = 'button';
            next.type = 'button';
            prev.className = 'shelf-arrow shelf-arrow-prev';
            next.className = 'shelf-arrow shelf-arrow-next';
            prev.setAttribute('aria-label', 'Ver los anteriores');
            next.setAttribute('aria-label', 'Ver los siguientes');
            prev.innerHTML = flecha;
            next.innerHTML = flechaDer;
            wrap.insertBefore(prev, scroller);
            wrap.appendChild(next);
            function mover(dir) {
                var paso = Math.max(180, Math.round(scroller.clientWidth * 0.92)) * dir;
                if (scroller.scrollBy) {
                    try { scroller.scrollBy({ left: paso, behavior: reduce ? 'auto' : 'smooth' }); return; } catch (err) {}
                }
                scroller.scrollLeft = scroller.scrollLeft + paso;
            }
            function sync() {
                var max = scroller.scrollWidth - scroller.clientWidth;
                var sobra = max > 8;
                prev.hidden = !sobra || scroller.scrollLeft <= 4;
                next.hidden = !sobra || scroller.scrollLeft >= max - 4;
            }
            prev.addEventListener('click', function () { mover(-1); });
            next.addEventListener('click', function () { mover(1); });
            scroller.addEventListener('scroll', sync, { passive: true });
            window.addEventListener('resize', sync);
            sync();
        })(filas[f]);
    }
})();
