/*
 * Ubicación en cascada: país → provincia → cantón → distrito.
 * Usa la API interna /api/ubicaciones. Si el país no tiene división cargada,
 * los tres niveles pasan a ser campos de texto libre.
 */
(function () {
    'use strict';

    var caja = document.querySelector('[data-ubicacion]');
    if (!caja) return;

    var api = caja.getAttribute('data-api');
    var pais = caja.querySelector('[data-pais]');
    var estado = caja.querySelector('[data-estado]');
    var orden = ['provincia', 'canton', 'distrito'];
    var plural = { provincia: 'provincias', canton: 'cantones', distrito: 'distritos' };
    var cache = {};

    function nivel(nombre) {
        var bloque = caja.querySelector('[data-nivel="' + nombre + '"]');
        return {
            bloque: bloque,
            etiqueta: bloque.querySelector('[data-etiqueta]'),
            lista: bloque.querySelector('[data-lista]'),
            libre: bloque.querySelector('[data-libre]')
        };
    }

    function avisar(texto) { estado.textContent = texto || ''; }

    function pedir(ruta) {
        if (cache[ruta]) return Promise.resolve(cache[ruta]);
        return fetch(api + '/' + ruta, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (datos) { cache[ruta] = datos; return datos; });
    }

    function codigo(select) {
        var opcion = select.options[select.selectedIndex];
        return opcion ? opcion.getAttribute('data-codigo') : null;
    }

    // Vacía un nivel y los siguientes; deja el texto de ayuda adecuado
    function limpiarDesde(indice) {
        for (var i = indice; i < orden.length; i++) {
            var n = nivel(orden[i]);
            var anterior = i > 0 ? nivel(orden[i - 1]).etiqueta.textContent.trim().toLowerCase() : '';
            n.lista.innerHTML = '';
            n.lista.add(new Option(i === 0 ? 'Seleccione…' : 'Seleccione primero ' + anterior, ''));
            n.lista.disabled = i > 0;
        }
    }

    function llenar(indice, items) {
        var n = nivel(orden[indice]);
        n.lista.innerHTML = '';
        n.lista.add(new Option('Seleccione…', ''));
        items.forEach(function (item) {
            var opcion = new Option(item.nombre, item.nombre);
            opcion.setAttribute('data-codigo', item.codigo);
            n.lista.add(opcion);
        });
        n.lista.disabled = false;
    }

    // Lista o texto libre según el país
    function modo(conDivision) {
        orden.forEach(function (nombre) {
            var n = nivel(nombre);
            n.lista.classList.toggle('hidden', !conDivision);
            n.libre.classList.toggle('hidden', conDivision);
            n.libre.disabled = conDivision;
            if (conDivision) n.libre.value = '';
            else n.lista.disabled = true;
        });
    }

    function cargar(indice, ruta) {
        var n = nivel(orden[indice]);
        n.lista.disabled = true;
        n.bloque.classList.add('ubicacion__campo--cargando');
        avisar('Cargando ' + plural[orden[indice]] + '…');

        return pedir(ruta)
            .then(function (datos) {
                llenar(indice, datos[plural[orden[indice]]] || []);
                avisar('');
            })
            .catch(function () {
                avisar('No se pudieron cargar los datos. Revise la conexión e intente de nuevo.');
            })
            .finally(function () { n.bloque.classList.remove('ubicacion__campo--cargando'); });
    }

    pais.addEventListener('change', function () {
        var p = pais.value;
        limpiarDesde(0);
        avisar('Cargando…');

        pedir(p + '/provincias')
            .then(function (datos) {
                datos.niveles.forEach(function (texto, i) { nivel(orden[i]).etiqueta.textContent = texto; });
                modo(datos.division);
                if (datos.division) {
                    limpiarDesde(0);
                    llenar(0, datos.provincias);
                    nivel('provincia').lista.focus();
                }
                avisar('');
            })
            .catch(function () {
                modo(false);
                avisar('No se pudo cargar la división de este país: escriba los datos a mano.');
            });
    });

    nivel('provincia').lista.addEventListener('change', function () {
        limpiarDesde(1);
        var prov = codigo(this);
        if (prov) cargar(1, pais.value + '/provincias/' + encodeURIComponent(prov) + '/cantones');
    });

    nivel('canton').lista.addEventListener('change', function () {
        limpiarDesde(2);
        var prov = codigo(nivel('provincia').lista);
        var cant = codigo(this);
        if (prov && cant) {
            cargar(2, pais.value + '/provincias/' + encodeURIComponent(prov) + '/cantones/' + encodeURIComponent(cant) + '/distritos');
        }
    });
})();
