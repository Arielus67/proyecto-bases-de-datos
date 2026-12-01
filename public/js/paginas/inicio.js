// Página comercial: selector de pago mensual / anual.
// El cambio de precios lo hace el CSS (:has); aquí solo se respalda a navegadores sin :has()
// y se anuncia el cambio a los lectores de pantalla.
document.addEventListener('DOMContentLoaded', function () {
    var seccion = document.querySelector('.planes');
    var anuncio = document.getElementById('anuncio-periodo');
    if (!seccion) {
        return;
    }

    seccion.querySelectorAll('input[name="periodo"]').forEach(function (opcion) {
        opcion.addEventListener('change', function () {
            var anual = opcion.value === 'anual' && opcion.checked;
            seccion.classList.toggle('planes--anual', anual);
            if (anuncio) {
                anuncio.textContent = anual
                    ? 'Mostrando precios con pago anual, con dos meses gratis.'
                    : 'Mostrando precios con pago mensual.';
            }
        });
    });

    // Si el navegador recuerda la opción anual al volver atrás, se respeta
    var marcada = seccion.querySelector('input[name="periodo"]:checked');
    seccion.classList.toggle('planes--anual', !!marcada && marcada.value === 'anual');
});
