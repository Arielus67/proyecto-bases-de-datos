/*
 * Conserva la posición del menú lateral entre páginas. Se carga sin defer, justo después
 * del <nav>, para restaurarla antes del primer pintado (sin salto visible).
 */
(function () {
    var nav = document.querySelector('#menu-lateral .lateral__nav');
    if (!nav) return;
    var clave = 'menu-lateral-posicion';
    var guardada = null;
    try { guardada = sessionStorage.getItem(clave); } catch (e) {}
    var listo = false;

    function aplicar() {
        if (guardada !== null) nav.scrollTop = parseInt(guardada, 10) || 0;

        // Si el enlace de la página actual quedó fuera de la vista (p. ej. al entrar por una URL), se centra
        var activo = nav.querySelector('.lateral__enlace--activo');
        if (activo) {
            var a = activo.getBoundingClientRect(), n = nav.getBoundingClientRect();
            if (a.top < n.top || a.bottom > n.bottom) nav.scrollTop += a.top - n.top - (n.height - a.height) / 2;
        }
    }

    function guardar() { if (listo) { try { sessionStorage.setItem(clave, String(nav.scrollTop)); } catch (e) {} } }

    aplicar();
    // Las fuentes cambian el alto de los enlaces: se vuelve a aplicar cuando terminan de cargar
    var fin = function () { aplicar(); listo = true; };
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(fin); else window.addEventListener('load', fin);
    setTimeout(function () { listo = true; }, 1500);

    nav.addEventListener('scroll', guardar, { passive: true });
    nav.addEventListener('click', guardar);
    window.addEventListener('pagehide', guardar);
})();
