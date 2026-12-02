// Consola de la plataforma: copiar enlaces, mostrar los datos del puesto según el rol elegido,
// confirmar acciones delicadas y evitar el doble envío de los formularios lentos.
(function () {
    'use strict';

    // Copiar el enlace generado
    document.querySelectorAll('[data-copiar]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            var campo = document.getElementById(boton.getAttribute('data-copiar'));
            var texto = boton.querySelector('span');
            if (!campo) return;
            campo.select();
            var listo = function () {
                if (texto) {
                    texto.textContent = 'Copiado';
                    setTimeout(function () { texto.textContent = 'Copiar'; }, 2000);
                }
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(campo.value).then(listo, function () { document.execCommand('copy'); listo(); });
            } else {
                document.execCommand('copy');
                listo();
            }
        });
    });

    // Campos del puesto (zona, estación, código de caja) según el rol
    document.querySelectorAll('[data-rol-selector]').forEach(function (selector) {
        var formulario = selector.closest('form');
        var actualizar = function () {
            var opcion = selector.options[selector.selectedIndex];
            var puesto = opcion ? opcion.getAttribute('data-puesto') || '' : '';
            formulario.querySelectorAll('[data-puesto-campo]').forEach(function (campo) {
                var visible = campo.getAttribute('data-puesto-campo') === puesto;
                campo.hidden = !visible;
                campo.querySelectorAll('input, select').forEach(function (control) { control.disabled = !visible; });
            });
        };
        selector.addEventListener('change', actualizar);
        actualizar();
    });

    // Confirmación propia antes de enviar (suspender, desactivar...), sin diálogos nativos del navegador
    var dialogo = document.getElementById('dialogo-confirmar');
    var pendiente = null;
    document.querySelectorAll('form[data-confirmar]').forEach(function (formulario) {
        formulario.addEventListener('submit', function (evento) {
            if (formulario.dataset.confirmado === '1' || !dialogo || typeof dialogo.showModal !== 'function') return;
            evento.preventDefault();
            pendiente = formulario;
            dialogo.querySelector('[data-dialogo-mensaje]').textContent = formulario.getAttribute('data-confirmar');
            dialogo.showModal();
        });
    });
    if (dialogo) {
        dialogo.addEventListener('close', function () {
            if (dialogo.returnValue === 'aceptar' && pendiente) {
                pendiente.dataset.confirmado = '1';
                pendiente.submit();
            }
            pendiente = null;
            dialogo.returnValue = '';
        });
    }

    // Formularios lentos (crear la base de una empresa): un solo envío y aviso de espera
    document.querySelectorAll('form[data-envio-lento]').forEach(function (formulario) {
        formulario.addEventListener('submit', function () {
            var boton = formulario.querySelector('button[type="submit"]');
            if (!boton) return;
            setTimeout(function () {
                boton.disabled = true;
                var texto = boton.querySelector('span');
                if (texto) texto.textContent = formulario.getAttribute('data-envio-lento');
            }, 0);
        });
    });
})();
