// Página comercial: «Arme su equipo», selector mensual/anual y barra fija en celulares.
// Los planes y precios vienen del servidor (config/planes.php); aquí solo se muestran.
document.addEventListener('DOMContentLoaded', function () {
    iniciarArmador();
    iniciarPeriodo();
    iniciarBarraMovil();
});

function formatearPrecio(valor) {
    var redondo = Math.round(valor * 100) / 100;
    var decimales = redondo % 1 === 0 ? 0 : 2;
    return redondo.toLocaleString('en-US', { minimumFractionDigits: decimales, maximumFractionDigits: decimales });
}

// Mismo criterio que la vista: el plan más económico para el equipo (mensual + usuarios extra);
// en empate gana el plan mayor, que trae más funciones por el mismo precio.
function recomendar(planes, equipo) {
    var mejor = null;
    planes.forEach(function (plan) {
        var faltan = 0;
        Object.keys(equipo).forEach(function (rol) {
            faltan += Math.max(0, equipo[rol] - (plan.usuarios[rol] || 0));
        });
        var costo = plan.mensual + faltan * plan.extra;
        if (!mejor || costo <= mejor.costo) {
            mejor = { plan: plan, faltan: faltan, costo: costo };
        }
    });
    return mejor;
}

function iniciarArmador() {
    var armador = document.getElementById('armador');
    if (!armador) {
        return;
    }

    var planes = JSON.parse(armador.getAttribute('data-planes') || '[]');
    var simbolo = armador.getAttribute('data-simbolo') || '$';
    var iva = parseFloat(armador.getAttribute('data-iva')) || 0;
    var resultado = armador.querySelector('.armador__resultado');
    var campo = function (nombre) { return armador.querySelector('[data-resultado="' + nombre + '"]'); };
    var contadores = Array.prototype.slice.call(armador.querySelectorAll('.contador'));
    var anterior = null;

    function leer(entrada) {
        var valor = parseInt(entrada.value, 10);
        var maximo = parseInt(entrada.max, 10) || 40;
        if (isNaN(valor) || valor < 0) {
            valor = 0;
        }
        return Math.min(valor, maximo);
    }

    function actualizar() {
        var equipo = {};
        contadores.forEach(function (contador) {
            equipo[contador.getAttribute('data-rol')] = leer(contador.querySelector('input'));
        });

        var mejor = recomendar(planes, equipo);
        if (!mejor) {
            return;
        }

        contadores.forEach(function (contador) {
            var rol = contador.getAttribute('data-rol');
            var entrada = contador.querySelector('input');
            var incluidos = mejor.plan.usuarios[rol] || 0;
            contador.querySelector('[data-paso="-1"]').disabled = equipo[rol] <= 0;
            contador.querySelector('[data-paso="1"]').disabled = equipo[rol] >= (parseInt(entrada.max, 10) || 40);
            contador.querySelectorAll('.pieza').forEach(function (pieza, i) {
                var n = i + 1;
                pieza.classList.toggle('pieza--llena', n <= equipo[rol] && n <= incluidos);
                pieza.classList.toggle('pieza--extra', n <= equipo[rol] && n > incluidos);
            });
        });

        campo('plan').textContent = mejor.plan.nombre;
        campo('nombre').textContent = mejor.plan.nombre;
        campo('precio').textContent = simbolo + formatearPrecio(mejor.costo);
        campo('enlace').setAttribute('href', '#plan-' + mejor.plan.clave);
        campo('detalle').textContent = (mejor.faltan > 0
            ? simbolo + formatearPrecio(mejor.plan.mensual) + ' del plan + ' + mejor.faltan + (mejor.faltan === 1 ? ' usuario extra' : ' usuarios extra') + ' de ' + simbolo + formatearPrecio(mejor.plan.extra) + '.'
            : 'Todo su equipo cabe en el plan, sin usuarios extra.')
            + ' Con IVA: ' + simbolo + formatearPrecio(mejor.costo * (1 + iva / 100)) + '.';

        // Si el plan siguiente cuesta casi lo mismo (hasta 20 % más), se ofrece con la diferencia exacta
        var alternativa = campo('alternativa');
        if (alternativa) {
            var siguiente = null;
            var indice = planes.indexOf(mejor.plan);
            planes.slice(indice + 1).forEach(function (plan) {
                var otro = recomendar([plan], equipo);
                if (!siguiente || otro.costo < siguiente.costo) {
                    siguiente = otro;
                }
            });
            var diferencia = siguiente ? siguiente.costo - mejor.costo : Infinity;
            alternativa.textContent = '';
            if (diferencia > 0 && diferencia <= mejor.costo * 0.2) {
                alternativa.textContent = 'Por ' + simbolo + formatearPrecio(diferencia) + ' más al mes, el plan ' + siguiente.plan.nombre + ' cubre a su equipo y suma más funciones.';
            }
        }

        var clave = mejor.plan.clave + ':' + mejor.costo;
        if (anterior !== null && clave !== anterior) {
            resultado.classList.remove('es-nuevo');
            void resultado.offsetWidth;
            resultado.classList.add('es-nuevo');
        }
        anterior = clave;
    }

    contadores.forEach(function (contador) {
        var entrada = contador.querySelector('input');
        contador.querySelectorAll('[data-paso]').forEach(function (boton) {
            boton.addEventListener('click', function () {
                entrada.value = Math.max(0, leer(entrada) + parseInt(boton.getAttribute('data-paso'), 10));
                actualizar();
            });
        });
        entrada.addEventListener('input', actualizar);
        entrada.addEventListener('change', function () {
            entrada.value = leer(entrada);
            actualizar();
        });
    });

    // Enviar el formulario (Enter) solo lleva a los planes
    armador.addEventListener('submit', function (evento) {
        evento.preventDefault();
        window.location.hash = campo('enlace').getAttribute('href');
    });

    actualizar();
}

