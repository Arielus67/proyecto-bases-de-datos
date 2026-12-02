/*
 * Buscador del catálogo CABYS (formulario de productos). Consulta /api/cabys, que a su vez
 * consulta el catálogo público de Hacienda, y al elegir un resultado llena el campo «cabys».
 * Sin JavaScript el campo se puede escribir a mano.
 */
(function () {
    'use strict';

    var caja = document.querySelector('[data-cabys]');
    if (!caja) return;

    var api = caja.getAttribute('data-api');
    var campo = document.getElementById('cabys');
    var texto = caja.querySelector('[data-cabys-texto]');
    var boton = caja.querySelector('[data-cabys-buscar]');
    var lista = caja.querySelector('[data-cabys-lista]');
    var estado = caja.querySelector('[data-cabys-estado]');
    var nombre = document.getElementById('nombre_producto');

    caja.hidden = false;

    function avisar(mensaje) { estado.textContent = mensaje || ''; }

    function limpiar() {
        while (lista.firstChild) lista.removeChild(lista.firstChild);
    }

    function elegir(resultado) {
        campo.value = resultado.codigo;
        campo.dispatchEvent(new Event('change', { bubbles: true }));
        limpiar();
        avisar('Código ' + resultado.codigo + ' elegido: ' + resultado.descripcion + '.');
        campo.focus();
    }

    function mostrar(resultados) {
        limpiar();

        if (!resultados.length) {
            avisar('Sin resultados. Pruebe con otras palabras (por ejemplo «servicio de restaurante» o «bebidas»).');
            return;
        }

        resultados.forEach(function (r) {
            var item = document.createElement('li');
            var opcion = document.createElement('button');
            opcion.type = 'button';
            opcion.className = 'cabys-opcion';

            var codigo = document.createElement('span');
            codigo.className = 'cabys-opcion__codigo';
            codigo.textContent = r.codigo;

            var descripcion = document.createElement('span');
            descripcion.textContent = r.descripcion + (r.impuesto !== null && r.impuesto !== undefined ? ' · IVA ' + r.impuesto + ' %' : '');

            opcion.appendChild(codigo);
            opcion.appendChild(descripcion);
            opcion.addEventListener('click', function () { elegir(r); });
            item.appendChild(opcion);
            lista.appendChild(item);
        });

        avisar(resultados.length + ' resultado(s). Elija el que describe el producto.');
    }

    function buscar() {
        var q = texto.value.trim();

        if (q.length < 3) {
            avisar('Escriba al menos 3 letras.');
            texto.focus();
            return;
        }

        boton.disabled = true;
        avisar('Buscando en el catálogo de Hacienda…');

        fetch(api + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) {
                return r.json().then(function (datos) {
                    if (!r.ok) throw new Error(datos.error || 'No se pudo consultar el catálogo.');
                    return datos;
                });
            })
            .then(function (datos) { mostrar(datos.resultados || []); })
            .catch(function (e) { limpiar(); avisar(e.message); })
            .then(function () { boton.disabled = false; });
    }

    boton.addEventListener('click', buscar);
    texto.addEventListener('keydown', function (e) {
        // Enter busca en lugar de enviar el formulario del producto
        if (e.key === 'Enter') {
            e.preventDefault();
            buscar();
        }
    });

    // Sugerencia inicial: el nombre del producto
    if (!texto.value && nombre && nombre.value) texto.value = nombre.value;
})();
