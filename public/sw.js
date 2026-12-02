// Service worker del sistema (aplicación instalable).
// - Guarda solo archivos estáticos (estilos, scripts, fuentes, imágenes) y la pantalla «Sin conexión».
// - Las pantallas del sistema siempre se piden primero a la red. Las de trabajo (mesero, cocina y
//   caja, marcadas por el servidor con X-Guardar-Sin-Conexion) se guardan al abrirlas para poder
//   usarlas sin internet: lo que se haga se guarda en el dispositivo y se envía al volver la red
//   (js/sistema/sin-conexion.js). Las demás muestran «Sin conexión».
// - Las páginas guardadas se borran al cerrar sesión.
// - Nunca intercepta envíos de formularios (POST) ni otros sitios.
const VERSION = 'v3';
const ESTATICOS = 'estaticos-' + VERSION;
const PAGINAS = 'paginas-' + VERSION;
const SIN_CONEXION = '/sin-conexion';
const PRECARGA = [
    SIN_CONEXION,
    '/css/paginas/error.css',
    '/vendor/fuentes/fuentes.css',
    '/vendor/tabler-icons/tabler-icons.min.css',
    '/js/pwa.js',
    '/img/marca/emblema.svg',
    '/img/pwa/icono-192.png',
];
const CARPETAS_ESTATICAS = ['/css/', '/js/', '/vendor/', '/img/', '/src/assets/', '/build/'];

self.addEventListener('install', function (evento) {
    evento.waitUntil(
        caches.open(ESTATICOS)
            .then(function (cache) { return cache.addAll(PRECARGA); })
            .then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (evento) {
    evento.waitUntil(
        caches.keys()
            .then(function (claves) {
                return Promise.all(claves.filter(function (clave) { return clave !== ESTATICOS && clave !== PAGINAS; }).map(function (clave) { return caches.delete(clave); }));
            })
            .then(function () { return self.registration.navigationPreload ? self.registration.navigationPreload.enable() : null; })
            .then(function () { return self.clients.claim(); })
    );
});

self.addEventListener('fetch', function (evento) {
    var peticion = evento.request;
    if (peticion.method !== 'GET') {
        return;
    }

    var url = new URL(peticion.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (peticion.mode === 'navigate') {
        // Las páginas se guardan por ruta, sin parámetros
        var clavePagina = url.origin + url.pathname;
        evento.respondWith(
            Promise.resolve(evento.preloadResponse)
                .then(function (precargada) { return precargada || fetch(peticion); })
                .then(function (respuesta) {
                    if (respuesta.ok && !respuesta.redirected && respuesta.headers.get('X-Guardar-Sin-Conexion') === '1') {
                        var copia = respuesta.clone();
                        caches.open(PAGINAS).then(function (cache) { cache.put(clavePagina, copia); });
                    }
                    return respuesta;
                })
                .catch(function () {
                    return caches.open(PAGINAS)
                        .then(function (cache) { return cache.match(clavePagina); })
                        .then(function (guardada) { return guardada || caches.match(SIN_CONEXION, { ignoreSearch: true }); })
                        .then(function (respuesta) {
                            return respuesta || new Response('Sin conexión', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
                        });
                })
        );
        return;
    }

    var esEstatico = CARPETAS_ESTATICAS.some(function (carpeta) { return url.pathname.indexOf(carpeta) === 0; });
    if (!esEstatico) {
        return; // API, imágenes subidas y demás: siempre de la red
    }

    // Sin versión en la URL (?v=…): primero la red, para no mostrar un archivo viejo tras una
    // actualización; la copia guardada solo se usa sin conexión
    if (!url.searchParams.has('v')) {
        evento.respondWith(
            fetch(peticion).then(function (respuesta) {
                if (respuesta.ok && respuesta.type === 'basic') {
                    var copia = respuesta.clone();
                    caches.open(ESTATICOS).then(function (cache) { cache.put(peticion, copia); });
                }
                return respuesta;
            }).catch(function () {
                return caches.match(peticion).then(function (guardada) { return guardada || Response.error(); });
            })
        );
        return;
    }

    // Con versión: el archivo no cambia mientras la versión sea la misma; se sirve de la caché al instante
    evento.respondWith(
        caches.open(ESTATICOS).then(function (cache) {
            return cache.match(peticion).then(function (guardada) {
                var deRed = fetch(peticion).then(function (respuesta) {
                    if (respuesta.ok && respuesta.type === 'basic') {
                        cache.put(peticion, respuesta.clone());
                    }
                    return respuesta;
                });
                if (guardada) {
                    evento.waitUntil(deRed.catch(function () {}));
                    return guardada;
                }
                // Sin red y sin esta versión exacta (?v=…): se usa la versión guardada del mismo archivo
                return deRed.catch(function () {
                    return cache.match(peticion, { ignoreSearch: true }).then(function (otra) {
                        return otra || Response.error();
                    });
                });
            });
        })
    );
});

// Al cerrar sesión se borran las pantallas guardadas (tienen datos del restaurante y del empleado)
self.addEventListener('message', function (evento) {
    if (evento.data && evento.data.tipo === 'limpiar-paginas') {
        evento.waitUntil(caches.delete(PAGINAS));
    }
});
