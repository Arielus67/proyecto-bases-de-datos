/*
 * Cliente del cobro en la caja: buscar por nombre o cédula, o registrar uno nuevo llenando el
 * nombre con la cédula (padrón del Registro Civil, vía /caja/clientes/padron). El cliente elegido
 * queda en el campo oculto #cobro-cliente, que es el que envía caja.js al cobrar.
 */
(function () {
    'use strict';

    var caja = document.querySelector('[data-cliente-caja]');
    if (!caja) return;

    // La caja usa la plantilla operativa, sin <meta name="csrf-token">: el token viene en el componente
    var csrf = caja.dataset.csrf || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var id = document.getElementById('cobro-cliente');
    var $ = function (sel) { return caja.querySelector(sel); };
    var texto = $('[data-texto]');
    var lista = $('[data-lista]');
    var estado = $('[data-estado]');
    var buscador = $('[data-buscador]');
    var elegido = $('[data-elegido]');
    var nuevo = $('[data-nuevo]');
    var campo = function (nombre) { return $('[data-campo="' + nombre + '"]'); };
    var temporizador = null;
    var ultimaBusqueda = '';

    function avisar(mensaje, error) {
        estado.textContent = mensaje || '';
        estado.classList.toggle('cliente-caja__estado--error', Boolean(error));
    }

    function limpiarLista() {
        while (lista.firstChild) lista.removeChild(lista.firstChild);
    }

    function pedir(url, opciones) {
        opciones = opciones || {};
        opciones.credentials = 'same-origin';
        opciones.headers = Object.assign({ Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, opciones.headers || {});

        return fetch(url, opciones).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (datos) {
                if (!r.ok) {
                    var detalle = datos.errors ? Object.values(datos.errors)[0][0] : null;
                    var error = new Error(detalle || datos.error || datos.message || 'No se pudo completar la operación.');
                    error.estado = r.status;
                    throw error;
                }
                return datos;
            });
        });
    }

    function elegir(cliente) {
        id.value = cliente.id;
        $('[data-elegido-nombre]').textContent = cliente.nombre;
        var detalle = [cliente.cedula ? 'Céd. ' + cliente.cedula : null, cliente.correo || 'sin correo'].filter(Boolean).join(' · ');
        $('[data-elegido-detalle]').textContent = detalle;
        elegido.hidden = false;
        buscador.hidden = true;
        nuevo.hidden = true;
        limpiarLista();
        avisar(cliente.correo ? 'Se emitirá factura electrónica a nombre del cliente.' : 'El cliente no tiene correo: la factura no se le enviará por correo.');
    }

    function quitar() {
        id.value = '';
        elegido.hidden = true;
        nuevo.hidden = true;
        buscador.hidden = false;
        texto.value = '';
        ultimaBusqueda = '';
        limpiarLista();
        avisar('');
    }

    function mostrar(resultados) {
        limpiarLista();

        if (!resultados.length) {
            avisar('No se encontró ningún cliente. Puede registrarlo como nuevo.');
            return;
        }

        resultados.forEach(function (c) {
            var item = document.createElement('li');
            var boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'cliente-caja__opcion';

            var nombre = document.createElement('strong');
            nombre.textContent = c.nombre;
            var detalle = document.createElement('span');
            detalle.className = 'gris';
            detalle.textContent = [c.cedula ? 'Céd. ' + c.cedula : null, c.correo].filter(Boolean).join(' · ');

            boton.appendChild(nombre);
            boton.appendChild(detalle);
            boton.addEventListener('click', function () { elegir(c); });
            item.appendChild(boton);
            lista.appendChild(item);
        });

        avisar(resultados.length === 1 ? '1 cliente encontrado.' : resultados.length + ' clientes encontrados.');
    }

    function buscar() {
        var q = texto.value.trim();

        if (q.length < 3) {
            limpiarLista();
            avisar(q.length ? 'Escriba al menos 3 letras o la cédula.' : '');
            return;
        }
        if (q === ultimaBusqueda) return;
        ultimaBusqueda = q;

        avisar('Buscando…');
        pedir(caja.dataset.buscar + '?q=' + encodeURIComponent(q))
            .then(function (datos) {
                if (texto.value.trim() === q) mostrar(datos.resultados || []);
            })
            .catch(function (e) { ultimaBusqueda = ''; avisar(e.message, true); });
    }

    function abrirNuevo() {
        buscador.hidden = true;
        nuevo.hidden = false;
        limpiarLista();
        ['cedula', 'nombre', 'apellido', 'correo', 'telefono'].forEach(function (n) { campo(n).value = ''; });
        campo('acepta_privacidad').checked = false;

        // Si buscó una cédula, se pasa al formulario
        var q = texto.value.replace(/[\s.-]/g, '');
        if (/^\d{9,12}$/.test(q)) {
            campo('cedula').value = q;
            consultar();
        } else {
            avisar('Escriba la cédula y pulse «Consultar» para traer el nombre del padrón.');
            campo('cedula').focus();
        }
    }

    function cerrarNuevo() {
        nuevo.hidden = true;
        buscador.hidden = false;
        avisar('');
        texto.focus();
    }

    function consultar() {
        var cedula = campo('cedula').value.replace(/[\s.-]/g, '');
        var boton = $('[data-consultar]');

        if (!/^\d{9,12}$/.test(cedula)) {
            avisar('La cédula debe tener entre 9 y 12 dígitos, sin guiones.', true);
            campo('cedula').focus();
            return;
        }

        boton.disabled = true;
        avisar('Consultando el padrón…');

        pedir(caja.dataset.padron.replace('__CEDULA__', encodeURIComponent(cedula)))
            .then(function (datos) {
                if (datos.registrado) {
                    elegir(datos.registrado);
                    avisar('Ese cliente ya estaba registrado; se eligió.');
                    return;
                }
                var p = datos.padron;
                campo('cedula').value = p.cedula;
                campo('nombre').value = p.nombre;
                campo('apellido').value = p.apellido;
                avisar(p.completo + ' (' + p.fuente + '). Revise los datos, agregue el correo y guarde.');
                campo('correo').focus();
            })
            .catch(function (e) {
                avisar(e.message, true);
                campo('nombre').focus();
            })
            .then(function () { boton.disabled = false; });
    }

    function guardar() {
        var boton = $('[data-guardar]');
        var cuerpo = {
            cedula: campo('cedula').value.trim(),
            nombre: campo('nombre').value.trim(),
            apellido: campo('apellido').value.trim(),
            correo: campo('correo').value.trim() || null,
            telefono: campo('telefono').value.trim() || null,
            acepta_privacidad: campo('acepta_privacidad').checked
        };

        if (!cuerpo.cedula || !cuerpo.nombre || !cuerpo.apellido) {
            avisar('Cédula, nombre y apellidos son obligatorios.', true);
            return;
        }

        boton.disabled = true;
        avisar('Guardando…');

        pedir(caja.dataset.crear, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(cuerpo)
        })
            .then(function (datos) { elegir(datos.cliente); avisar('Cliente registrado y elegido para este cobro.'); })
            .catch(function (e) { avisar(e.message, true); })
            .then(function () { boton.disabled = false; });
    }

    texto.addEventListener('input', function () {
        clearTimeout(temporizador);
        temporizador = setTimeout(buscar, 350);
    });
    texto.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); clearTimeout(temporizador); ultimaBusqueda = ''; buscar(); }
    });
    $('[data-buscar]').addEventListener('click', function () { ultimaBusqueda = ''; buscar(); });
    $('[data-abrir-nuevo]').addEventListener('click', abrirNuevo);
    $('[data-cancelar]').addEventListener('click', cerrarNuevo);
    $('[data-consultar]').addEventListener('click', consultar);
    $('[data-guardar]').addEventListener('click', guardar);
    $('[data-quitar]').addEventListener('click', quitar);
    campo('cedula').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); consultar(); }
    });

    // Al cambiar de pedido el cliente se reinicia
    var grilla = document.getElementById('caja-grid');
    if (grilla) {
        grilla.addEventListener('click', function (e) {
            if (e.target.closest('.pedido-card')) quitar();
        });
    }
})();
