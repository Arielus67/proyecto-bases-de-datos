// Página comercial: «¿Qué plan le alcanza?», selector mensual/anual, pestañas de pantallas,
// encabezado con borde al desplazarse y barra fija en celulares.
// Los planes y precios vienen del servidor (config/planes.php); aquí solo se muestran.
document.addEventListener('DOMContentLoaded', function () {
    iniciarArmador();
    iniciarPeriodo();
    iniciarGaleria();
    iniciarEncabezado();
    iniciarBarraMovil();
    iniciarContactoRapido();
});

// Cifras al estilo de Costa Rica, igual que App\Support\Formato (₡12 900, ₡14 577,50); dólares: $1,250.50
var monedaPagina = 'CRC';
function formatearPrecio(valor, moneda) {
    moneda = moneda || monedaPagina;
    var redondo = Math.round(valor * 100) / 100;
    var decimales = redondo % 1 === 0 ? 0 : 2;
    var partes = redondo.toFixed(decimales).split('.');
    // Dólares al estilo de EE. UU.: $1,250.50
    if (moneda === 'USD') {
        partes[0] = partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return partes.join('.');
    }
    partes[0] = partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    return partes.join(',');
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
    var simbolo = armador.getAttribute('data-simbolo') || '₡';
    monedaPagina = simbolo === '$' ? 'USD' : 'CRC';
    var iva = parseFloat(armador.getAttribute('data-iva')) || 0;
    // Textos que arma el script (vienen traducidos desde la vista, con :marcadores)
    var textos = Object.assign({
        extra_uno: ':monto del plan + :n usuario extra de :extra.',
        extra_varios: ':monto del plan + :n usuarios extra de :extra.',
        sin_extra: 'Todo su equipo cabe en el plan, sin usuarios extra.',
        con_iva: 'Con IVA: :monto.',
        alternativa: 'Por :monto más al mes, el plan :plan cubre a su equipo y suma más funciones.'
    }, JSON.parse(armador.getAttribute('data-textos') || '{}'));
    var rellenar = function (texto, valores) {
        return texto.replace(/:([a-z]+)/g, function (coincidencia, clave) {
            return Object.prototype.hasOwnProperty.call(valores, clave) ? valores[clave] : coincidencia;
        });
    };
    var resultado = armador.querySelector('.armador__resultado');
    var boton = armador.querySelector('[data-desde-armador]');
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
            var entrada = contador.querySelector('input');
            var rol = contador.getAttribute('data-rol');
            contador.querySelector('[data-paso="-1"]').disabled = equipo[rol] <= 0;
            contador.querySelector('[data-paso="1"]').disabled = equipo[rol] >= (parseInt(entrada.max, 10) || 40);
        });

        campo('plan').textContent = mejor.plan.nombre;
        campo('nombre').textContent = mejor.plan.nombre;
        campo('clave').value = mejor.plan.clave;
        campo('precio').textContent = simbolo + formatearPrecio(mejor.costo);
        campo('enlace').setAttribute('href', '#plan-' + mejor.plan.clave);
        campo('detalle').textContent = (mejor.faltan > 0
            ? rellenar(mejor.faltan === 1 ? textos.extra_uno : textos.extra_varios, {
                monto: simbolo + formatearPrecio(mejor.plan.mensual), n: mejor.faltan, extra: simbolo + formatearPrecio(mejor.plan.extra)
            })
            : textos.sin_extra)
            + ' ' + rellenar(textos.con_iva, { monto: simbolo + formatearPrecio(mejor.costo * (1 + iva / 100)) });

        // La ventana de pago se abre con este plan y sus usuarios extra
        boton.setAttribute('data-plan', mejor.plan.clave);
        boton.setAttribute('data-periodo', 'mensual');
        boton.setAttribute('data-extra', String(mejor.faltan));

        // Si el plan siguiente cuesta casi lo mismo (hasta 20 % más), se ofrece con la diferencia exacta
        var alternativa = campo('alternativa');
        var siguiente = null;
        planes.slice(planes.indexOf(mejor.plan) + 1).forEach(function (plan) {
            var otro = recomendar([plan], equipo);
            if (!siguiente || otro.costo < siguiente.costo) {
                siguiente = otro;
            }
        });
        var diferencia = siguiente ? siguiente.costo - mejor.costo : Infinity;
        alternativa.textContent = diferencia > 0 && diferencia <= mejor.costo * 0.2
            ? rellenar(textos.alternativa, { monto: simbolo + formatearPrecio(diferencia), plan: siguiente.plan.nombre })
            : '';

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
        contador.querySelectorAll('[data-paso]').forEach(function (botonPaso) {
            botonPaso.addEventListener('click', function () {
                entrada.value = Math.max(0, leer(entrada) + parseInt(botonPaso.getAttribute('data-paso'), 10));
                actualizar();
            });
        });
        entrada.addEventListener('input', actualizar);
        entrada.addEventListener('change', function () {
            entrada.value = leer(entrada);
            actualizar();
        });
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
    seccion.querySelectorAll('input[name="periodo-planes"]').forEach(function (opcion) {
        opcion.addEventListener('change', function () {
            var anual = opcion.value === 'anual' && opcion.checked;
            seccion.classList.toggle('planes--anual', anual);
            if (anuncio) {
                anuncio.textContent = anual
                    ? (anuncio.getAttribute('data-anual') || 'Mostrando precios con pago anual, con dos meses gratis.')
                    : (anuncio.getAttribute('data-mensual') || 'Mostrando precios con pago mensual.');
            }
        });
    });

    var marcada = seccion.querySelector('input[name="periodo-planes"]:checked');
    seccion.classList.toggle('planes--anual', !!marcada && marcada.value === 'anual');
}

