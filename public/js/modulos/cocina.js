(function () {
    const config = Restaurante.datos('datos-cocina');
    const grid = document.getElementById('kds-grid');
    const hora = document.getElementById('kds-hora-act');
    const enVivo = document.getElementById('kds-en-vivo');
    const actualizar = document.getElementById('kds-actualizar');
    let sondeo = null;
    let firmaAnterior = firmar();

    function firmar() {
        return Array.from(grid.querySelectorAll('[data-comanda]'))
            .map(tarjeta => tarjeta.dataset.comanda + ':' + tarjeta.dataset.estado);
    }

    function marcarCambios(anteriores) {
        const previas = new Set(anteriores);
        grid.querySelectorAll('[data-comanda]').forEach(tarjeta => {
            const clave = tarjeta.dataset.comanda + ':' + tarjeta.dataset.estado;
            if (previas.has(clave)) {
                tarjeta.classList.add('kds-card--estable');
                return;
            }
            const existia = anteriores.some(valor => valor.startsWith(tarjeta.dataset.comanda + ':'));
            tarjeta.classList.add(existia ? 'kds-card--cambio' : 'kds-card--nueva');
        });
    }

    function refrescar() {
        if (sondeo) sondeo.ahora();
    }

    /**
     * Sin internet la pantalla avanza igual: «Iniciar preparación» pasa a «Marcar como listo» y
     * «Listo» atenúa la tarjeta, con la marca «por enviar» hasta que el servidor lo reciba.
     */
    function aplicarPendiente(tarjeta, estado) {
        tarjeta.classList.add('kds-card--por-enviar');
        let marca = tarjeta.querySelector('.pendiente-envio');
        if (!marca) {
            marca = document.createElement('span');
            marca.className = 'pendiente-envio';
            tarjeta.querySelector('.kds-card-footer').before(marca);
        }
        marca.textContent = (estado === 'LISTO' ? 'Listo' : 'En preparación') + ' · por enviar';

        const pie = tarjeta.querySelector('.kds-card-footer');
        pie.replaceChildren();
        if (estado === 'EN_PREPARACION') {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'kds-btn kds-btn-listo';
            boton.dataset.cambiarEstado = 'LISTO';
            boton.dataset.id = tarjeta.dataset.comanda;
            boton.innerHTML = '<i class="ti ti-check"></i> Marcar como listo';
            pie.appendChild(boton);
        } else {
            tarjeta.classList.add('kds-card--lista-sin-enviar');
        }
    }

    async function marcarPendientes() {
        if (!window.SinConexion) return;
        const ultimo = {};
        (await SinConexion.pendientes('cocina')).forEach(e => {
            if (e.estado === 'pendiente') ultimo[e.datos.pedido] = e.datos.estado;
        });
        grid.querySelectorAll('[data-comanda]').forEach(tarjeta => {
            const estado = ultimo[tarjeta.dataset.comanda];
            if (estado && !tarjeta.classList.contains('kds-card--por-enviar')) aplicarPendiente(tarjeta, estado);
        });
    }

    document.addEventListener('sin-conexion:cambio', marcarPendientes);
    document.addEventListener('sin-conexion:enviado', refrescar);
    document.addEventListener('sin-conexion:fallido', evento => {
        if (evento.detail.entrada.tipo === 'cocina') {
            Restaurante.notificar(evento.detail.entrada.descripcion + ': ' + evento.detail.entrada.error, 'error', 8000);
        }
    });

    async function cambiarEstado(boton, idComanda, nuevoEstado) {
        boton.disabled = true;
        Restaurante.cargando(boton, true);

        try {
            const op = {
                url: config.urlActualizar + '/' + encodeURIComponent(idComanda),
                metodo: 'PUT',
                cuerpo: { estado: nuevoEstado },
                tipo: 'cocina',
                descripcion: 'Pedido #' + idComanda + ': ' + (nuevoEstado === 'LISTO' ? 'listo' : 'en preparación'),
                datos: { pedido: String(idComanda), estado: nuevoEstado }
            };
            const envio = window.SinConexion ? await SinConexion.enviar(op) : await (async () => {
                const r = await fetch(op.url, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf, 'Accept': 'application/json' },
                    body: JSON.stringify(op.cuerpo)
                });
                return { estado: 'enviado', respuesta: r, resultado: await r.json() };
            })();

            if (envio.estado === 'encolado') {
                const tarjeta = boton.closest('[data-comanda]');
                Restaurante.cargando(boton, false);
                if (tarjeta) aplicarPendiente(tarjeta, nuevoEstado);
                Restaurante.notificar('Sin conexión: el cambio se guardó y se enviará al volver el internet.', 'aviso');
                return;
            }

            const respuesta = envio.respuesta;
            const resultado = envio.resultado;

            if (respuesta.ok && resultado.success) {
                Restaurante.notificar(nuevoEstado === 'LISTO' ? 'Comanda lista para entregar' : 'Preparación iniciada', 'exito');
            } else {
                Restaurante.notificar('Error al actualizar el estado: ' + (resultado.message || 'Error desconocido'), 'error');
            }
        } catch (error) {
            console.error('Error:', error);
            Restaurante.notificar('Ocurrió un error de red al comunicarse con el servidor.', 'error');
        }

        Restaurante.cargando(boton, false);
        boton.disabled = false;
        refrescar();
    }

    window.refrescar = refrescar;
    window.cambiarEstado = cambiarEstado;

    grid.addEventListener('click', evento => {
        const boton = evento.target.closest('[data-cambiar-estado]');
        if (boton && !boton.disabled) cambiarEstado(boton, boton.dataset.id, boton.dataset.cambiarEstado);
    });

    if (actualizar) actualizar.addEventListener('click', refrescar);

    sondeo = iniciarSondeo({
        url: config.urlEstado,
        intervalo: config.intervalo,
        pausar: () => Boolean(grid.querySelector('.kds-btn:disabled')),
        alRecibir: html => {
            grid.innerHTML = html;
            marcarPendientes();
            marcarCambios(firmaAnterior);
            firmaAnterior = firmar();
            hora.textContent = new Date().toLocaleTimeString('es-CR', { hour12: false });
            enVivo.classList.remove('kds-en-vivo--caido');
        },
        alFallar: () => {
            hora.textContent = 'sin conexión, reintentando...';
            enVivo.classList.add('kds-en-vivo--caido');
        }
    });
})();
