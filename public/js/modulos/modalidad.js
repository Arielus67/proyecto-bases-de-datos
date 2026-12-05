/*
 * Modalidad de servicio: el resumen «Así trabajará su personal» sigue lo que se va eligiendo,
 * y en una soda o cafetería la venta rápida queda marcada (siempre está activa).
 */
(function () {
    'use strict';

    const formulario = document.getElementById('mod-form');
    const resumen = document.getElementById('mod-resumen');
    const ventaRapida = document.getElementById('mod-venta-rapida');
    if (!formulario || !resumen) return;

    const valor = nombre => (formulario.querySelector('input[name="' + nombre + '"]:checked') || {}).value;
    let ventaElegida = ventaRapida.checked;

    const textos = {
        mesero: (op) => op === 'MOSTRADOR'
            ? 'No usan el sistema: no hay mesas.'
            : 'Toman los pedidos en la mesa con el celular o la tablet.',
        cocina: (op, co) => ({
            PANTALLA: 'Ve los pedidos en la pantalla y los marca listos.',
            COMANDERA: 'Recibe cada pedido impreso; la caja cobra sin esperar a que lo marque listo.',
            SIN_COCINA: 'No recibe pedidos: todo se entrega al momento.',
        })[co],
        caja: (op, co, venta) => op === 'MOSTRADOR'
            ? 'Marca lo que se vendió y cobra al instante, con número de orden.'
            : 'Cobra las cuentas de las mesas' + (venta ? ' y vende para llevar.' : '.'),
        servicio: (op, co, venta) => op === 'MOSTRADOR'
            ? 'No se cobra.'
            : 'Se cobra en las mesas' + (venta ? '; no en las ventas para llevar.' : '.'),
    };

    function actualizar() {
        const operacion = valor('modo_operacion');
        const cocina = valor('modo_cocina');
        const mostrador = operacion === 'MOSTRADOR';

        // En mostrador la venta rápida es obligatoria; al volver a restaurante se recupera lo elegido
        ventaRapida.disabled = mostrador;
        ventaRapida.checked = mostrador || ventaElegida;

        resumen.querySelectorAll('[data-rol]').forEach(fila => {
            fila.querySelector('dd').textContent = textos[fila.dataset.rol](operacion, cocina, ventaRapida.checked);
        });
        formulario.dataset.cocina = cocina || '';
    }

    ventaRapida.addEventListener('change', () => { ventaElegida = ventaRapida.checked; actualizar(); });
    formulario.addEventListener('change', actualizar);
    // Una casilla deshabilitada no se envía: en mostrador se manda igual
    formulario.addEventListener('submit', () => { ventaRapida.disabled = false; });
    actualizar();
})();
