// Páginas de error con espera (429, 503): cuenta regresiva, habilita «Intentar de nuevo» y,
// en mantenimiento, recarga sola al terminar.
document.addEventListener('DOMContentLoaded', function () {
    var aviso = document.querySelector('[data-cuenta-regresiva]');
    if (!aviso) {
        return;
    }

    var restantes = parseInt(aviso.getAttribute('data-cuenta-regresiva'), 10) || 0;
    var recargar = aviso.getAttribute('data-recargar') === '1';
    var numero = aviso.querySelector('[data-segundos]');
    var boton = document.querySelector('[data-reintentar]');

    function listo() {
        if (boton) {
            boton.removeAttribute('aria-disabled');
            boton.removeAttribute('tabindex');
        }
        // Solo se anuncia el final, no cada segundo de la cuenta
        aviso.setAttribute('role', 'status');
        aviso.querySelector('span').textContent = recargar ? 'Recargando…' : 'Ya puede intentarlo de nuevo.';
        if (recargar) {
            window.location.reload();
        }
    }

    if (restantes <= 0) {
        listo();
        return;
    }

    var intervalo = setInterval(function () {
        restantes -= 1;
        if (numero) {
            numero.textContent = restantes;
        }
        if (restantes <= 0) {
            clearInterval(intervalo);
            listo();
        }
    }, 1000);
});
