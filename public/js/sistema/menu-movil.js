// Menú lateral como cajón en pantallas pequeñas (< 768 px): abrir, cerrar con Escape,
// con el velo o al elegir un enlace, y devolver el foco al botón que lo abrió.
(function () {
    const boton = document.querySelector('[data-menu-movil]');
    const menu = document.getElementById('menu-lateral');
    const velo = document.querySelector('[data-cerrar-menu-movil]');

    if (!boton || !menu || !velo) {
        return;
    }

    const pantallaChica = window.matchMedia('(max-width: 767px)');

    function abrir() {
        menu.classList.add('lateral--movil-abierto');
        velo.hidden = false;
        document.body.classList.add('menu-movil-abierto');
        boton.setAttribute('aria-expanded', 'true');
        boton.setAttribute('aria-label', 'Cerrar menú');
        const activo = menu.querySelector('.lateral__enlace--activo') || menu.querySelector('a');
        if (activo) {
            activo.focus({ preventScroll: true });
        }
    }

    function cerrar(devolverFoco) {
        if (!menu.classList.contains('lateral--movil-abierto')) {
            return;
        }
        menu.classList.remove('lateral--movil-abierto');
        velo.hidden = true;
        document.body.classList.remove('menu-movil-abierto');
        boton.setAttribute('aria-expanded', 'false');
        boton.setAttribute('aria-label', 'Abrir menú');
        if (devolverFoco) {
            boton.focus();
        }
    }

    boton.addEventListener('click', function () {
        menu.classList.contains('lateral--movil-abierto') ? cerrar(true) : abrir();
    });

    velo.addEventListener('click', function () {
        cerrar(true);
    });

    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') {
            cerrar(true);
        }
    });

    menu.addEventListener('click', function (evento) {
        if (evento.target.closest('a') && pantallaChica.matches) {
            cerrar(false);
        }
    });

    pantallaChica.addEventListener('change', function (evento) {
        if (!evento.matches) {
            cerrar(false);
        }
    });
})();
