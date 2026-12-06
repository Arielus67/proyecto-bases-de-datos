/*
 * Venta rápida de mostrador: se tocan (o se buscan con el teclado) los productos vendidos,
 * se elige la forma de pago y se cobra en un paso. Funciona con pantalla táctil, mouse o solo teclado:
 *   /            buscar            Enter (en la búsqueda)  agrega el primer producto visible
 *   Ctrl+Enter   abre el cobro y, abierto, cobra        Esc   limpia la búsqueda o cierra el cobro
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
    const abrirTicket = el('vr-abrir-ticket');
    const PREFERENCIA_TICKET = 'venta-rapida-abrir-ticket';

    /** @type {Map<string, {id: string, nombre: string, precio: number, cantidad: number, notas: string}>} */
    const lineas = new Map();
    let categoria = 'todas';
    let total = 0;
    let token = nuevoToken();
    let enviando = false;

    const r2 = n => Math.round((Number(n) + Number.EPSILON) * 100) / 100;
    const crc = n => Restaurante.dinero(r2(n));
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

    function botonIcono(icono, etiqueta, accion, clase) {
        const b = crear('button', clase || 'vr-linea__boton');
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

        const unidades = Array.from(lineas.values()).reduce((s, l) => s + l.cantidad, 0);
        el('vr-conteo').hidden = unidades === 0;
        el('vr-ver-lineas').disabled = unidades === 0;
        if (unidades === 0) desplegarLineas(false);
        el('vr-conteo').textContent = String(unidades);
        el('vr-lineas-vacio').hidden = lineas.size > 0;
        el('vr-vaciar').disabled = lineas.size === 0;
        calcular();
    }

    el('vr-vaciar').addEventListener('click', vaciar);

    /** En pantallas angostas la venta es una barra fija: las líneas se despliegan a pedido. */
    function desplegarLineas(abrir) {
        const boton = el('vr-ver-lineas');
        boton.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        boton.querySelector('span').textContent = abrir ? 'Ocultar productos' : 'Ver productos';
        boton.closest('.vr-cuenta').classList.toggle('vr-cuenta--abierta', abrir);
    }

    el('vr-ver-lineas').addEventListener('click', () => {
        desplegarLineas(el('vr-ver-lineas').getAttribute('aria-expanded') !== 'true');
    });

    function vaciar() {
        lineas.clear();
        el('vr-nombre').value = '';
        el('vr-descuento').value = '0';
        pagos = [];
        dibujar();
        reiniciarPagos();
    }

    // ------------------------------------------------------------------ Totales

    let subtotal = 0;

    function calcular() {
        subtotal = r2(Array.from(lineas.values()).reduce((s, l) => s + l.cantidad * l.precio, 0));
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
        el('vr-total-cuenta').textContent = crc(total);
        el('vr-abrir-cobro').disabled = lineas.size === 0;

        // Un solo pago que nadie tocó sigue al total
        if (pagos.length === 1 && !pagos[0].tocado) pagos[0].monto = total;
        dibujarPagos();
    }

    el('vr-descuento').addEventListener('input', calcular);

    // ------------------------------------------------------------------ Pagos (uno, combinados o la cuenta dividida)

    const metodos = config.metodos || [];
    const listaPagos = el('vr-pagos');
    /** @type {{metodo: number, monto: number, referencia: string, etiqueta: string, tocado: boolean}[]} */
    let pagos = [];

    const metodo = id => metodos.find(m => m.id === Number(id)) || { id, nombre: '', efectivo: false };

    function pagoNuevo(monto, etiqueta) {
        return { metodo: metodos.length ? metodos[0].id : 0, monto: r2(monto), referencia: '', etiqueta: etiqueta || '', tocado: false };
    }

    function reiniciarPagos() {
        pagos = [pagoNuevo(total)];
        dibujarPagos();
    }

    function pagado() {
        return r2(pagos.reduce((s, p) => s + (Number(p.monto) || 0), 0));
    }

    function dibujarPagos() {
        const varios = pagos.length > 1;
        el('vr-pagos-titulo').textContent = varios ? 'Pagos' : 'Pago';

        listaPagos.replaceChildren(...pagos.map((pago, indice) => {
            const li = crear('li', 'vr-pago');
            const datos = metodo(pago.metodo);
            const nombre = pago.etiqueta || (varios ? 'Pago ' + (indice + 1) : '');

            if (nombre || varios) {
                const cabeza = crear('div', 'vr-pago__cabeza');
                cabeza.append(crear('span', 'vr-pago__nombre', nombre));
                if (varios) {
                    cabeza.append(botonIcono('ti-x', 'Quitar ' + (nombre || 'este pago'), () => {
                        pagos.splice(indice, 1);
                        if (pagos.length === 1) pagos[0].etiqueta = '';
                        dibujarPagos();
                    }, 'vr-pago__quitar'));
                }
                li.append(cabeza);
            }

            // Método: botones grandes, uno por forma de pago
            const grupo = crear('div', 'vr-pago__metodos');
            grupo.setAttribute('role', 'radiogroup');
            grupo.setAttribute('aria-label', 'Forma de pago' + (nombre ? ' de ' + nombre : ''));
            metodos.forEach(m => {
                const b = crear('button', 'vr-pago__metodo' + (m.id === Number(pago.metodo) ? ' activo' : ''), m.nombre);
                b.type = 'button';
                b.setAttribute('role', 'radio');
                b.setAttribute('aria-checked', m.id === Number(pago.metodo) ? 'true' : 'false');
                b.addEventListener('click', () => { pago.metodo = m.id; dibujarPagos(); });
                grupo.append(b);
            });
            li.append(grupo);

            // Monto: en efectivo es lo que entrega la persona (con billetes rápidos que se suman)
            const fila = crear('div', 'vr-pago__fila');
            const etiquetaMonto = crear('label', 'vr-etiqueta', datos.efectivo ? 'Recibido (' + Restaurante.moneda().simbolo + ')' : 'Monto (' + Restaurante.moneda().simbolo + ')');
            const idMonto = 'vr-monto-' + indice;
            etiquetaMonto.htmlFor = idMonto;
            const monto = crear('input', 'vr-campo vr-campo--grande num');
            monto.type = 'number';
            monto.id = idMonto;
            monto.min = '0';
            monto.step = '0.01';
            monto.inputMode = 'decimal';
            monto.value = pago.monto ? String(pago.monto) : '';
            monto.addEventListener('input', () => {
                pago.monto = r2(parseFloat(monto.value) || 0);
                pago.dolares = null;
                pago.tocado = true;
                actualizarSaldo();
            });
            fila.append(etiquetaMonto, monto);
            li.append(fila);

            if (datos.efectivo) {
                const billetes = crear('div', 'vr-billetes');
                billetes.setAttribute('role', 'group');
                billetes.setAttribute('aria-label', 'Billetes recibidos');
                (config.billetes || []).forEach(valor => {
                    const b = crear('button', 'vr-billete num', (valor >= 1000 ? Restaurante.moneda().simbolo + (valor / 1000) + ' mil' : Restaurante.dinero(valor, 0)));
                    b.type = 'button';
                    b.setAttribute('aria-label', 'Suma ' + crc(valor));
                    b.addEventListener('click', () => {
                        // Tocar varios billetes los suma; el primero reemplaza el monto exacto propuesto
                        pago.monto = r2((pago.tocado ? (Number(pago.monto) || 0) : 0) + valor);
                        pago.dolares = null;
                        pago.tocado = true;
                        dibujarPagos();
                    });
                    billetes.append(b);
                });
                const exacto = crear('button', 'vr-billete', 'Exacto');
                exacto.type = 'button';
                exacto.addEventListener('click', () => {
                    pago.monto = r2(Math.max(0, total - (pagado() - (Number(pago.monto) || 0))));
                    pago.dolares = null;
                    pago.tocado = true;
                    dibujarPagos();
                });
                billetes.append(exacto);
                li.append(billetes);

                // Recibir dólares en efectivo: se convierten con el tipo de cambio del día
                const tipoCambio = Restaurante.moneda().codigo !== 'USD' ? Restaurante.moneda().tipoCambio : null;
                if (tipoCambio) {
                    const filaUsd = crear('div', 'vr-pago__fila vr-pago__fila--dolares');
                    const idUsd = 'vr-dolares-' + indice;
                    const etiquetaUsd = crear('label', 'vr-etiqueta', 'En dólares (US$1 = ' + crc(tipoCambio) + ')');
                    etiquetaUsd.htmlFor = idUsd;
                    const dolares = crear('input', 'vr-campo num');
                    dolares.type = 'number';
                    dolares.id = idUsd;
                    dolares.min = '0';
                    dolares.step = '0.01';
                    dolares.inputMode = 'decimal';
                    dolares.placeholder = 'US$';
                    dolares.value = pago.dolares ? String(pago.dolares) : '';
                    dolares.addEventListener('input', () => {
                        const valor = r2(parseFloat(dolares.value) || 0);
                        pago.dolares = valor > 0 ? valor : null;
                        pago.monto = r2(valor * tipoCambio);
                        pago.tocado = true;
                        monto.value = pago.monto ? String(pago.monto) : '';
                        actualizarSaldo();
                    });
                    filaUsd.append(etiquetaUsd, dolares);
                    li.append(filaUsd);
                }
            } else {
                const ref = crear('input', 'vr-campo');
                ref.type = 'text';
                ref.maxLength = 100;
                ref.autocomplete = 'off';
                ref.placeholder = 'Referencia (comprobante, últimos dígitos)';
                ref.value = pago.referencia;
                ref.setAttribute('aria-label', 'Referencia' + (nombre ? ' de ' + nombre : ''));
                ref.addEventListener('input', () => { pago.referencia = ref.value; });
                li.append(ref);
            }
            return li;
        }));

        actualizarSaldo();
    }

    function actualizarSaldo() {
        const diferencia = r2(pagado() - total);
        const saldo = el('vr-saldo');
        const hayEfectivo = pagos.some(p => metodo(p.metodo).efectivo);
        let bloqueo = '';

        saldo.className = 'vr-saldo';
        if (diferencia < 0) {
            saldo.classList.add('vr-saldo--falta');
            saldo.replaceChildren('Falta ', crear('strong', 'num', crc(-diferencia)));
            bloqueo = 'falta';
        } else if (diferencia > 0) {
            saldo.classList.add('vr-saldo--vuelto');
            saldo.replaceChildren('Vuelto ', crear('strong', 'num', crc(diferencia)));
            if (!hayEfectivo) {
                saldo.classList.add('vr-saldo--falta');
                saldo.replaceChildren('Sobran ', crear('strong', 'num', crc(diferencia)), ': el vuelto solo se da en efectivo.');
                bloqueo = 'sobra';
            }
        } else {
            saldo.replaceChildren('Pago exacto');
        }

        textoCobrar.textContent = lineas.size ? 'Cobrar ' + crc(total) : 'Cobrar';
        botonCobrar.disabled = enviando || lineas.size === 0 || !config.turnoAbierto || !!bloqueo || pagos.some(p => !(p.monto > 0));
    }

    el('vr-otro-pago').addEventListener('click', () => {
        if (pagos.length >= 20) return;
        const falta = r2(Math.max(0, total - pagado()));
        if (pagos.length === 1 && !pagos[0].etiqueta && falta === 0) {
            // Combinar: el primero queda con la mitad y el nuevo con el resto
            const mitad = r2(total / 2);
            pagos[0].monto = mitad;
            pagos[0].tocado = true;
            pagos.push(pagoNuevo(r2(total - mitad)));
        } else {
            pagos.push(pagoNuevo(falta));
        }
        const siguiente = metodos.find(m => !pagos.slice(0, -1).some(p => p.metodo === m.id));
        if (siguiente) pagos[pagos.length - 1].metodo = siguiente.id;
        pagos[pagos.length - 1].tocado = true;
        dibujarPagos();
        const montos = listaPagos.querySelectorAll('input[type="number"]');
        if (montos.length) montos[montos.length - 1].focus();
    });

    el('vr-dividir').addEventListener('click', evento => {
        if (!window.DividirCuenta || lineas.size === 0) return;
        DividirCuenta.abrir({
            total,
            subtotal,
            items: Array.from(lineas.values()).map(l => ({ nombre: l.nombre, cantidad: l.cantidad, precio: l.precio })),
            devolverFoco: evento.currentTarget,
            alAplicar: partes => {
                pagos = partes.map(parte => Object.assign(pagoNuevo(parte.monto, parte.etiqueta), { tocado: true }));
                dibujarPagos();
            },
        });
    });

    // ------------------------------------------------------------------ Panel de cobro

    const panel = el('vr-cobro');

    function abrirCobro() {
        if (lineas.size === 0) return;
        if (!pagos.length) reiniciarPagos();
        calcular();
        panel.showModal();
        botonCobrar.focus();
    }

    el('vr-abrir-cobro').addEventListener('click', abrirCobro);
    el('vr-cerrar-cobro').addEventListener('click', () => panel.close());
    panel.addEventListener('click', evento => { if (evento.target === panel) panel.close(); });

    // ------------------------------------------------------------------ Cobro

    async function cobrar() {
        if (botonCobrar.disabled || enviando) return;
        enviando = true;
        actualizarSaldo();
        Restaurante.cargando(botonCobrar, true);

        const totalPagado = pagado();
        const cuerpo = {
            token_idempotencia: token,
            nombre_cliente: el('vr-nombre').value.trim() || null,
            descuento: parseFloat(el('vr-descuento').value) || 0,
            lineas: Array.from(lineas.values()).map(l => ({ id_producto: Number(l.id), cantidad: l.cantidad, notas: l.notas.trim() || null })),
            pagos: pagos.map(p => ({
                id_metodo_pago: Number(p.metodo),
                monto: r2(p.monto),
                referencia: metodo(p.metodo).efectivo ? null : (p.referencia.trim() || null),
                dolares: metodo(p.metodo).efectivo && p.dolares ? p.dolares : null,
            })),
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
                const vuelto = r2(totalPagado - total);
                token = nuevoToken();
                panel.close();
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
            actualizarSaldo();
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
            // Primero abre el cobro; con el panel abierto, cobra
            if (panel.open) cobrar(); else abrirCobro();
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
    reiniciarPagos();
    filtrar();
    buscar.focus({ preventScroll: true });
})();
