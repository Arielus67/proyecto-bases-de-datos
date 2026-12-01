// Formulario de tarjeta de ONVO (SDK https://sdk.onvopay.com/sdk.js, dentro de un iframe de ONVO).
// Al terminar, lleva a /contratar/retorno: ahí el servidor consulta el cobro en ONVO y decide.
(function () {
    'use strict';

    var MENSAJES = {
        issuer_declined: 'Su banco rechazó el pago. Pruebe con otra tarjeta o pida a su banco que autorice compras en línea.',
        gateway_declined: 'El pago no se aprobó por seguridad. Pruebe con otra tarjeta.',
        onvo_declined: 'El pago no se aprobó por seguridad. Pruebe con otra tarjeta.',
        processor_error: 'El procesador de pagos tuvo un problema. Intente de nuevo en unos minutos; no se hizo ningún cobro.'
    };

    document.addEventListener('DOMContentLoaded', function () {
        var contenedor = document.getElementById('formulario-onvo');
        if (!contenedor) {
            return;
        }

        var aviso = document.getElementById('pago-aviso');
        var cargando = contenedor.querySelector('[data-cargando-onvo]');

        function avisar(texto) {
            aviso.textContent = texto;
            aviso.hidden = !texto;
        }

        if (!window.onvo || typeof window.onvo.pay !== 'function') {
            cargando.hidden = true;
            avisar('No se pudo cargar el formulario de pago. Revise su conexión y recargue la página.');
            return;
        }

        // El aviso de carga se quita cuando aparece el iframe de ONVO
        var observador = new MutationObserver(function () {
            if (contenedor.querySelector('iframe')) {
                cargando.hidden = true;
                observador.disconnect();
            }
        });
        observador.observe(contenedor, { childList: true, subtree: true });

        window.onvo.pay({
            publicKey: contenedor.getAttribute('data-llave'),
            paymentIntentId: contenedor.getAttribute('data-intento'),
            paymentType: 'one_time',
            locale: 'es',
            onSuccess: function () {
                avisar('');
                cargando.textContent = 'Pago enviado. Confirmando con ONVO…';
                cargando.hidden = false;
                window.location.href = contenedor.getAttribute('data-retorno');
            },
            onError: function (datos) {
                var razon = datos && datos.details && datos.details.card ? datos.details.card.reason : null;
                avisar(MENSAJES[razon] || (datos && datos.message) || 'No se pudo procesar el pago. Revise los datos de la tarjeta e intente de nuevo.');
            }
        }).render('#formulario-onvo');
    });
})();