function iniciarPeriodo() {
    var seccion = document.querySelector('.planes');
    var anuncio = document.getElementById('anuncio-periodo');
    if (!seccion) {
        return;
    }

    // El cambio de precios lo hace el CSS (:has); la clase respalda navegadores sin :has()
    seccion.querySelectorAll('input[name="periodo"]').forEach(function (opcion) {
        opcion.addEventListener('change', function () {
            var anual = opcion.value === 'anual' && opcion.checked;
            seccion.classList.toggle('planes--anual', anual);
            if (anuncio) {
                anuncio.textContent = anual
                    ? 'Mostrando precios con pago anual, con dos meses gratis.'
                    : 'Mostrando precios con pago mensual.';
            }
        });
    });

    // Si el navegador recuerda la opción anual al volver atrás, se respeta
    var marcada = seccion.querySelector('input[name="periodo"]:checked');
    seccion.classList.toggle('planes--anual', !!marcada && marcada.value === 'anual');
}

// En celulares, el plan recomendado queda a mano fuera del héroe, los planes y el cierre
function iniciarBarraMovil() {
    var barra = document.querySelector('[data-barra-movil]');
    if (!barra || !('IntersectionObserver' in window)) {
        return;
    }

    var zonas = ['.heroe', '#planes', '#contacto', '.pie'].map(function (selector) {
        return document.querySelector(selector);
    }).filter(Boolean);
    var visibles = new Set();

    barra.hidden = false;
    document.body.classList.add('con-barra');

    var observador = new IntersectionObserver(function (entradas) {
        entradas.forEach(function (entrada) {
            if (entrada.isIntersecting) {
                visibles.add(entrada.target);
            } else {
                visibles.delete(entrada.target);
            }
        });
        barra.classList.toggle('es-visible', visibles.size === 0);
    });

    zonas.forEach(function (zona) {
        observador.observe(zona);
    });
}
