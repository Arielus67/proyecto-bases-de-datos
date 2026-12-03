(function () {
    const impresora = document.getElementById('impresora');
    const ticket = document.getElementById('ticket');
    const estado = document.getElementById('impresora-estado');
    const botonImprimir = document.getElementById('imprimir-ticket');
    const autoImprimir = document.body.dataset.imprimir === '1';
    const sinMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (!impresora || !ticket) return;

    // Largo del papel = largo del ticket (impreso tiene las mismas medidas que en pantalla),
    // más 2 mm de margen para el corte.
    const ancho = document.body.classList.contains('ticket-58') ? 58 : 80;
    const hoja = Array.from(document.styleSheets).find(h => (h.href || '').indexOf('/css/modulos/ticket.css') !== -1);
    let reglaLargo = -1;

    function ajustarLargoDelPapel() {
        if (!hoja) return;
        const largo = Math.max(60, Math.ceil(ticket.offsetHeight * 25.4 / 96) + 2);
        try {
            if (reglaLargo >= 0) hoja.deleteRule(reglaLargo);
            reglaLargo = hoja.insertRule('@page ticket' + ancho + ' { size: ' + ancho + 'mm ' + largo + 'mm; margin: 0; }', hoja.cssRules.length);
        } catch (e) {
            // Sin acceso a la hoja queda el largo de respaldo del CSS
        }
    }

    ajustarLargoDelPapel();
    window.addEventListener('beforeprint', ajustarLargoDelPapel);

    // Impresora térmica elegida en este dispositivo (Bluetooth, USB o puerto serie); si no hay,
    // el diálogo de impresión del sistema (AirPrint, impresoras de red, cualquier navegador)
    const datosTermicos = (() => {
        const nodo = document.getElementById('ticket-termico');
        try { return nodo ? JSON.parse(nodo.textContent) : null; } catch (e) { return null; }
    })();

    async function imprimirTicket() {
        if (datosTermicos && window.ImpresoraTermica && ImpresoraTermica.configurada()) {
            const anterior = estado.textContent;
            estado.textContent = 'Enviando a ' + (ImpresoraTermica.configuracion().nombre || 'la impresora') + '…';
            let directa = false;
            try {
                directa = await ImpresoraTermica.imprimir(datosTermicos);
            } catch (error) {
                estado.textContent = anterior;
                const mensaje = 'No se pudo imprimir: ' + (error.message || 'la impresora no respondió') + ' Toque «Imprimir» para reintentar o cambie la impresora.';
                if (window.Restaurante && typeof Restaurante.notificar === 'function') Restaurante.notificar(mensaje, 'error', 8000);
                else estado.textContent = mensaje;
                return;
            }
            if (directa) {
                estado.textContent = 'Ticket enviado a la impresora';
                // Recién cobrado: la animación termina sin abrir además el diálogo del sistema
                if (impresora.dataset.fase !== 'reimpresion') terminar(false);
                return;
            }
            estado.textContent = anterior;
        }
        window.print();
    }

    if (botonImprimir) botonImprimir.addEventListener('click', imprimirTicket);

    function cambiarFase(fase) {
        if (impresora.dataset.fase === fase) return;
        impresora.dataset.fase = fase;
        estado.textContent = estado.dataset[fase] || estado.textContent;
        estado.style.animation = 'none';
        void estado.offsetWidth;
        estado.style.animation = '';
    }

    if (impresora.dataset.fase !== 'preparando') {
        if (autoImprimir) window.addEventListener('load', imprimirTicket);
        return;
    }

    const url = new URL(window.location.href);
    url.searchParams.delete('nuevo');
    window.history.replaceState(null, '', url.toString());

    let terminado = false;

    function terminar(imprimirAlTerminar = true) {
        if (terminado) return;
        terminado = true;
        cambiarFase('completo');
        if (autoImprimir && imprimirAlTerminar !== false) setTimeout(imprimirTicket, 450);
    }

    window.addEventListener('beforeprint', terminar);

    if (sinMovimiento) {
        terminar();
        return;
    }

    const duracion = Math.round(Math.min(2800, Math.max(1400, ticket.offsetHeight * 2.6)));
    ticket.style.setProperty('--duracion-impresion', duracion + 'ms');

    ticket.addEventListener('animationend', evento => {
        if (evento.target === ticket && evento.animationName === 'salida-papel') setTimeout(terminar, 120);
    });

    setTimeout(() => cambiarFase('imprimiendo'), 750);
    setTimeout(terminar, duracion + 2200);
})();
