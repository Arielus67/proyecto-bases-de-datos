// Gráficas del panel de la consola (Chart.js). Una sola serie por gráfica, en el verde de acción;
// rejilla tenue, líneas de 2 px, barras con el extremo redondeado y tooltip al pasar el cursor.
// Los datos vienen del servidor en <script type="application/json" id="datos-graficas">.
(function () {
    'use strict';

    var fuente = document.getElementById('datos-graficas');
    if (!fuente || typeof window.Chart === 'undefined') return;

    var datos = JSON.parse(fuente.textContent);
    var estilo = getComputedStyle(document.documentElement);
    var color = function (nombre, defecto) { return (estilo.getPropertyValue(nombre) || defecto).trim(); };
    var accion = color('--accion', '#077a56');
    var tinta = color('--tinta-suave', '#3f5a58');
    var rejilla = color('--borde', '#dde6e3');
    // Cifras al estilo de Costa Rica (₡12 900), con el símbolo de la moneda de los planes
    var numeroDinero = new Intl.NumberFormat('es-CR', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    var dinero = { format: function (v) { return (datos.simbolo || '₡') + numeroDinero.format(v).replace(/\s/g, ' '); } };
    var entero = new Intl.NumberFormat('es');

    Chart.defaults.font.family = '"Schibsted Grotesk", system-ui, sans-serif';
    Chart.defaults.font.size = 12;
    Chart.defaults.color = tinta;
    Chart.defaults.animation = false;

    var ejes = function (horizontal, formato) {
        var valor = {
            beginAtZero: true,
            grid: { color: rejilla, drawTicks: false },
            border: { display: false },
            ticks: { precision: 0, padding: 8, callback: function (v) { return formato(v); } }
        };
        var categoria = { grid: { display: false }, border: { color: rejilla }, ticks: { padding: 6, autoSkip: true, maxRotation: 0 } };
        return horizontal ? { x: valor, y: categoria } : { x: categoria, y: valor };
    };

    var opciones = function (tipo, formato, horizontal) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: horizontal ? 'y' : 'x',
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#0c2f2e',
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: false,
                    callbacks: { label: function (c) { return formato(horizontal ? c.parsed.x : c.parsed.y); } }
                }
            },
            scales: ejes(horizontal, formato)
        };
    };

    var definiciones = {
        restaurantes: { tipo: 'line', formato: function (v) { return entero.format(v); } },
        usuarios: { tipo: 'line', formato: function (v) { return entero.format(v); } },
        ingresos: { tipo: 'bar', formato: function (v) { return dinero.format(v); } },
        actividad: { tipo: 'bar', formato: function (v) { return entero.format(v); } },
        situacion: { tipo: 'bar', formato: function (v) { return entero.format(v); }, horizontal: true }
    };

    document.querySelectorAll('canvas[data-grafica]').forEach(function (lienzo) {
        var clave = lienzo.getAttribute('data-grafica');
        var def = definiciones[clave];
        var serie = datos[clave];
        if (!def || !serie) return;

        var conjunto = def.tipo === 'line'
            ? { data: serie.valores, borderColor: accion, backgroundColor: accion, borderWidth: 2, tension: 0, pointRadius: 0, pointHoverRadius: 5, pointHoverBorderWidth: 2, pointHoverBorderColor: '#ffffff', fill: false }
            : { data: serie.valores, backgroundColor: accion, hoverBackgroundColor: '#05613f', borderRadius: 4, borderSkipped: 'start', maxBarThickness: def.horizontal ? 22 : 28, categoryPercentage: 0.8 };

        new Chart(lienzo, { type: def.tipo, data: { labels: serie.etiquetas, datasets: [conjunto] }, options: opciones(def.tipo, def.formato, def.horizontal) });
    });
})();
