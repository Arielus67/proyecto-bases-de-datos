(function () {
    const config = Restaurante.datos('datos-caja');
    const metodos = config.metodos || [];
    const metodosEfectivo = (config.metodosEfectivo || []).map(String);
    const hayCajero = Boolean(config.hayCajero);

    const el = id => document.getElementById(id);
    const leerPedidos = () => Restaurante.datos('caja-datos') || {};
    // «Mesa 4» o «Mostrador · Ana» (pedidos sin mesa)
    const lugar = pedido => pedido.lugar || ('Mesa ' + pedido.mesa);
    const r2 = n => Math.round((n + Number.EPSILON) * 100) / 100;
    const crc = v => Restaurante.dinero(v);
    // Recibir dólares: solo con moneda propia y tipo de cambio (automático o el del administrador)
    const tipoCambio = Restaurante.moneda().codigo !== 'USD' ? Restaurante.moneda().tipoCambio : null;
    const usd = v => 'US$' + Number(v).toFixed(2);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    }[c]));

    let pedidos = leerPedidos();
    let actual = null;
    let pagos = [];
    let total = 0;
    let procesando = false;

    const botonCobrar = el('btn-cobrar');
    const textoCobrar = botonCobrar.querySelector('span');

    function animarValor(nodo, texto) {
        if (nodo.textContent === texto) return;
        nodo.textContent = texto;
        nodo.classList.remove('valor-cambio');
        void nodo.offsetWidth;
        nodo.classList.add('valor-cambio');
    }

    el('caja-grid').addEventListener('click', evento => {
        const card = evento.target.closest('.pedido-card');
        if (!card || !pedidos[card.dataset.id]) return;

        actual = pedidos[card.dataset.id];
        document.querySelectorAll('.pedido-card').forEach(c => c.classList.toggle('seleccionado', c === card));

        el('cobro-titulo').textContent = 'Pedido #' + actual.id + ' · ' + lugar(actual);
        el('cobro-vacio').hidden = true;
        el('cobro-form').hidden = false;
        el('cobro-form').classList.remove('entrada');
        void el('cobro-form').offsetWidth;
        el('cobro-form').classList.add('entrada');
        el('cobro-descuento').value = 0;

        mostrarItems();

        pagos = [];
        calcular();
        agregarPago();
    });

    function mostrarItems() {
        el('cobro-items').innerHTML = actual.items.map(i => `
            <div class="cobro-item">
                <div class="cobro-item-fila">
                    <span>${i.cantidad} × ${esc(i.nombre)}</span>
                    <span class="num">${crc(i.cantidad * i.precio)}</span>
                </div>
                ${i.notas ? `<small class="cobro-nota">Nota: ${esc(i.notas)}</small>` : ''}
            </div>`).join('');
    }

    function calcular() {
        const sub = actual.subtotal;
        let desc = parseFloat(el('cobro-descuento').value);
        if (!Number.isFinite(desc)) desc = 0;
        desc = Math.min(100, Math.max(0, desc));

        const montoDesc = r2(sub * (desc / 100));
        const base = r2(sub - montoDesc);
        // Las tasas vienen de Administración → Empresa (mismas que usa sp_cobrar_cuenta)
        const tasas = (document.getElementById('tasas-cobro') || {}).dataset || {};
        const iva = r2(base * (parseFloat(tasas.iva ?? '13') / 100));
        // Una venta de mostrador no lleva impuesto de servicio (sp_cobrar_cuenta)
        const serv = actual && actual.servicio === false ? 0 : r2(base * (parseFloat(tasas.servicio ?? '10') / 100));
        total = r2(base + iva + serv);

        el('r-subtotal').textContent = crc(sub);
        el('r-descuento').textContent = '-' + crc(montoDesc);
        el('r-iva').textContent = crc(iva);
        el('r-servicio').textContent = crc(serv);
        animarValor(el('r-total'), crc(total));

        actualizarPagado();
    }

    function actualizarPagado() {
        const pagado = r2(pagos.reduce((s, p) => s + (Number(p.monto) || 0), 0));
        const dif = r2(pagado - total);
        const fila = el('r-dif').closest('.cobro-fila');

        el('r-pagado').textContent = crc(pagado);
        el('r-dif-label').textContent = dif >= 0 ? 'Vuelto' : 'Falta';
        el('r-dif').textContent = crc(Math.abs(dif));
        fila.classList.toggle('cobro-fila--falta', dif < 0);
        fila.classList.toggle('cobro-fila--vuelto', dif >= 0 && pagado > 0);

        botonCobrar.disabled = procesando || !(hayCajero && pagos.length > 0 && dif >= 0 && pagado > 0);
    }

    function agregarPago() {
        const pagado = pagos.reduce((s, p) => s + (Number(p.monto) || 0), 0);
        const falta = Math.max(0, r2(total - pagado));
        pagos.push({
            id_metodo_pago: metodos.length ? metodos[0].id_metodo_pago : '',
            monto: falta,
            referencia: ''
        });
        renderPagos();
    }

    function renderPagos() {
        const cont = el('cobro-pagos');
        cont.innerHTML = '';

        pagos.forEach((p, idx) => {
            const fila = document.createElement('div');
            fila.className = 'pago-fila' + (p.etiqueta ? ' pago-fila--persona' : '');
            fila.innerHTML = `
                ${p.etiqueta ? `<span class="pago-persona">${esc(p.etiqueta)}</span>` : ''}
                <select class="cobro-input pago-metodo" aria-label="Método de pago">
                    ${metodos.map(m => `<option value="${m.id_metodo_pago}" ${m.id_metodo_pago == p.id_metodo_pago ? 'selected' : ''}>${esc(m.nombre_metodo)}</option>`).join('')}
                </select>
                <div class="pago-importe">
                    ${tipoCambio ? `<button type="button" class="pago-divisa" aria-pressed="${p.dolares != null}" title="Recibir en dólares (US$1 = ${crc(tipoCambio)})">US$</button>` : ''}
                    <input type="number" class="cobro-input pago-monto num" min="0" step="0.01" value="${p.dolares != null ? p.dolares : p.monto}" aria-label="${p.dolares != null ? 'Monto en dólares' : 'Monto'}">
                </div>
                <input type="text" class="cobro-input pago-ref" maxlength="100" placeholder="Referencia" value="${esc(p.referencia)}" aria-label="Referencia">
                <button type="button" class="pago-quitar" title="Quitar" aria-label="Quitar pago"><i class="ti ti-x"></i></button>
                ${p.dolares != null ? `<p class="pago-equivale num" aria-live="polite">${usd(p.dolares)} × ${Restaurante.numero(tipoCambio)} = <strong>${crc(p.monto)}</strong></p>` : ''}`;

            fila.querySelector('.pago-metodo').addEventListener('change', e => {
                p.id_metodo_pago = e.target.value;
            });
            fila.querySelector('.pago-monto').addEventListener('input', e => {
                const valor = parseFloat(e.target.value) || 0;
                if (p.dolares != null) {
                    // En dólares: el monto en moneda local lo vuelve a calcular el servidor
                    p.dolares = valor;
                    p.monto = r2(valor * tipoCambio);
                    fila.querySelector('.pago-equivale').innerHTML = `${usd(valor)} × ${Restaurante.numero(tipoCambio)} = <strong>${crc(p.monto)}</strong>`;
                } else {
                    p.monto = valor;
                }
                actualizarPagado();
            });
            const divisa = fila.querySelector('.pago-divisa');
            if (divisa) {
                divisa.addEventListener('click', () => {
                    if (p.dolares != null) {
                        p.dolares = null;
                    } else {
                        // Los dólares que cubren el monto, redondeados al centavo hacia arriba
                        p.dolares = Math.ceil((Number(p.monto) || 0) / tipoCambio * 100) / 100;
                        p.monto = r2(p.dolares * tipoCambio);
                    }
                    renderPagos();
                    const campo = el('cobro-pagos').children[idx]?.querySelector('.pago-monto');
                    if (campo) campo.focus();
                });
            }
            fila.querySelector('.pago-ref').addEventListener('input', e => {
                p.referencia = e.target.value;
            });
            fila.querySelector('.pago-quitar').addEventListener('click', () => {
                pagos.splice(idx, 1);
                renderPagos();
                actualizarPagado();
            });

            cont.appendChild(fila);
        });

        actualizarPagado();
    }

    el('agregar-pago').addEventListener('click', agregarPago);

    // Dividir la cuenta: cada persona paga su parte con su método, todo en una sola factura
    el('dividir-cuenta').addEventListener('click', evento => {
        if (!actual || !window.DividirCuenta) return;
        const metodoInicial = metodos.length ? metodos[0].id_metodo_pago : '';
        DividirCuenta.abrir({
            total,
            subtotal: actual.subtotal,
            items: actual.items.map(i => ({ nombre: i.nombre, cantidad: i.cantidad, precio: i.precio })),
            devolverFoco: evento.currentTarget,
            alAplicar: partes => {
                pagos = partes.map(parte => ({ id_metodo_pago: metodoInicial, monto: parte.monto, referencia: '', etiqueta: parte.etiqueta }));
                renderPagos();
                Restaurante.notificar('Cuenta dividida en ' + partes.length + ' pagos. Elija el método de cada persona.', 'exito', 4000);
            },
        });
    });
    el('cobro-descuento').addEventListener('input', calcular);

    botonCobrar.addEventListener('click', async () => {
        if (!actual) return;

        procesando = true;
        botonCobrar.disabled = true;
        textoCobrar.textContent = 'Procesando cobro...';
        Restaurante.cargando(botonCobrar, true);

        const payload = {
            id_cajero: el('cobro-cajero').value,
            id_cliente: el('cobro-cliente').value || null,
            descuento: parseFloat(el('cobro-descuento').value) || 0,
            pagos: pagos.map(p => ({
                id_metodo_pago: p.id_metodo_pago,
                monto: p.monto,
                referencia: p.referencia || null,
                dolares: p.dolares != null && p.dolares > 0 ? p.dolares : null
            }))
        };

        const soloEfectivo = metodosEfectivo.length > 0 && pagos.every(p => metodosEfectivo.includes(String(p.id_metodo_pago)));

        try {
            const op = {
                url: config.urlCobrar + '/' + actual.id,
                metodo: 'POST',
                cuerpo: payload,
                tipo: 'cobro',
                descripcion: 'Cobro del pedido #' + actual.id + ' (' + lugar(actual).toLowerCase() + ', ' + crc(total) + ')',
                datos: { pedido: String(actual.id), total: total },
                // Sin internet solo se guarda un cobro en efectivo
                encolable: soloEfectivo
            };
            const envio = window.SinConexion ? await SinConexion.enviar(op) : await (async () => {
                const r = await fetch(op.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf, 'Accept': 'application/json' },
                    body: JSON.stringify(payload)
                });
                return { estado: 'enviado', respuesta: r, resultado: await r.json() };
            })();

            if (envio.estado === 'encolado') {
                imprimirProvisional(envio.entrada);
                ocultarCobradosSinEnviar();
                Restaurante.notificar('Sin conexión: el cobro quedó guardado y la factura se emitirá al volver el internet. Entregue el comprobante provisional.', 'aviso', 8000);
                procesando = false;
                Restaurante.cargando(botonCobrar, false);
                textoCobrar.textContent = 'Cobrar y emitir factura';
                limpiarCobro();
                return;
            }

            const respuesta = envio.respuesta;
            const resultado = envio.resultado;

            if (respuesta.ok && resultado.success) {
                textoCobrar.textContent = 'Factura emitida';
                const destino = new URL(resultado.ticket_url, window.location.href);
                destino.searchParams.set('nuevo', '1');
                window.location.href = destino.toString();
                return;
            }

            Restaurante.notificar('No se pudo cobrar: ' + (resultado.error || resultado.message || 'Error desconocido'), 'error', 6000);
        } catch (error) {
            if (!error.sinConexion) console.error(error);
            Restaurante.notificar(error.sinConexion
                ? 'Sin conexión: solo se puede cobrar en efectivo. La tarjeta y los pagos electrónicos necesitan internet.'
                : 'Ocurrió un error de red al comunicarse con el servidor.', 'error', 7000);
        }

        procesando = false;
        Restaurante.cargando(botonCobrar, false);
        textoCobrar.textContent = 'Cobrar y emitir factura';
        actualizarPagado();
    });

    const turnoOverlay = el('turno-overlay');
    let turno = null;

    const abrirTurno = () => {
        turnoOverlay.classList.add('activa');
        turnoOverlay.setAttribute('aria-hidden', 'false');
        if (el('turno-select')) cargarResumen();
    };
    const cerrarTurnoModal = () => {
        turnoOverlay.classList.remove('activa');
        turnoOverlay.setAttribute('aria-hidden', 'true');
    };

    el('abrir-cierre').addEventListener('click', abrirTurno);
    el('turno-x').addEventListener('click', cerrarTurnoModal);
    turnoOverlay.addEventListener('click', e => {
        if (e.target === turnoOverlay) cerrarTurnoModal();
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !document.querySelector('.modal-fondo')) cerrarTurnoModal();
    });

    if (hayCajero) {
        el('turno-cancelar').addEventListener('click', cerrarTurnoModal);
        el('turno-select').addEventListener('change', cargarResumen);
        el('turno-contado').addEventListener('input', actualizarDiferencia);
        el('turno-confirmar').addEventListener('click', confirmarCierre);
    }

    async function cargarResumen() {
        const id = el('turno-select').value;
        el('turno-detalle').innerHTML = '<span class="cargador"></span> Cargando...';
        el('turno-confirmar').disabled = true;
        turno = null;

        try {
            const respuesta = await fetch(config.urlTurnos + '/' + id + '/resumen', {
                headers: { 'Accept': 'application/json' }
            });
            const d = await respuesta.json();
            if (!respuesta.ok || !d.success) throw new Error(d.error || 'Error');

            turno = d;

            el('turno-detalle').innerHTML = `
                <div class="cobro-fila"><span class="gris">Apertura</span><span>${esc(d.apertura)}</span></div>
                <div class="cobro-fila"><span class="gris">Monto inicial</span><span class="num">${crc(d.monto_inicial)}</span></div>
                <div class="cobro-fila"><span class="gris">Facturas cobradas</span><span class="num">${d.facturas}</span></div>
                <div class="cobro-fila"><span class="gris">Ventas totales</span><span class="num">${crc(d.ventas)}</span></div>
                ${d.metodos.map(m => `<div class="cobro-fila turno-sub"><span>· ${esc(m.nombre)}</span><span class="num">${crc(m.total)}</span></div>`).join('')}
                <div class="cobro-fila"><span class="gris">Efectivo cobrado</span><span class="num">${crc(d.efectivo)}</span></div>
                <div class="cobro-fila"><span class="gris">Vuelto entregado</span><span class="num">-${crc(d.vuelto)}</span></div>
                <div class="cobro-total"><span>Efectivo esperado</span><span class="num">${crc(d.esperado)}</span></div>`;

            el('turno-contado').value = d.esperado;
            actualizarDiferencia();
        } catch (error) {
            console.error(error);
            el('turno-detalle').textContent = 'No se pudo cargar el resumen del turno.';
        }
    }

    function actualizarDiferencia() {
        if (!turno) return;

        const contado = parseFloat(el('turno-contado').value);
        const valido = Number.isFinite(contado) && contado >= 0;
        const dif = valido ? r2(contado - turno.esperado) : 0;
        const nodo = el('turno-dif');

        el('turno-dif-label').textContent = dif === 0 ? 'Diferencia (cuadrado)' : (dif > 0 ? 'Sobrante' : 'Faltante');
        nodo.textContent = crc(Math.abs(dif));
        nodo.classList.toggle('turno-dif--sobrante', dif > 0);
        nodo.classList.toggle('turno-dif--faltante', dif < 0);

        el('turno-confirmar').disabled = !valido;
    }

    async function confirmarCierre() {
        if (!turno) return;

        const contado = parseFloat(el('turno-contado').value);
        const dif = r2(contado - turno.esperado);

        const aviso = dif === 0 ?
            'La caja cuadra. ¿Cerrar el turno?' :
            'Hay una diferencia de ' + crc(Math.abs(dif)) + (dif > 0 ? ' (sobrante)' : ' (faltante)') + '. ¿Cerrar el turno de todos modos?';

        const aceptado = await Restaurante.confirmar(aviso, {
            titulo: 'Cierre de turno',
            aceptar: 'Cerrar turno',
            icono: 'ti-lock'
        });

        if (!aceptado) return;

        const boton = el('turno-confirmar');
        boton.disabled = true;
        boton.textContent = 'Cerrando...';
        Restaurante.cargando(boton, true);

        try {
            const respuesta = await fetch(config.urlTurnos + '/' + turno.id_turno + '/cerrar', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ monto_final: contado })
            });

            const resultado = await respuesta.json();

            if (respuesta.ok && resultado.success) {
                cerrarTurnoModal();
                Restaurante.notificar('Turno cerrado. Esperado: ' + crc(resultado.esperado) +
                    ' · Contado: ' + crc(resultado.contado) +
                    ' · Diferencia: ' + crc(resultado.diferencia), 'exito', 2600);
                setTimeout(() => window.location.reload(), 2600);
                return;
            }

            Restaurante.notificar('No se pudo cerrar el turno: ' + (resultado.error || 'Error desconocido'), 'error', 6000);
        } catch (error) {
            console.error(error);
            Restaurante.notificar('Ocurrió un error de red al comunicarse con el servidor.', 'error', 6000);
        }

        Restaurante.cargando(boton, false);
        boton.textContent = 'Cerrar turno';
        boton.disabled = false;
    }

    /** Comprobante para el cliente cuando se cobra sin internet (la factura llega después). */
    function imprimirProvisional(entrada) {
        const ticket = el('ticket-provisional');
        const campo = nombre => ticket.querySelector('[data-tp="' + nombre + '"]');
        const pagado = r2(pagos.reduce((s, p) => s + (Number(p.monto) || 0), 0));

        campo('pedido').textContent = 'Pedido #' + actual.id + ' · ' + lugar(actual);
        campo('fecha').textContent = new Date(entrada.creado).toLocaleString('es-CR', { hour12: false });
        campo('items').replaceChildren(...actual.items.map(i => {
            const li = document.createElement('li');
            const nombre = document.createElement('span');
            nombre.textContent = i.cantidad + ' × ' + i.nombre;
            const monto = document.createElement('span');
            monto.textContent = crc(i.cantidad * i.precio);
            li.append(nombre, monto);
            return li;
        }));

        const filas = [
            ['Subtotal', el('r-subtotal').textContent],
            ['Descuento', el('r-descuento').textContent],
            ['IVA', el('r-iva').textContent],
            ['Servicio', el('r-servicio').textContent],
            ['TOTAL', crc(total)],
            ['Efectivo', crc(pagado)],
            ['Vuelto', crc(Math.max(0, r2(pagado - total)))]
        ];
        campo('totales').replaceChildren(...filas.map(([nombre, valor]) => {
            const fila = document.createElement('div');
            const dt = document.createElement('dt');
            dt.textContent = nombre;
            const dd = document.createElement('dd');
            dd.textContent = valor;
            fila.append(dt, dd);
            return fila;
        }));
        campo('referencia').textContent = 'Referencia: ' + entrada.id.slice(0, 8).toUpperCase();

        // Impresora térmica de este dispositivo: imprime directo aunque no haya internet
        if (window.ImpresoraTermica && ImpresoraTermica.configurada()) {
            const datos = {
                encabezado: [{ texto: 'COMPROBANTE PROVISIONAL', negrita: true }, { texto: 'Cobrado sin conexión: la factura se emite al volver internet' }],
                items: actual.items.map(i => ({ cantidad: Number(i.cantidad) || 0, nombre: String(i.nombre).toUpperCase(), unitario: Number(i.precio) || 0 })),
                totales: filas.slice(0, 4),
                total: ['TOTAL', total],
                datos: [['Pedido', '#' + actual.id], ['Lugar', lugar(actual)], ['Efectivo', crc(pagado)], ['Vuelto', crc(Math.max(0, r2(pagado - total)))],
                    ['Fecha', campo('fecha').textContent]],
                pie: ['Referencia: ' + entrada.id.slice(0, 8).toUpperCase()],
            };
            ImpresoraTermica.imprimir(datos).then(directa => {
                if (!directa) imprimirProvisionalSistema();
            }).catch(error => {
                Restaurante.notificar('No se pudo imprimir en la impresora térmica: ' + (error.message || '') + ' Se abre el diálogo de impresión.', 'error', 6000);
                imprimirProvisionalSistema();
            });
            return;
        }
        imprimirProvisionalSistema();
    }

    function imprimirProvisionalSistema() {
        document.body.classList.add('imprimiendo-provisional');
        const terminar = () => {
            document.body.classList.remove('imprimiendo-provisional');
            window.removeEventListener('afterprint', terminar);
        };
        window.addEventListener('afterprint', terminar);
        setTimeout(() => window.print(), 50);
    }

    /** Los pedidos cobrados sin internet no se vuelven a ofrecer mientras el cobro no llegue al servidor. */
    async function ocultarCobradosSinEnviar() {
        if (!window.SinConexion) return;
        const cobrados = new Set((await SinConexion.pendientes('cobro'))
            .filter(e => e.estado === 'pendiente')
            .map(e => String(e.datos.pedido)));

        document.querySelectorAll('.pedido-card').forEach(card => {
            card.classList.toggle('pedido-card--cobrado-sin-enviar', cobrados.has(String(card.dataset.id)));
        });
        if (actual && cobrados.has(String(actual.id))) limpiarCobro();
    }

    document.addEventListener('sin-conexion:cambio', ocultarCobradosSinEnviar);
    document.addEventListener('sin-conexion:enviado', evento => {
        const e = evento.detail.entrada;
        if (e.tipo === 'cobro' && evento.detail.resultado.numero_factura) {
            Restaurante.notificar(e.descripcion + ': enviado. Factura ' + evento.detail.resultado.numero_factura + '.', 'exito', 7000);
        }
    });
    document.addEventListener('sin-conexion:fallido', evento => {
        const e = evento.detail.entrada;
        if (e.tipo === 'cobro') {
            Restaurante.notificar(e.descripcion + ' no se pudo registrar: ' + e.error + ' Toque el aviso «con error» abajo para reintentarlo o descartarlo.', 'error', 10000);
        }
    });

    const textoEstado = el('caja-estado').textContent;

    function limpiarCobro() {
        actual = null;
        pagos = [];
        el('cobro-titulo').textContent = 'Ninguno seleccionado';
        el('cobro-form').hidden = true;
        el('cobro-vacio').hidden = false;
    }

    iniciarSondeo({
        url: config.urlEstado,
        intervalo: config.intervalo,
        pausar: () => procesando,
        alRecibir: html => {
            const anteriores = new Set(Object.keys(pedidos));
            el('caja-grid').innerHTML = html;
            pedidos = leerPedidos();
            ocultarCobradosSinEnviar();

            document.querySelectorAll('.pedido-card').forEach(c => {
                if (!anteriores.has(c.dataset.id)) c.classList.add('pedido-card--nuevo');
                else c.classList.add('pedido-card--estable');
            });

            el('caja-estado').classList.remove('caja-subtitulo--error');

            if (!actual) return;

            const nuevo = pedidos[actual.id];

            if (!nuevo) {
                limpiarCobro();
                return;
            }

            document.querySelectorAll('.pedido-card').forEach(c => c.classList.toggle('seleccionado', c.dataset.id == actual.id));

            if (nuevo.subtotal !== actual.subtotal) {
                actual = nuevo;
                mostrarItems();
                calcular();
            }
        },
        alFallar: () => {
            el('caja-estado').textContent = 'Sin conexión con el servidor, reintentando...';
            el('caja-estado').classList.add('caja-subtitulo--error');
        },
        alRecuperar: () => {
            el('caja-estado').textContent = textoEstado;
            el('caja-estado').classList.remove('caja-subtitulo--error');
        }
    });
})();