// Pestañas de pantallas (patrón ARIA de pestañas). Sin JavaScript se ven todas, una debajo de otra.
function iniciarGaleria() {
    var galeria = document.querySelector('[data-galeria]');
    if (!galeria) {
        return;
    }

    var lista = galeria.querySelector('[role="tablist"]');
    var pestanas = Array.prototype.slice.call(galeria.querySelectorAll('[role="tab"]'));
    var paneles = pestanas.map(function (p) { return document.getElementById(p.getAttribute('aria-controls')); });

    lista.hidden = false;
    galeria.classList.add('galeria--pestanas');

    function elegir(indice, enfocar) {
        pestanas.forEach(function (pestana, i) {
            var activa = i === indice;
            pestana.setAttribute('aria-selected', activa ? 'true' : 'false');
            pestana.tabIndex = activa ? 0 : -1;
            paneles[i].hidden = !activa;
            if (activa) {
                var imagen = paneles[i].querySelector('img');
                if (imagen) {
                    imagen.loading = 'eager';
                }
            }
        });
        if (enfocar) {
            pestanas[indice].focus();
        }
    }

    pestanas.forEach(function (pestana, i) {
        pestana.addEventListener('click', function () { elegir(i, false); });
        pestana.addEventListener('keydown', function (evento) {
            var destino = null;
            if (evento.key === 'ArrowRight') { destino = (i + 1) % pestanas.length; }
            if (evento.key === 'ArrowLeft') { destino = (i - 1 + pestanas.length) % pestanas.length; }
            if (evento.key === 'Home') { destino = 0; }
            if (evento.key === 'End') { destino = pestanas.length - 1; }
            if (destino !== null) {
                evento.preventDefault();
                elegir(destino, true);
            }
        });
    });

    elegir(0, false);

    // Cuando la página terminó de cargar, se traen las demás pantallas para que no parpadeen al cambiar de pestaña
    var precargar = function () {
        galeria.querySelectorAll('img[loading="lazy"]').forEach(function (imagen) { imagen.loading = 'eager'; });
    };
    if (document.readyState === 'complete') {
        precargar();
    } else {
        window.addEventListener('load', precargar, { once: true });
    }
}

// El encabezado gana un borde cuando la página ya no está arriba
function iniciarEncabezado() {
    var encabezado = document.querySelector('[data-encabezado]');
    if (!encabezado) {
        return;
    }
    var revisar = function () { encabezado.classList.toggle('es-desplazado', window.scrollY > 8); };
    window.addEventListener('scroll', revisar, { passive: true });
    revisar();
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

// «¿Prefiere que le escribamos?»: arma el mensaje con los datos y abre WhatsApp.
// No se envía nada a este servidor; la persona decide si manda el mensaje.
function iniciarContactoRapido() {
    var formulario = document.querySelector('[data-contacto-rapido]');
    if (!formulario) {
        return;
    }

    var error = formulario.querySelector('[data-contacto-error]');
    var nombre = formulario.elements.nombre;
    formulario.hidden = false;

    nombre.addEventListener('input', function () {
        if (nombre.value.trim()) {
            error.hidden = true;
            nombre.removeAttribute('aria-invalid');
        }
    });

    formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        var quien = nombre.value.trim();
        if (!quien) {
            error.hidden = false;
            nombre.setAttribute('aria-invalid', 'true');
            nombre.setAttribute('aria-describedby', 'contacto-rapido-error');
            nombre.focus();
            return;
        }

        var restaurante = formulario.elements.restaurante.value.trim();
        var consulta = formulario.elements.consulta.value.trim();
        var t = Object.assign({
            saludo: '¡Hola, equipo de :marca! 👋',
            presentacion: 'Soy *:nombre*, y me interesa el sistema para mi negocio.',
            presentacion_restaurante: 'Soy *:nombre*, de *:restaurante*, y me interesa el sistema para mi negocio.',
            consulta: '*Mi consulta:* :consulta'
        }, JSON.parse(formulario.getAttribute('data-textos') || '{}'));
        var llenar = function (texto, valores) {
            return texto.replace(/:([a-z]+)/g, function (coincidencia, clave) {
                return Object.prototype.hasOwnProperty.call(valores, clave) ? valores[clave] : coincidencia;
            });
        };
        var lineas = [llenar(t.saludo, { marca: formulario.dataset.marca }),
            llenar(restaurante ? t.presentacion_restaurante : t.presentacion, { nombre: quien, restaurante: restaurante })];
        if (consulta) {
            lineas.push('', llenar(t.consulta, { consulta: consulta }));
        }

        window.open('https://wa.me/' + formulario.dataset.numero + '?text=' + encodeURIComponent(lineas.join('\n')), '_blank', 'noopener');
    });
}
