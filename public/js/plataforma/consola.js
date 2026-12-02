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

    // Confirmación propia antes de enviar (suspender, desactivar...), sin diálogos nativos del navegador.
    // data-confirmar-titulo / -boton dan el título y el verbo; data-confirmar-seguro pinta el botón en verde;
    // data-confirmar-si-cambia="campo" solo pregunta si ese campo cambió (p. ej. el rol).
    var dialogo = document.getElementById('dialogo-confirmar');
    var pendiente = null;
    document.querySelectorAll('form[data-confirmar]').forEach(function (formulario) {
        formulario.addEventListener('submit', function (evento) {
            if (formulario.dataset.confirmado === '1' || !dialogo || typeof dialogo.showModal !== 'function') return;
            var vigilado = formulario.getAttribute('data-confirmar-si-cambia');
            if (vigilado) {
                var control = formulario.elements[vigilado];
                if (!control || control.value === control.getAttribute('data-valor-original')) return;
            }
            evento.preventDefault();
            pendiente = formulario;
            var boton = dialogo.querySelector('[data-dialogo-boton]');
            dialogo.querySelector('[data-dialogo-titulo]').textContent = formulario.getAttribute('data-confirmar-titulo') || 'Confirme la acción';
            dialogo.querySelector('[data-dialogo-mensaje]').textContent = formulario.getAttribute('data-confirmar');
            boton.textContent = formulario.getAttribute('data-confirmar-boton') || 'Sí, continuar';
            boton.className = 'boton ' + (formulario.hasAttribute('data-confirmar-seguro') ? 'boton--accion' : 'boton--peligro');
            dialogo.showModal();
        });
    });
    if (dialogo) {
        dialogo.addEventListener('close', function () {
            if (dialogo.returnValue === 'aceptar' && pendiente) {
                pendiente.dataset.confirmado = '1';
                if (typeof pendiente.requestSubmit === 'function') pendiente.requestSubmit(); else pendiente.submit();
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
    // Menú lateral en pantallas angostas
    var menu = document.querySelector('[data-menu]');
    var lateral = document.querySelector('[data-lateral]');
    if (menu && lateral) {
        var alternar = function (abrir) {
            lateral.classList.toggle('lateral--abierta', abrir);
            menu.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        };
        menu.addEventListener('click', function () { alternar(!lateral.classList.contains('lateral--abierta')); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') alternar(false); });
        document.addEventListener('click', function (e) {
            if (lateral.classList.contains('lateral--abierta') && !lateral.contains(e.target) && !menu.contains(e.target)) alternar(false);
        });
    }

    // Filtros: los selectores se aplican al elegir, y el formulario muestra que está cargando
    document.querySelectorAll('form[data-filtros]').forEach(function (formulario) {
        formulario.querySelectorAll('[data-auto-enviar]').forEach(function (control) {
            control.addEventListener('change', function () { formulario.requestSubmit ? formulario.requestSubmit() : formulario.submit(); });
        });
        formulario.addEventListener('submit', function () {
            formulario.setAttribute('aria-busy', 'true');
            // No enviar filtros vacíos: la dirección queda limpia y se puede compartir
            formulario.querySelectorAll('input, select').forEach(function (c) { if (c.name && c.value === '') c.disabled = true; });
        });
    });

    // «Sin vencimiento» desactiva la fecha
    document.querySelectorAll('[data-sin-vencimiento]').forEach(function (casilla) {
        var fecha = casilla.closest('form').querySelector('[data-sin-vencimiento-fecha]');
        if (!fecha) return;
        var actualizar = function () { fecha.disabled = casilla.checked; fecha.required = !casilla.checked; };
        casilla.addEventListener('change', actualizar);
        actualizar();
    });
})();
