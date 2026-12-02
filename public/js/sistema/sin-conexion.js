/*
 * Trabajo sin internet (mesero, cocina y caja).
 *
 * Cuando un envío no llega al servidor por falta de red, se guarda en este dispositivo (IndexedDB)
 * y se manda solo, en el mismo orden, cuando vuelve la conexión. Cada operación lleva una clave
 * única (X-Idempotencia): si el servidor ya la había recibido y la respuesta se perdió, devuelve
 * la misma respuesta y no la registra dos veces.
 *
 * - Cada operación queda a nombre de quien la hizo: solo se envía con la sesión de esa persona.
 * - Al sincronizar se pide un token CSRF vigente (/sesion/token); si la sesión venció, se avisa
 *   que hay que volver a entrar y nada se pierde.
 * - Lo que el servidor rechaza (por ejemplo, un pedido que ya no se puede cobrar) queda «con error»
 *   en el panel para revisarlo, reintentarlo o descartarlo.
 *
 * Uso: SinConexion.enviar({ url, metodo, cuerpo, tipo, descripcion, datos, encolable })
 *   → { estado: 'enviado', respuesta, resultado } o { estado: 'encolado', entrada }
 * Eventos en document: sin-conexion:cambio, sin-conexion:enviado, sin-conexion:fallido.
 */
