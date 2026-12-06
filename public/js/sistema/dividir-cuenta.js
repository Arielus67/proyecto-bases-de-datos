/*
 * Dividir la cuenta entre varias personas (caja y venta rápida).
 *
 *   DividirCuenta.abrir({ total, subtotal, items: [{ nombre, cantidad, precio }], alAplicar(partes) })
 *
 * Reparte el total ya calculado (con descuento, IVA y servicio) en partes iguales o según los
 * productos de cada persona; lo que nadie tomó se reparte entre todos. Devuelve
 * [{ etiqueta: 'Persona 1', monto }] y las partes suman exactamente el total. Cada parte se cobra
 * luego como un pago con su propio método, en una sola factura.
 */
(function () {
    'use strict';

    const MAX_PERSONAS = 20;
    const MAX_UNIDADES = 30; // más unidades de un producto se asignan como una sola línea
    const r2 = n => Math.round((Number(n) + Number.EPSILON) * 100) / 100;
    const crc = n => (window.Restaurante && Restaurante.dinero ? Restaurante.dinero(r2(n)) : '₡' + r2(n).toFixed(2));

    function crear(etiqueta, clase, texto) {
        const nodo = document.createElement(etiqueta);
        if (clase) nodo.className = clase;
        if (texto !== undefined) nodo.textContent = texto;
        return nodo;
    }

    function icono(nombre) {
        const i = crear('i', 'ti ' + nombre);
        i.setAttribute('aria-hidden', 'true');
        return i;
    }

    /** Montos redondeados que suman exactamente el total: la diferencia va a la parte mayor. */
    function cuadrar(crudos, total) {
        const partes = crudos.map(r2);
        const diferencia = r2(total - partes.reduce((s, p) => s + p, 0));
        if (diferencia !== 0 && partes.length) {
            const mayor = partes.indexOf(Math.max(...partes));
            partes[mayor] = r2(partes[mayor] + diferencia);
        }
        return partes;
    }

    /** Cálculo puro (también se usa en las pruebas). asignaciones[i] = persona (0..n-1) o null = entre todos. */
    function calcular({ total, subtotal, unidades, asignaciones, personas, modo }) {
        if (modo === 'iguales' || !unidades.length || subtotal <= 0) {
            return cuadrar(new Array(personas).fill(total / personas), total);
        }
        const factor = total / subtotal;
        const propio = new Array(personas).fill(0);
        let compartido = 0;
        unidades.forEach((u, i) => {
            const quien = asignaciones[i];
            if (quien === null || quien === undefined || quien >= personas) compartido += u.precio;
            else propio[quien] += u.precio;
        });
        return cuadrar(propio.map(p => (p + compartido / personas) * factor), total);
    }

    function unidadesDe(items) {
        const unidades = [];
        (items || []).forEach(item => {
            const cantidad = Math.max(1, Math.round(Number(item.cantidad) || 1));
            const precio = Number(item.precio) || 0;
            if (cantidad > MAX_UNIDADES) {
                unidades.push({ nombre: cantidad + ' × ' + item.nombre, precio: r2(precio * cantidad) });
                return;
            }
            for (let n = 1; n <= cantidad; n++) {
                unidades.push({ nombre: item.nombre + (cantidad > 1 ? ' (' + n + ' de ' + cantidad + ')' : ''), precio });
            }
        });
        return unidades;
    }

    let dialogo = null;

    function abrir(opciones) {
        const total = r2(opciones.total);
        const subtotal = r2(opciones.subtotal);
        const unidades = unidadesDe(opciones.items);
        const asignaciones = unidades.map(() => null);
        let personas = 2;
        let modo = 'iguales';

        if (dialogo) dialogo.remove();
        dialogo = crear('dialog', 'dividir');
        dialogo.setAttribute('aria-labelledby', 'dividir-titulo');

        const cabeza = crear('header', 'dividir__cabeza');
        const titulo = crear('h2', 'dividir__titulo', 'Dividir la cuenta');
        titulo.id = 'dividir-titulo';
        const cerrar = crear('button', 'dividir__cerrar');
        cerrar.type = 'button';
        cerrar.setAttribute('aria-label', 'Cerrar sin dividir');
        cerrar.append(icono('ti-x'));
        cerrar.addEventListener('click', () => dialogo.close());
        cabeza.append(titulo, cerrar);

        const resumen = crear('p', 'dividir__resumen');
        resumen.append('Total de la cuenta ', crear('strong', 'num', crc(total)));

        // Modo
        const modos = crear('div', 'dividir__modos');
        modos.setAttribute('role', 'radiogroup');
        modos.setAttribute('aria-label', 'Cómo dividir');
        const botonModo = (valor, texto, ic) => {
            const b = crear('button', 'dividir__modo');
            b.type = 'button';
            b.setAttribute('role', 'radio');
            b.dataset.modo = valor;
            b.append(icono(ic), crear('span', '', texto));
            b.addEventListener('click', () => { modo = valor; dibujar(); });
            return b;
        };
        modos.append(botonModo('iguales', 'Partes iguales', 'ti-equal'), botonModo('productos', 'Por productos', 'ti-list-check'));
        if (!unidades.length) modos.lastChild.disabled = true;

        // Personas
        const filaPersonas = crear('div', 'dividir__personas');
        const etiquetaPersonas = crear('span', 'dividir__etiqueta', 'Personas');
        etiquetaPersonas.id = 'dividir-personas';
        const contador = crear('div', 'dividir__contador');
        contador.setAttribute('role', 'group');
        contador.setAttribute('aria-labelledby', 'dividir-personas');
        const menos = crear('button', 'dividir__paso');
        menos.type = 'button';
        menos.setAttribute('aria-label', 'Una persona menos');
        menos.append(icono('ti-minus'));
        const numero = crear('output', 'dividir__numero num');
        numero.setAttribute('aria-live', 'polite');
        const mas = crear('button', 'dividir__paso');
        mas.type = 'button';
        mas.setAttribute('aria-label', 'Una persona más');
        mas.append(icono('ti-plus'));
        menos.addEventListener('click', () => { personas = Math.max(2, personas - 1); dibujar(); });
        mas.addEventListener('click', () => { personas = Math.min(MAX_PERSONAS, personas + 1); dibujar(); });
        contador.append(menos, numero, mas);
        filaPersonas.append(etiquetaPersonas, contador);

        // Productos (modo por productos)
        const productos = crear('div', 'dividir__productos');
        const ayuda = crear('p', 'dividir__ayuda', 'Toque de quién es cada producto. Lo que quede en «Todos» se reparte entre todos.');
        const lista = crear('ul', 'dividir__lista');
        productos.append(ayuda, lista);

        // Resultado
        const partesLista = crear('ol', 'dividir__partes');
        partesLista.setAttribute('aria-label', 'Lo que paga cada persona');

        const pie = crear('footer', 'dividir__pie');
        const cancelar = crear('button', 'dividir__boton', 'Cancelar');
        cancelar.type = 'button';
        cancelar.addEventListener('click', () => dialogo.close());
        const aplicar = crear('button', 'dividir__boton dividir__boton--principal');
        aplicar.type = 'button';
        pie.append(cancelar, aplicar);

        const cuerpo = crear('div', 'dividir__cuerpo');
        cuerpo.append(resumen, modos, filaPersonas, productos, partesLista);
        dialogo.append(cabeza, cuerpo, pie);
        document.body.append(dialogo);

        let montos = [];

        function dibujar() {
            modos.querySelectorAll('[data-modo]').forEach(b => {
                const activo = b.dataset.modo === modo;
                b.classList.toggle('activo', activo);
                b.setAttribute('aria-checked', activo ? 'true' : 'false');
            });
            numero.textContent = String(personas);
            menos.disabled = personas <= 2;
            mas.disabled = personas >= MAX_PERSONAS;
            productos.hidden = modo !== 'productos';

            if (modo === 'productos') {
                lista.replaceChildren(...unidades.map((u, i) => {
                    if (asignaciones[i] !== null && asignaciones[i] >= personas) asignaciones[i] = null;
                    const li = crear('li', 'dividir__producto');
                    const nombre = crear('span', 'dividir__producto-nombre', u.nombre);
                    const precio = crear('span', 'dividir__producto-precio num', crc(u.precio));
                    const quienes = crear('div', 'dividir__quienes');
                    quienes.setAttribute('role', 'radiogroup');
                    quienes.setAttribute('aria-label', 'Quién paga ' + u.nombre);
                    const opcion = (valor, texto, etiqueta) => {
                        const b = crear('button', 'dividir__quien' + (asignaciones[i] === valor ? ' activo' : ''), texto);
                        b.type = 'button';
                        b.setAttribute('role', 'radio');
                        b.setAttribute('aria-checked', asignaciones[i] === valor ? 'true' : 'false');
                        b.setAttribute('aria-label', etiqueta);
                        b.addEventListener('click', () => { asignaciones[i] = valor; dibujar(); });
                        return b;
                    };
                    quienes.append(opcion(null, 'Todos', 'Entre todos'));
                    for (let p = 0; p < personas; p++) quienes.append(opcion(p, String(p + 1), 'Persona ' + (p + 1)));
                    li.append(nombre, precio, quienes);
                    return li;
                }));
            }

            montos = calcular({ total, subtotal, unidades, asignaciones, personas, modo });
            partesLista.replaceChildren(...montos.map((monto, p) => {
                const li = crear('li', 'dividir__parte');
                li.append(crear('span', '', 'Persona ' + (p + 1)), crear('span', 'num', crc(monto)));
                return li;
            }));
            aplicar.textContent = 'Cobrar en ' + personas + ' pagos';
        }

        aplicar.addEventListener('click', () => {
            const partes = montos.map((monto, p) => ({ etiqueta: 'Persona ' + (p + 1), monto }));
            dialogo.close();
            if (typeof opciones.alAplicar === 'function') opciones.alAplicar(partes);
        });

        dialogo.addEventListener('close', () => {
            dialogo.remove();
            dialogo = null;
            if (opciones.devolverFoco && opciones.devolverFoco.focus) opciones.devolverFoco.focus();
        });

        dibujar();
        dialogo.showModal();
        aplicar.focus();
    }

    const api = { abrir, calcular, unidadesDe };
    if (typeof window !== 'undefined') window.DividirCuenta = api;
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
})();
