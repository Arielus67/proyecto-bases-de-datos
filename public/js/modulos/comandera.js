/*
 * Comandera: imprime sola cada comanda nueva en la impresora de la cocina o del bar.
 *
 * - Pregunta al servidor cada pocos segundos (JSON) qué comandas faltan por imprimir.
 * - Con impresora térmica directa (USB, Bluetooth o puerto serie) imprime sin diálogo; con la
 *   impresora del sistema usa window.print() (silencioso si el navegador corre con --kiosk-printing).
 * - Cuando la impresora confirma, avisa al servidor (la comanda queda impresa y el pedido pasa a
 *   «en preparación»). Si la impresora falla, deja de imprimir solo y lo dice en pantalla.
 * - Cada equipo elige qué estaciones imprime (cocina, bar...), guardado en este navegador.
 */
(function () {
    'use strict';

    const config = Restaurante.datos('datos-comandera') || {};
    const el = id => document.getElementById(id);
    const CLAVE_ESTACIONES = 'comandera-estaciones';
    const CLAVE_AUTOMATICA = 'comandera-automatica';
    const automatica = el('cmd-automatica');
    const casillas = Array.from(document.querySelectorAll('[data-estacion]'));

    if (window.ImpresoraTermica) ImpresoraTermica.perfil('comandera');

    let pendientes = [];
    let recientes = [];
    let imprimiendo = false;
    let error = null;
    const fallidas = new Set();

    // ------------------------------------------------------------------ Preferencias del equipo

    function leer(clave, porDefecto) {
        try { const v = localStorage.getItem(clave); return v === null ? porDefecto : JSON.parse(v); } catch (e) { return porDefecto; }
    }

    function guardar(clave, valor) {
        try { localStorage.setItem(clave, JSON.stringify(valor)); } catch (e) { /* modo privado */ }
    }

    const elegidas = leer(CLAVE_ESTACIONES, null);
    if (Array.isArray(elegidas)) casillas.forEach(c => { c.checked = elegidas.includes(Number(c.value)); });
    casillas.forEach(c => c.addEventListener('change', () => {
        guardar(CLAVE_ESTACIONES, casillas.filter(x => x.checked).map(x => Number(x.value)));
        dibujar();
        procesar();
    }));

    automatica.checked = leer(CLAVE_AUTOMATICA, true) !== false;
    automatica.addEventListener('change', () => {
        guardar(CLAVE_AUTOMATICA, automatica.checked);
        error = null;
        fallidas.clear();
        dibujar();
        procesar();
    });

    function estacionMia(comanda) {
        return casillas.length === 0 || casillas.some(c => c.checked && Number(c.value) === comanda.estacion);
    }

    // ------------------------------------------------------------------ Impresión

    function datosImpresion(comanda, reimpresion) {
        return {
            estacion: comanda.nombre_estacion,
            lugar: comanda.lugar,
            orden: comanda.orden,
            cliente: comanda.cliente,
            pedido: comanda.pedido,
            ronda: comanda.ronda,
            hora: comanda.hora,
            atiende: comanda.atiende,
            observaciones: comanda.observaciones,
            reimpresion: !!reimpresion,
            lineas: comanda.lineas,
        };
    }

    /** Papel para la impresora del sistema (window.print). */
    function papelSistema(datos) {
        const papel = el('cmd-papel');
        const p = (texto, clase) => {
            const n = document.createElement('p');
            if (clase) n.className = clase;
            n.textContent = texto;
            return n;
        };
        const nodos = [];
        if (datos.reimpresion) nodos.push(p('** REIMPRESIÓN **', 'cmd-papel__centro'));
        nodos.push(p(String(datos.estacion || '').toUpperCase(), 'cmd-papel__centro'));
        nodos.push(p(datos.lugar, 'cmd-papel__grande'));
        if (datos.orden) nodos.push(p('ORDEN #' + datos.orden, 'cmd-papel__grande'));
        if (datos.cliente) nodos.push(p(String(datos.cliente).toUpperCase(), 'cmd-papel__centro'));
        nodos.push(p('Pedido #' + datos.pedido + (datos.ronda > 1 ? ' · Ronda ' + datos.ronda : '') + ' · ' + datos.hora));
        if (datos.atiende) nodos.push(p('Atiende: ' + datos.atiende));
        const lista = document.createElement('ul');
        lista.className = 'cmd-papel__lineas';
        datos.lineas.forEach(l => {
            const li = document.createElement('li');
            li.append(p(l.cantidad + ' x ' + String(l.nombre).toUpperCase(), 'cmd-papel__linea'));
            if (l.nota) li.append(p('>> ' + l.nota, 'cmd-papel__nota'));
            lista.append(li);
        });
        nodos.push(lista);
        if (datos.observaciones) nodos.push(p('NOTA: ' + datos.observaciones, 'cmd-papel__nota'));
        papel.replaceChildren(...nodos);
        window.print();
    }

    async function imprimirUna(comanda, reimpresion) {
        const datos = datosImpresion(comanda, reimpresion);
        const directa = window.ImpresoraTermica ? await ImpresoraTermica.imprimirComanda(datos) : false;
        if (!directa) papelSistema(datos);

        const respuesta = await fetch(config.urlImpresa + '/' + comanda.id + '/impresa', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf },
        });
        if (!respuesta.ok) {
            const r = await respuesta.json().catch(() => ({}));
            throw new Error(r.error || 'El servidor no registró la impresión.');
        }
    }

    /** Imprime una por una las comandas nuevas de las estaciones de este equipo. */
    async function procesar() {
        if (imprimiendo || !config.activa || !automatica.checked || error) return;
        const cola = pendientes.filter(c => estacionMia(c) && !c.antigua && !fallidas.has(c.id));
        if (cola.length === 0) return;

        imprimiendo = true;
        dibujar();
        try {
            for (const comanda of cola) {
                try {
                    await imprimirUna(comanda, false);
                    pendientes = pendientes.filter(c => c.id !== comanda.id);
                    dibujar();
                } catch (e) {
                    fallidas.add(comanda.id);
                    error = 'No se pudo imprimir la comanda del pedido #' + comanda.pedido + ': ' + (e.message || 'la impresora no respondió') + '.';
                    Restaurante.notificar(error + ' Revise la impresora y toque «Imprimir».', 'error', 10000);
                    break;
                }
            }
        } finally {
            imprimiendo = false;
            dibujar();
            consultar();
        }
    }

    async function manual(id, reimpresion) {
        const comanda = (reimpresion ? recientes : pendientes).find(c => c.id === id);
        if (!comanda) return;
        try {
            await imprimirUna(comanda, reimpresion);
            error = null;
            fallidas.clear();
            Restaurante.notificar((reimpresion ? 'Reimpresa' : 'Impresa') + ' la comanda del pedido #' + comanda.pedido + '.', 'exito', 3500);
        } catch (e) {
            Restaurante.notificar('No se pudo imprimir: ' + (e.message || 'la impresora no respondió') + '.', 'error', 8000);
        }
        consultar();
    }

    // ------------------------------------------------------------------ Pantalla

    function crear(etiqueta, clase, texto) {
        const nodo = document.createElement(etiqueta);
        if (clase) nodo.className = clase;
        if (texto !== undefined) nodo.textContent = texto;
        return nodo;
    }

    function botonImprimir(comanda, reimprimir, compacto) {
        const boton = crear('button', 'cmd-boton' + (compacto ? ' cmd-boton--icono' : ''));
        boton.type = 'button';
        boton.dataset[reimprimir ? 'reimprimir' : 'imprimir'] = String(comanda.id);
        const icono = crear('i', 'ti ' + (reimprimir ? 'ti-repeat' : 'ti-printer'));
        icono.setAttribute('aria-hidden', 'true');
        boton.append(icono);
        const texto = reimprimir ? 'Reimprimir' : 'Imprimir';
        if (compacto) {
            boton.setAttribute('aria-label', texto + ' la comanda del pedido #' + comanda.pedido + ' (' + comanda.nombre_estacion + ')');
            boton.title = texto;
        } else {
            boton.append(document.createTextNode(texto));
        }
        return boton;
    }

    const lugarDe = c => c.lugar + (c.orden ? ' #' + c.orden : '');

    /** Comanda en cola: como la tira de papel que va a salir. */
    function tarjeta(comanda) {
        const li = crear('li', 'cmd-comanda' + (comanda.antigua ? ' cmd-comanda--antigua' : ''));

        const cabeza = crear('div', 'cmd-comanda__cabeza');
        const lugar = crear('strong', 'cmd-comanda__lugar', lugarDe(comanda));
        const hora = crear('span', 'cmd-comanda__hora num', comanda.hora);
        cabeza.append(lugar, hora);

        const meta = crear('p', 'cmd-comanda__meta', comanda.nombre_estacion + (comanda.ronda > 1 ? ' · ronda ' + comanda.ronda : '')
            + (comanda.cliente ? ' · ' + comanda.cliente : '') + (comanda.atiende ? ' · ' + comanda.atiende : ''));

        const lineas = crear('ul', 'cmd-comanda__lineas');
        comanda.lineas.forEach(l => {
            const item = crear('li');
            item.append(crear('span', 'cmd-comanda__cantidad num', String(l.cantidad)), crear('span', '', l.nombre));
            if (l.nota) item.append(crear('small', 'cmd-comanda__nota', l.nota));
            lineas.append(item);
        });

        li.append(cabeza, meta, lineas);
        if (comanda.observaciones) li.append(crear('p', 'cmd-comanda__nota cmd-comanda__nota--pedido', comanda.observaciones));
        if (comanda.antigua) li.append(crear('p', 'cmd-comanda__aviso', 'Lleva más de una hora en cola: no se imprime sola.'));
        li.append(botonImprimir(comanda, false, false));
        return li;
    }

    /** Comanda ya impresa: una fila de la tabla. */
    function fila(comanda) {
        const tr = crear('tr');
        const pedido = crear('td');
        pedido.append(crear('strong', '', lugarDe(comanda)), crear('span', 'cmd-tabla__secundario num', 'Pedido #' + comanda.pedido + (comanda.ronda > 1 ? ' · ronda ' + comanda.ronda : '')));
        const estacion = crear('td', '', comanda.nombre_estacion);
        const productos = crear('td', 'cmd-tabla__productos', comanda.lineas.map(l => l.cantidad + ' × ' + l.nombre).join(', '));
        const impresa = crear('td', 'num', comanda.impresa + (comanda.impresiones > 1 ? ' · ' + comanda.impresiones + ' veces' : ''));
        const acciones = crear('td', 'cmd-tabla__acciones');
        acciones.append(botonImprimir(comanda, true, true));
        tr.append(pedido, estacion, productos, impresa, acciones);
        return tr;
    }

    function dibujar() {
        const cola = pendientes.filter(estacionMia);
        el('cmd-cola').replaceChildren(...cola.map(tarjeta));
        el('cmd-cola-vacia').hidden = cola.length > 0;
        el('cmd-cola-total').textContent = String(cola.length);

        const impresas = recientes.filter(estacionMia);
        el('cmd-impresas').replaceChildren(...impresas.map(fila));
        el('cmd-impresas').closest('table').hidden = impresas.length === 0;
        el('cmd-impresas-vacia').hidden = impresas.length > 0;

        const estado = el('cmd-estado');
        let fase = 'lista';
        let titulo = 'Lista: las comandas nuevas se imprimen solas.';
        if (!config.activa) { fase = 'apagada'; titulo = 'Comandera apagada'; }
        else if (error) { fase = 'error'; titulo = error; }
        else if (!automatica.checked) { fase = 'pausa'; titulo = 'En pausa: imprima cada comanda con su botón.'; }
        else if (imprimiendo) { fase = 'imprimiendo'; titulo = 'Imprimiendo…'; }
        else if (!(window.ImpresoraTermica && ImpresoraTermica.configurada())) {
            titulo = 'Lista, con la impresora del sistema (abre el diálogo de impresión).';
        }
        estado.dataset.estado = fase;
        el('cmd-estado-titulo').textContent = titulo;
    }

    document.addEventListener('click', evento => {
        const imprimir = evento.target.closest('[data-imprimir]');
        const reimprimir = evento.target.closest('[data-reimprimir]');
        if (imprimir) manual(Number(imprimir.dataset.imprimir), false);
        if (reimprimir) manual(Number(reimprimir.dataset.reimprimir), true);
    });

    // ------------------------------------------------------------------ Consulta al servidor

    let temporizador = null;

    async function consultar() {
        clearTimeout(temporizador);
        try {
            const respuesta = await fetch(config.urlEstado, {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            });
            if (respuesta.status === 401 || respuesta.status === 419 || respuesta.redirected) {
                window.location.reload();
                return;
            }
            if (!respuesta.ok) throw new Error('HTTP ' + respuesta.status);
            const datos = await respuesta.json();
            config.activa = !!datos.activa;
            if (!imprimiendo) pendientes = datos.pendientes || [];
            recientes = datos.recientes || [];
            el('cmd-hora').textContent = datos.hora || '';
            dibujar();
            procesar();
        } catch (e) {
            el('cmd-estado').dataset.estado = 'error';
            el('cmd-estado-titulo').textContent = 'Sin conexión con el servidor. Se reintenta solo.';
        } finally {
            temporizador = setTimeout(consultar, config.intervalo || 5000);
        }
    }

    consultar();
})();