(function () {
    'use strict';

    var raiz = document.getElementById('sin-conexion');
    if (!raiz || !window.fetch) return;

    var USUARIO = String(raiz.dataset.usuario || '');
    var URL_TOKEN = raiz.dataset.token;
    var BD = 'restaurante-sin-conexion';
    var ALMACEN = 'cola';
    var csrf = raiz.dataset.csrf || '';
    var sincronizando = false;
    var necesitaSesion = false;
    var baseDatos = null;

    // ------------------------------------------------------------------ almacenamiento (IndexedDB)

    function pedir(solicitud) {
        return new Promise(function (ok, mal) {
            solicitud.onsuccess = function () { ok(solicitud.result); };
            solicitud.onerror = function () { mal(solicitud.error); };
        });
    }

    function abrir() {
        if (baseDatos) return baseDatos;
        if (!window.indexedDB) return Promise.reject(new Error('Este navegador no permite guardar datos sin conexión.'));

        var solicitud = indexedDB.open(BD, 1);
        solicitud.onupgradeneeded = function () {
            var db = solicitud.result;
            if (!db.objectStoreNames.contains(ALMACEN)) {
                db.createObjectStore(ALMACEN, { keyPath: 'id' }).createIndex('usuario', 'usuario');
            }
        };
        baseDatos = pedir(solicitud).catch(function (error) { baseDatos = null; throw error; });
        return baseDatos;
    }

    function almacen(modo) {
        return abrir().then(function (db) { return db.transaction(ALMACEN, modo).objectStore(ALMACEN); });
    }

    function guardar(entrada) {
        return almacen('readwrite').then(function (s) { return pedir(s.put(entrada)); });
    }

    function borrar(id) {
        return almacen('readwrite').then(function (s) { return pedir(s.delete(id)); });
    }

    function deEsteUsuario() {
        return almacen('readonly')
            .then(function (s) { return pedir(s.index('usuario').getAll(USUARIO)); })
            .then(function (lista) { return lista.sort(function (a, b) { return a.creado - b.creado; }); })
            .catch(function () { return []; });
    }

    // ------------------------------------------------------------------ utilidades

    function nuevaClave() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        return 'op-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12) + Math.random().toString(36).slice(2, 12);
    }

    function avisar(nombre, detalle) {
        document.dispatchEvent(new CustomEvent('sin-conexion:' + nombre, { detail: detalle }));
    }

    function hora(ms) {
        return new Date(ms).toLocaleTimeString('es-CR', { hour: '2-digit', minute: '2-digit', hour12: false });
    }

    function errorDeRed(error) {
        return error && (error.name === 'TypeError' || error.name === 'AbortError');
    }

    function peticion(entrada, token, extra) {
        var controlador = new AbortController();
        var corte = setTimeout(function () { controlador.abort(); }, 15000);
        var cabeceras = Object.assign({
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': token,
            'X-Idempotencia': entrada.id
        }, extra || {});

        return fetch(entrada.url, {
            method: entrada.metodo,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: cabeceras,
            body: entrada.cuerpo === null || entrada.cuerpo === undefined ? undefined : JSON.stringify(entrada.cuerpo),
            signal: controlador.signal
        }).then(function (respuesta) {
            clearTimeout(corte);
            return respuesta.json().catch(function () { return {}; }).then(function (resultado) {
                return { respuesta: respuesta, resultado: resultado };
            });
        }, function (error) {
            clearTimeout(corte);
            throw error;
        });
    }

    /** Token CSRF vigente de la sesión actual; null si hay que volver a iniciar sesión. */
    function tokenVigente() {
        return fetch(URL_TOKEN, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            if (r.status === 401 || r.status === 419 || r.redirected || !r.ok) return null;
            return r.json().then(function (d) {
                if (String(d.usuario) !== USUARIO) return null;
                csrf = d.csrf;
                return d.csrf;
            });
        });
    }

    // ------------------------------------------------------------------ envío

    function encolar(entrada) {
        return guardar(entrada).then(function () {
            actualizar();
            return { estado: 'encolado', entrada: entrada };
        });
    }

    function enviar(op) {
        var entrada = {
            id: nuevaClave(),
            usuario: USUARIO,
            url: new URL(op.url, location.href).href,
            metodo: (op.metodo || 'POST').toUpperCase(),
            cuerpo: op.cuerpo === undefined ? null : op.cuerpo,
            tipo: op.tipo || 'general',
            descripcion: op.descripcion || 'Operación',
            datos: op.datos || {},
            creado: Date.now(),
            intentos: 0,
            estado: 'pendiente',
            error: null
        };
        var encolable = op.encolable !== false;

        if (!navigator.onLine) {
            if (!encolable) return Promise.reject(Object.assign(new Error('Sin conexión.'), { sinConexion: true }));
            return encolar(entrada);
        }

        var intentar = function (token, segundaVez) {
            return peticion(entrada, token).then(function (r) {
                // Página abierta desde la copia guardada: su token pudo vencer; se pide uno nuevo una vez
                if (r.respuesta.status === 419 && !segundaVez) {
                    return tokenVigente().then(function (nuevo) { return nuevo ? intentar(nuevo, true) : r; });
                }
                return r;
            });
        };

        return intentar(csrf, false).then(function (r) {
            return { estado: 'enviado', respuesta: r.respuesta, resultado: r.resultado, entrada: entrada };
        }, function (error) {
            if (!errorDeRed(error)) throw error;
            if (!encolable) throw Object.assign(new Error('Sin conexión.'), { sinConexion: true });
            return encolar(entrada);
        });
    }

    /**
     * Conflictos que se resuelven solos al sincronizar. Devuelve 'listo' (se da por hecho),
     * 'reintentar' (la entrada cambió y se vuelve a mandar) o null (queda con error).
     */
    function resolver(entrada, estado, resultado) {
        // La mesa ya tenía un pedido abierto (lo abrió otro mesero o una comanda anterior sin conexión):
        // los productos se agregan a ese pedido como una ronda nueva
        if (entrada.tipo === 'comanda' && estado === 409 && resultado.id_pedido_abierto && entrada.datos.urlAgregar && !entrada.datos.convertida) {
            entrada.url = new URL(entrada.datos.urlAgregar.replace('__ID__', resultado.id_pedido_abierto), location.href).href;
            entrada.cuerpo = { detalles: (entrada.cuerpo.detalles || []).map(function (d) {
                return { id_producto: d.id_producto, cantidad: d.cantidad, notas: d.notas || '' };
            }) };
            entrada.id = entrada.id + '-ronda-' + resultado.id_pedido_abierto;
            entrada.datos.convertida = true;
            entrada.descripcion += ' (agregada al pedido #' + resultado.id_pedido_abierto + ')';
            return 'reintentar';
        }

        // Cocina o entrega: el pedido ya avanzó a ese estado (o más allá) desde otro dispositivo
        if ((entrada.tipo === 'cocina' || entrada.tipo === 'entrega') && estado === 409) {
            return 'listo';
        }

        return null;
    }

    function sincronizar() {
        if (sincronizando || !navigator.onLine) return Promise.resolve();
        sincronizando = true;

        var trabajo = function () {
            return deEsteUsuario().then(function (lista) {
                var pendientes = lista.filter(function (e) { return e.estado === 'pendiente'; });
                if (!pendientes.length) return;

                actualizar('enviando');

                return tokenVigente().then(function (token) {
                    if (!token) { necesitaSesion = true; return; }
                    necesitaSesion = false;

                    var i = 0;
                    var siguiente = function () {
                        if (i >= pendientes.length) return Promise.resolve();
                        var entrada = pendientes[i];
                        var idOriginal = entrada.id;

                        return peticion(entrada, token, { 'X-Sin-Conexion': String(entrada.creado) }).then(function (r) {
                            var estado = r.respuesta.status;

                            if (estado === 401 || estado === 419) { necesitaSesion = true; return; }
                            if (estado >= 500 || estado === 429) {
                                entrada.intentos++;
                                return guardar(entrada); // se reintenta en la próxima vuelta
                            }

                            if (r.respuesta.ok && r.resultado.success !== false) {
                                return borrar(idOriginal).then(function () {
                                    avisar('enviado', { entrada: entrada, resultado: r.resultado });
                                    i++;
                                    return siguiente();
                                });
                            }

                            var decision = resolver(entrada, estado, r.resultado);
                            if (decision === 'reintentar') {
                                return borrar(idOriginal).then(function () { return guardar(entrada); }).then(siguiente);
                            }
                            if (decision === 'listo') {
                                return borrar(idOriginal).then(function () {
                                    avisar('enviado', { entrada: entrada, resultado: r.resultado, yaHecho: true });
                                    i++;
                                    return siguiente();
                                });
                            }

                            entrada.estado = 'error';
                            entrada.intentos++;
                            entrada.error = r.resultado.error || r.resultado.message || ('El servidor respondió ' + estado + '.');
                            return guardar(entrada).then(function () {
                                avisar('fallido', { entrada: entrada, resultado: r.resultado });
                                i++;
                                return siguiente();
                            });
                        }, function () {
                            // Se volvió a caer la red: se sigue en la próxima vuelta, en el mismo orden
                        });
                    };

                    return siguiente();
                });
            });
        };

        var hecho = navigator.locks
            ? navigator.locks.request('restaurante-cola-sin-conexion', { ifAvailable: true }, function (bloqueo) { return bloqueo ? trabajo() : null; })
            : trabajo();

        return Promise.resolve(hecho).catch(function () {}).then(function () {
            sincronizando = false;
            actualizar();
        });
    }

    // ------------------------------------------------------------------ indicador y panel

    var boton = document.createElement('button');
    boton.type = 'button';
    boton.className = 'sin-conexion__boton';
    boton.hidden = true;
    boton.setAttribute('aria-haspopup', 'dialog');
    var icono = document.createElement('i');
    icono.setAttribute('aria-hidden', 'true');
    var texto = document.createElement('span');
    boton.append(icono, texto);

    var panel = document.createElement('div');
    panel.className = 'sin-conexion__panel';
    panel.hidden = true;
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-label', 'Operaciones guardadas sin conexión');

    raiz.append(boton, panel);
    raiz.hidden = false;

    var ultimaLista = [];

    function actualizar(modo) {
        return deEsteUsuario().then(function (lista) {
            ultimaLista = lista;
            var pendientes = lista.filter(function (e) { return e.estado === 'pendiente'; }).length;
            var errores = lista.length - pendientes;
            var enLinea = navigator.onLine;
            var clase = 'sin-conexion__boton';
            var mensaje = '';
            var simbolo = 'ti ti-cloud-check';

            if (!enLinea) {
                clase += ' sin-conexion__boton--fuera';
                simbolo = 'ti ti-wifi-off';
                mensaje = 'Sin conexión' + (pendientes ? ' · ' + pendientes + (pendientes === 1 ? ' por enviar' : ' por enviar') : '');
            } else if (necesitaSesion && lista.length) {
                clase += ' sin-conexion__boton--error';
                simbolo = 'ti ti-lock';
                mensaje = 'Inicie sesión de nuevo para enviar ' + lista.length;
            } else if (errores) {
                clase += ' sin-conexion__boton--error';
                simbolo = 'ti ti-alert-triangle';
                mensaje = errores + (errores === 1 ? ' operación con error' : ' operaciones con error') + ' · Revisar';
            } else if (pendientes) {
                clase += ' sin-conexion__boton--enviando';
                simbolo = 'ti ti-cloud-upload';
                mensaje = (modo === 'enviando' || sincronizando ? 'Enviando ' : 'Por enviar: ') + pendientes;
            }

            boton.className = clase;
            icono.className = simbolo;
            texto.textContent = mensaje;
            boton.hidden = mensaje === '';
            if (boton.hidden) panel.hidden = true;
            if (!panel.hidden) pintarPanel();

            avisar('cambio', { pendientes: lista, enLinea: enLinea });
            return lista;
        });
    }

    function pintarPanel() {
        panel.replaceChildren();

        var titulo = document.createElement('h2');
        titulo.textContent = 'Guardado en este dispositivo';
        var explicacion = document.createElement('p');
        explicacion.className = 'sin-conexion__ayuda';
        explicacion.textContent = navigator.onLine
            ? 'Se envía solo, en el orden en que se hizo.'
            : 'No hay internet. Siga trabajando: todo se enviará solo cuando vuelva la conexión. No cierre la sesión.';
        panel.append(titulo, explicacion);

        if (!ultimaLista.length) {
            var vacio = document.createElement('p');
            vacio.textContent = 'No hay nada pendiente.';
            panel.append(vacio);
        }

        var lista = document.createElement('ul');
        lista.className = 'sin-conexion__lista';
        ultimaLista.forEach(function (e) {
            var item = document.createElement('li');
            item.className = 'sin-conexion__item' + (e.estado === 'error' ? ' sin-conexion__item--error' : '');

            var cabeza = document.createElement('div');
            var nombre = document.createElement('strong');
            nombre.textContent = e.descripcion;
            var cuando = document.createElement('span');
            cuando.className = 'sin-conexion__hora';
            cuando.textContent = hora(e.creado);
            cabeza.append(nombre, cuando);
            item.append(cabeza);

            if (e.estado === 'error') {
                var error = document.createElement('p');
                error.className = 'sin-conexion__error';
                error.textContent = e.error;
                var acciones = document.createElement('div');
                acciones.className = 'sin-conexion__acciones';
                var reintentar = document.createElement('button');
                reintentar.type = 'button';
                reintentar.textContent = 'Reintentar';
                reintentar.addEventListener('click', function () {
                    e.estado = 'pendiente';
                    e.error = null;
                    guardar(e).then(sincronizar);
                });
                var descartar = document.createElement('button');
                descartar.type = 'button';
                descartar.className = 'sin-conexion__descartar';
                descartar.textContent = 'Descartar';
                descartar.addEventListener('click', function () {
                    Restaurante.confirmar('«' + e.descripcion + '» no se registrará en el sistema. ¿Descartarla?', { titulo: 'Descartar operación', aceptar: 'Descartar' })
                        .then(function (si) { if (si) borrar(e.id).then(actualizar); });
                });
                acciones.append(reintentar, descartar);
                item.append(error, acciones);
            }

            lista.append(item);
        });
        panel.append(lista);
    }

    boton.addEventListener('click', function () {
        panel.hidden = !panel.hidden;
        boton.setAttribute('aria-expanded', String(!panel.hidden));
        if (!panel.hidden) pintarPanel();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !panel.hidden) { panel.hidden = true; boton.focus(); }
    });

    // ------------------------------------------------------------------ cierre de sesión

    // Las páginas guardadas para abrir sin internet se borran al salir. Lo pendiente se conserva a
    // nombre de quien lo hizo y se envía cuando esa persona vuelva a entrar en este dispositivo.
    document.addEventListener('submit', function (evento) {
        var formulario = evento.target;
        if (!formulario.action || !/\/logout$/.test(new URL(formulario.action, location.href).pathname)) return;
        if (formulario.dataset.salidaConfirmada) {
            if (navigator.serviceWorker && navigator.serviceWorker.controller) {
                navigator.serviceWorker.controller.postMessage({ tipo: 'limpiar-paginas' });
            }
            return;
        }

        evento.preventDefault();
        deEsteUsuario().then(function (lista) {
            var seguir = !lista.length ? Promise.resolve(true)
                : Restaurante.confirmar('Hay ' + lista.length + (lista.length === 1 ? ' operación' : ' operaciones') + ' sin enviar en este dispositivo. Se enviarán cuando vuelva a entrar con su cuenta aquí mismo. ¿Salir de todos modos?', { titulo: 'Operaciones sin enviar', aceptar: 'Salir' });
            return seguir.then(function (si) {
                if (!si) return;
                formulario.dataset.salidaConfirmada = '1';
                if (formulario.requestSubmit) formulario.requestSubmit(); else formulario.submit();
            });
        });
    }, true);

    // ------------------------------------------------------------------ arranque

    window.addEventListener('online', function () { actualizar(); sincronizar(); });
    window.addEventListener('offline', function () { actualizar(); });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) sincronizar(); });
    setInterval(sincronizar, 20000);
    setTimeout(function () { actualizar().then(sincronizar); }, 800);

    window.SinConexion = {
        enviar: enviar,
        sincronizar: sincronizar,
        pendientes: function (tipo) {
            return deEsteUsuario().then(function (lista) {
                return tipo ? lista.filter(function (e) { return e.tipo === tipo; }) : lista;
            });
        },
        enLinea: function () { return navigator.onLine; }
    };
})();
