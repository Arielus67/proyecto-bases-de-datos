/* =========================================================================
   Analítica de la página comercial (Google Analytics 4 o Google Tag Manager) con consentimiento.

   - Solo actúa si la página trae <meta name="analitica-ga4" content="G-... o GTM-...">, que el
     servidor pone cuando GOOGLE_ANALYTICS_ID está configurado.
   - Con G-… carga gtag.js; con GTM-… carga el contenedor gtm.js (las etiquetas se configuran en
     tagmanager.google.com). Este archivo reemplaza el fragmento en línea que da Google: la CSP
     del sitio no permite scripts en línea.
   - Nada de Google se carga hasta que la persona acepta en el aviso de cookies. La decisión se
     guarda en este navegador (localStorage) y se puede cambiar con «Preferencias de cookies».
   - Eventos medidos (sin datos personales):
       contacto_whatsapp          clic en un enlace a wa.me
       contacto_correo            clic en un enlace mailto:
       clic_demostracion          clic en «Pedir una demostración» (data-evento)
       clic_planes                clic en «Ver planes» (data-evento)
       clic_contratar             clic en un botón «Contratar» (data-abrir-pago)
       formulario_whatsapp        envío del formulario «¿Prefiere que le escribamos?»
       formulario_demostracion    envío del formulario de demostración
       solicitud_demostracion     la solicitud llegó (página de confirmación)
       inicio_pago                envío del formulario de contratación
   Cada evento lleva «ubicacion» (data-ubicacion o la sección donde ocurrió) y la ruta.
   ========================================================================= */
(function () {
    'use strict';

    var meta = document.querySelector('meta[name="analitica-ga4"]');
    var id = meta && meta.getAttribute('content');
    if (!id || !/^(G|GTM)-[A-Z0-9]{4,20}$/.test(id)) {
        return;
    }
    var gtm = id.indexOf('GTM-') === 0;

    var CLAVE = 'arqenta_analitica';
    var cargada = false;

    function decision() {
        try { return window.localStorage.getItem(CLAVE); } catch (e) { return null; }
    }

    function guardar(valor) {
        try { window.localStorage.setItem(CLAVE, valor); } catch (e) { /* modo privado: no se recuerda */ }
    }

    function cargar() {
        if (cargada) {
            return;
        }
        cargada = true;
        window.dataLayer = window.dataLayer || [];
        window.gtag = function () { window.dataLayer.push(arguments); };
        window.gtag('js', new Date());

        var script = document.createElement('script');
        script.async = true;
        if (gtm) {
            // Contenedor de Tag Manager: los eventos llegan a dataLayer y GTM decide a qué etiqueta enviarlos
            window.dataLayer.push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });
            script.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(id);
        } else {
            window.gtag('config', id);
            script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
        }
        document.head.appendChild(script);
    }

    function enviar(nombre, datos) {
        if (!cargada || typeof window.gtag !== 'function') {
            return;
        }
        var parametros = datos || {};
        parametros.pagina = window.location.pathname;
        if (gtm) {
            // En Tag Manager cada evento es un objeto en dataLayer; un activador «Evento personalizado» lo toma por su nombre
            parametros.event = nombre;
            window.dataLayer.push(parametros);
            return;
        }
        window.gtag('event', nombre, parametros);
    }

    function ubicacion(elemento) {
        var propia = elemento.closest('[data-ubicacion]');
        if (propia) {
            return propia.getAttribute('data-ubicacion');
        }
        var seccion = elemento.closest('section[id], header, footer, aside');
        return seccion ? (seccion.id || seccion.tagName.toLowerCase()) : 'pagina';
    }

    // ------------------------------------------------------------------ Aviso de cookies
    function iniciarAviso() {
        var aviso = document.querySelector('[data-consentimiento]');

        if (decision() === 'si') {
            cargar();
        } else if (decision() === null && aviso) {
            aviso.hidden = false;
        }

        if (aviso) {
            aviso.addEventListener('click', function (evento) {
                var boton = evento.target.closest('[data-consentimiento-respuesta]');
                if (!boton) {
                    return;
                }
                var respuesta = boton.getAttribute('data-consentimiento-respuesta') === 'si' ? 'si' : 'no';
                guardar(respuesta);
                aviso.hidden = true;
                if (respuesta === 'si') {
                    cargar();
                } else if (cargada) {
                    // Ya estaba cargada: se deja de medir al recargar la página
                    window.location.reload();
                }
            });
        }

        document.querySelectorAll('[data-preferencias-cookies]').forEach(function (boton) {
            boton.addEventListener('click', function () {
                if (aviso) {
                    aviso.hidden = false;
                    var primero = aviso.querySelector('button');
                    if (primero) {
                        primero.focus();
                    }
                }
            });
        });
    }

    // ------------------------------------------------------------------ Eventos
    function iniciarEventos() {
        document.addEventListener('click', function (evento) {
            var enlace = evento.target.closest('a, button');
            if (!enlace) {
                return;
            }
            var href = enlace.getAttribute('href') || '';
            var donde = ubicacion(enlace);

            if (href.indexOf('https://wa.me/') === 0) {
                enviar('contacto_whatsapp', { ubicacion: donde });
            } else if (href.indexOf('mailto:') === 0) {
                enviar('contacto_correo', { ubicacion: donde });
            } else if (enlace.hasAttribute('data-abrir-pago')) {
                enviar('clic_contratar', {
                    ubicacion: donde,
                    plan: enlace.getAttribute('data-plan') || '',
                    periodo: enlace.getAttribute('data-periodo') || ''
                });
            } else if (enlace.hasAttribute('data-evento')) {
                enviar(enlace.getAttribute('data-evento'), { ubicacion: donde });
            }
        }, true);

        document.addEventListener('submit', function (evento) {
            var formulario = evento.target;
            if (formulario.matches('[data-contacto-rapido]')) {
                enviar('formulario_whatsapp', { ubicacion: ubicacion(formulario) });
            } else if (formulario.matches('[data-formulario-demo]')) {
                enviar('formulario_demostracion', { ubicacion: 'demostracion' });
            } else if (formulario.matches('[data-pago]')) {
                var plan = formulario.querySelector('input[name="plan"]:checked');
                enviar('inicio_pago', { plan: plan ? plan.value : '' });
            }
        }, true);

        // Eventos que marca el servidor al mostrar una página (por ejemplo, solicitud enviada)
        document.querySelectorAll('[data-evento-al-cargar]').forEach(function (elemento) {
            enviar(elemento.getAttribute('data-evento-al-cargar'), { ubicacion: ubicacion(elemento) });
        });
    }

    function iniciar() {
        iniciarAviso();
        iniciarEventos();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
