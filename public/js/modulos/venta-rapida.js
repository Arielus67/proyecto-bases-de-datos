/*
 * Venta rápida de mostrador: se tocan (o se buscan con el teclado) los productos vendidos,
 * se elige la forma de pago y se cobra en un paso. Funciona con pantalla táctil, mouse o solo teclado:
 *   /            buscar            Enter (en la búsqueda)  agrega el primer producto visible
 *   Ctrl+Enter   cobrar            Esc                     limpia la búsqueda
 */
(function () {
    'use strict';

    const config = Restaurante.datos('datos-venta-rapida') || {};
    const el = id => document.getElementById(id);
    const buscar = el('vr-buscar');
    const productos = Array.from(document.querySelectorAll('[data-producto]'));
    const chips = Array.from(document.querySelectorAll('.vr-chip'));
    const listaLineas = el('vr-lineas');
    const botonCobrar = el('vr-cobrar');
    const textoCobrar = el('vr-cobrar-texto');
    const recibido = el('vr-recibido');
    const abrirTicket = el('vr-abrir-ticket');
    const PREFERENCIA_TICKET = 'venta-rapida-abrir-ticket';

    /** @type {Map<string, {id: string, nombre: string, precio: number, cantidad: number, notas: string}>} */
    const lineas = new Map();
    let categoria = 'todas';
    let total = 0;
    let token = nuevoToken();
    let enviando = false;

    const r2 = n => Math.round((Number(n) + Number.EPSILON) * 100) / 100;
    const crc = n => '₡' + r2(n).toLocaleString('es-CR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const normalizar = t => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

    function nuevoToken() {
        if (window.crypto && crypto.randomUUID) return 'vr-' + crypto.randomUUID();
        return 'vr-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 12);
    }

    // ------------------------------------------------------------------ Catálogo

    function filtrar() {
        const texto = normalizar(buscar.value.trim());
        let visibles = 0;
        productos.forEach(p => {
            const coincide = (categoria === 'todas' || p.dataset.categoria === categoria)
                && (!texto || normalizar(p.dataset.nombre).includes(texto));
            p.hidden = !coincide;
            if (coincide) visibles++;
        });
        el('vr-sin-resultados').hidden = visibles > 0 || productos.length === 0;
    }

    chips.forEach(chip => chip.addEventListener('click', () => {
        categoria = chip.dataset.categoria;
        chips.forEach(c => {
            c.classList.toggle('activa', c === chip);
            c.setAttribute('aria-pressed', c === chip ? 'true' : 'false');
        });
        filtrar();
    }));

    buscar.addEventListener('input', filtrar);
    buscar.addEventListener('keydown', evento => {
        if (evento.key === 'Enter' && !evento.ctrlKey) {
            evento.preventDefault();
            const primero = productos.find(p => !p.hidden);
            if (primero) {
                agregar(primero);
                buscar.select();
            }
        } else if (evento.key === 'Escape') {
            buscar.value = '';
            filtrar();
        }
    });

    productos.forEach(p => p.addEventListener('click', () => agregar(p)));

    // ------------------------------------------------------------------ Líneas de la venta

    function agregar(boton) {
        const id = boton.dataset.id;
        const linea = lineas.get(id) || { id, nombre: boton.dataset.nombre, precio: parseFloat(boton.dataset.precio) || 0, cantidad: 0, notas: '' };
        if (linea.cantidad >= 999) return;
        linea.cantidad++;
        lineas.set(id, linea);
        boton.classList.remove('vr-producto--agregado');
        void boton.offsetWidth;
        boton.classList.add('vr-producto--agregado');
        dibujar();
    }

    function cambiar(id, delta) {
        const linea = lineas.get(id);
        if (!linea) return;
        linea.cantidad = Math.min(999, linea.cantidad + delta);
        if (linea.cantidad <= 0) lineas.delete(id);
        dibujar();
    }

    function crear(etiqueta, clase, texto) {
        const nodo = document.createElement(etiqueta);
        if (clase) nodo.className = clase;
        if (texto !== undefined) nodo.textContent = texto;
        return nodo;
    }

    function botonIcono(icono, etiqueta, accion) {
        const b = crear('button', 'vr-linea__boton');
        b.type = 'button';
        b.setAttribute('aria-label', etiqueta);
        const i = crear('i', 'ti ' + icono);
        i.setAttribute('aria-hidden', 'true');
        b.append(i);
        b.addEventListener('click', accion);
        return b;
    }

    function dibujar() {
        listaLineas.replaceChildren(...Array.from(lineas.values()).map(linea => {
            const li = crear('li', 'vr-linea');
            const cabeza = crear('div', 'vr-linea__fila');
            cabeza.append(
                crear('span', 'vr-linea__nombre', linea.nombre),
                crear('span', 'vr-linea__monto num', crc(linea.cantidad * linea.precio))
            );

            const controles = crear('div', 'vr-linea__fila');
            const cantidad = crear('div', 'vr-linea__cantidad');
            cantidad.append(
                botonIcono('ti-minus', 'Quitar uno de ' + linea.nombre, () => cambiar(linea.id, -1)),
                crear('span', 'num', String(linea.cantidad)),
                botonIcono('ti-plus', 'Agregar uno de ' + linea.nombre, () => cambiar(linea.id, 1))
            );

            const nota = crear('input', 'vr-linea__nota');
            nota.type = 'text';
            nota.maxLength = 200;
            nota.placeholder = 'Nota (sin hielo, para llevar…)';
            nota.value = linea.notas;
            nota.setAttribute('aria-label', 'Nota para ' + linea.nombre);
            nota.addEventListener('input', () => { linea.notas = nota.value; });

            controles.append(cantidad, nota);
            li.append(cabeza, controles);
            return li;
        }));

        // Cantidad en cada producto del catálogo
        productos.forEach(p => {
            const marca = p.querySelector('[data-cantidad]');
            const linea = lineas.get(p.dataset.id);
            marca.hidden = !linea;
            marca.textContent = linea ? '× ' + linea.cantidad : '';
        });

        el('vr-lineas-vacio').hidden = lineas.size > 0;
        el('vr-vaciar').disabled = lineas.size === 0;
        calcular();
    }

    el('vr-vaciar').addEventListener('click', vaciar);

    function vaciar() {
        lineas.clear();
        el('vr-nombre').value = '';
        el('vr-descuento').value = '0';
        recibido.value = '';
        el('vr-referencia').value = '';
        dibujar();
    }

    // ------------------------------------------------------------------ Totales y pago

    function metodoActual() {
        return document.querySelector('input[name="vr-metodo"]:checked');
    }

    function esEfectivo() {
        const m = metodoActual();
        return !!m && m.dataset.efectivo === '1';
    }

    function calcular() {
        const subtotal = r2(Array.from(lineas.values()).reduce((s, l) => s + l.cantidad * l.precio, 0));
        let desc = parseFloat(el('vr-descuento').value);
        desc = Number.isFinite(desc) ? Math.min(100, Math.max(0, desc)) : 0;
        const montoDesc = r2(subtotal * desc / 100);
        const base = r2(subtotal - montoDesc);
        const iva = r2(base * (parseFloat(config.iva ?? 13) / 100));
        // Mostrador: sin impuesto de servicio (igual que sp_venta_rapida)
        total = r2(base + iva);

        el('vr-subtotal').textContent = crc(subtotal);
        el('vr-monto-descuento').textContent = '-' + crc(montoDesc);
        document.querySelector('[data-fila-descuento]').hidden = montoDesc <= 0;
        el('vr-iva').textContent = crc(iva);
        el('vr-total').textContent = crc(total);
        textoCobrar.textContent = lineas.size ? 'Cobrar ' + crc(total) : 'Cobrar';
        actualizarPago();
    }

    function montoRecibido() {
        if (!esEfectivo()) return total;
        const valor = parseFloat(recibido.value);
        return Number.isFinite(valor) && valor > 0 ? r2(valor) : total; // vacío = pago exacto
    }

    function actualizarPago() {
        const efectivo = esEfectivo();
        el('vr-efectivo').hidden = !efectivo;
        el('vr-referencia-caja').hidden = efectivo;
        const vuelto = r2(montoRecibido() - total);
        el('vr-vuelto').textContent = crc(Math.max(0, vuelto));
        el('vr-vuelto').classList.toggle('vr-vuelto--falta', vuelto < 0);
        botonCobrar.disabled = enviando || lineas.size === 0 || !config.turnoAbierto || vuelto < 0 || !metodoActual();
    }

    el('vr-descuento').addEventListener('input', calcular);
    recibido.addEventListener('input', actualizarPago);
    el('vr-metodos').addEventListener('change', actualizarPago);
    el('vr-billetes').addEventListener('click', evento => {
        const boton = evento.target.closest('[data-billete]');
        if (!boton) return;
        const actual = parseFloat(recibido.value) || 0;
        // Tocar varios billetes los suma (dos de ₡5 000 = ₡10 000)
        recibido.value = String(r2(actual + Number(boton.dataset.billete)));
        actualizarPago();
    });

    // ------------------------------------------------------------------ Cobro

    async function cobrar() {
        if (botonCobrar.disabled || enviando) return;
        const metodo = metodoActual();
        enviando = true;
        actualizarPago();
        Restaurante.cargando(botonCobrar, true);

        const pagado = montoRecibido();
        const cuerpo = {
            token_idempotencia: token,
            nombre_cliente: el('vr-nombre').value.trim() || null,
            descuento: parseFloat(el('vr-descuento').value) || 0,
            lineas: Array.from(lineas.values()).map(l => ({ id_producto: Number(l.id), cantidad: l.cantidad, notas: l.notas.trim() || null })),
            pagos: [{ id_metodo_pago: Number(metodo.value), monto: pagado, referencia: esEfectivo() ? null : (el('vr-referencia').value.trim() || null) }],
        };

        try {
            const respuesta = await fetch(config.urlGuardar, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'X-Idempotencia': token.replace(/[^A-Za-z0-9_-]/g, '').slice(0, 80),
                },
                body: JSON.stringify(cuerpo),
            });
            const resultado = await respuesta.json().catch(() => ({}));

            if (respuesta.ok && resultado.success) {
                const vuelto = r2(pagado - total);
                token = nuevoToken();
                vaciar();
                mostrarHecho(resultado, vuelto);
                return;
            }

            const errores = resultado.errors ? Object.values(resultado.errors).flat().join(' ') : '';
            Restaurante.notificar('No se pudo cobrar: ' + (resultado.error || errores || resultado.message || 'error desconocido.'), 'error', 7000);
        } catch (error) {
            Restaurante.notificar('Sin conexión con el servidor: la venta no se registró. Revise el internet e intente de nuevo.', 'error', 7000);
        } finally {
            enviando = false;
            Restaurante.cargando(botonCobrar, false);
            actualizarPago();
        }
    }

    botonCobrar.addEventListener('click', cobrar);

    function mostrarHecho(resultado, vuelto) {
        const destino = new URL(resultado.ticket_url, window.location.href);
        destino.searchParams.set('nuevo', '1');
        destino.searchParams.set('imprimir', '1');

        if (abrirTicket.checked) {
            window.location.href = destino.toString();
            return;
        }

        el('vr-hecho-orden').textContent = '#' + resultado.orden;
        el('vr-hecho-vuelto').textContent = vuelto > 0 ? 'Vuelto: ' + crc(vuelto) : 'Pago exacto';
        el('vr-hecho-ticket').href = destino.toString();
        el('vr-hecho').hidden = false;
        el('vr-hecho-nueva').focus();
    }

    el('vr-hecho-nueva').addEventListener('click', () => {
        el('vr-hecho').hidden = true;
        buscar.focus();
    });

    // Preferencia de este dispositivo: abrir el ticket o seguir vendiendo
    try {
        const guardada = localStorage.getItem(PREFERENCIA_TICKET);
        if (guardada !== null) abrirTicket.checked = guardada === '1';
    } catch (e) { /* modo privado */ }
    abrirTicket.addEventListener('change', () => {
        try { localStorage.setItem(PREFERENCIA_TICKET, abrirTicket.checked ? '1' : '0'); } catch (e) { /* modo privado */ }
    });

    // ------------------------------------------------------------------ Teclado

    document.addEventListener('keydown', evento => {
        const enCampo = evento.target.closest && evento.target.closest('input, textarea, select');
        if (evento.key === '/' && !enCampo) {
            evento.preventDefault();
            buscar.focus();
            buscar.select();
        } else if (evento.key === 'Enter' && (evento.ctrlKey || evento.metaKey)) {
            evento.preventDefault();
            cobrar();
        } else if (evento.key === 'Escape' && !el('vr-hecho').hidden) {
            el('vr-hecho-nueva').click();
        }
    });

    // ------------------------------------------------------------------ Pedidos para entregar (con pantalla de cocina)

    const entregas = el('vr-entregas');
    let sondeo = null;
    if (entregas) {
        entregas.addEventListener('click', async evento => {
            const boton = evento.target.closest('[data-entregar]');
            if (!boton) return;
            boton.disabled = true;
            try {
                const respuesta = await fetch(config.urlEntregar + '/' + boton.dataset.entregar + '/entregar', {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf, 'X-Idempotencia': 'entrega-' + boton.dataset.entregar + '-' + Date.now() },
                });
                const resultado = await respuesta.json().catch(() => ({}));
                if (!respuesta.ok || !resultado.success) {
                    Restaurante.notificar(resultado.error || 'No se pudo marcar entregado.', 'error', 5000);
                }
            } catch (e) {
                Restaurante.notificar('Sin conexión con el servidor.', 'error', 5000);
            }
            if (sondeo) sondeo.ahora();
        });

        sondeo = config.sondear && window.iniciarSondeo ? window.iniciarSondeo({
            url: config.urlEstado,
            intervalo: config.intervalo || 5000,
            alRecibir: html => { entregas.innerHTML = html; },
        }) : null;
    }

    dibujar();
    filtrar();
    buscar.focus({ preventScroll: true });
})();
