// Aplicación instalable: registra el service worker y ofrece instalar el sistema en este dispositivo.
(function () {
    'use strict';

    var local = location.hostname === 'localhost' || location.hostname === '127.0.0.1';
    if ('serviceWorker' in navigator && (location.protocol === 'https:' || local)) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () {
                // Sin service worker el sistema funciona igual; solo no se puede instalar
            });
        });
    }

    var instalada = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    var solicitud = null;

    function mostrar(selector, visible) {
        document.querySelectorAll(selector).forEach(function (el) { el.hidden = !visible; });
    }

    // Chrome, Edge y Android: botón propio que abre el diálogo de instalación del navegador
    window.addEventListener('beforeinstallprompt', function (evento) {
        evento.preventDefault();
        solicitud = evento;
        mostrar('[data-instalar-app]', true);
    });

    window.addEventListener('appinstalled', function () {
        solicitud = null;
        mostrar('[data-instalar-app]', false);
        mostrar('[data-instalar-ios]', false);
    });

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-instalar-app]').forEach(function (boton) {
            boton.addEventListener('click', function () {
                if (!solicitud) {
                    return;
                }
                solicitud.prompt();
                solicitud.userChoice.finally(function () {
                    solicitud = null;
                    mostrar('[data-instalar-app]', false);
                });
            });
        });

        // iPhone y iPad no tienen diálogo de instalación: se explica cómo hacerlo desde Safari
        var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        if (ios && !instalada) {
            mostrar('[data-instalar-ios]', true);
        }

        // Pantalla «Sin conexión»: el botón recarga la página que se intentó abrir, y se recarga sola al volver la red
        document.querySelectorAll('[data-recargar-pagina]').forEach(function (enlace) {
            enlace.addEventListener('click', function (evento) {
                evento.preventDefault();
                location.reload();
            });
        });
        if (document.querySelector('[data-recargar-pagina]')) {
            window.addEventListener('online', function () { location.reload(); });
        }
    });
})();
