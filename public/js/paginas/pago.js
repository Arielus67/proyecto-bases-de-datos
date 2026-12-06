// Ventana de pago: abre el diálogo con el plan elegido, recalcula el resumen (plan, usuarios extra,
// IVA y total) y valida los datos antes de ir al formulario seguro de ONVO.
// Los montos que se muestran son informativos: el servidor los vuelve a calcular.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-pago]').forEach(iniciarFormularioPago);
    iniciarDialogoPago();
});

var MENSAJES_PAGO = {
    nombre_restaurante: 'Escriba el nombre del restaurante.',
    nombre_contacto: 'Escriba su nombre.',
    apellido_contacto: 'Escriba sus apellidos.',
    correo: 'Escriba un correo válido, por ejemplo nombre@restaurante.cr.',
    telefono: 'Escriba un teléfono de al menos 8 dígitos.',
    pais: 'Elija el país.',
    provincia: 'Elija la provincia o el departamento.',
    direccion: 'Escriba la dirección del restaurante.',
    acepto: 'Para pagar debe aceptar los términos y condiciones.'
};

function cifraCostaRica(valor, moneda) {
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

// Cifras al estilo de Costa Rica, igual que App\Support\Formato (₡12 900, ₡14 577,50)
function dinero(valor) {
    return cifraCostaRica(valor, monedaPago);
}

// La fija iniciarFormularioPago con data-moneda del formulario
var monedaPago = 'CRC';

function iniciarFormularioPago(formulario) {
    var planes = JSON.parse(formulario.getAttribute('data-planes') || '[]');
    var simbolo = formulario.getAttribute('data-simbolo') || '₡';
    monedaPago = formulario.getAttribute('data-moneda') || 'CRC';
    var iva = parseFloat(formulario.getAttribute('data-iva')) || 0;
    // Textos en el idioma de la página (ventana.blade.php); en español si faltan
    var textos = JSON.parse(formulario.getAttribute('data-textos') || '{}');
    var t = function (clave, porDefecto, valores) {
        var plantilla = textos[clave] || porDefecto;
        Object.keys(valores || {}).forEach(function (nombre) {
            plantilla = plantilla.split(':' + nombre).join(valores[nombre]);
        });
        return plantilla;
    };

    paisYProvincia(formulario);
    var extra = formulario.querySelector('input[name="usuarios_extra"]');
    var texto = function (nombre) { return formulario.querySelector('[data-pago-texto="' + nombre + '"]'); };
    var enviar = formulario.querySelector('.pago__enviar');
    var contacto = formulario.querySelector('[data-contacto]');

    // Sin pago con tarjeta: el plan elegido va en el mensaje de WhatsApp y del correo.
    // Mismo texto que $mensajeContacto en resources/views/contratar/ventana.blade.php.
    function mensajeContacto(plan, anual, n, total) {
        var marca = contacto.getAttribute('data-marca');
        var restaurante = contacto.getAttribute('data-restaurante') || '';
        var renovar = contacto.getAttribute('data-renovar') === '1';
        var lineas = [
            '¡Hola, equipo de ' + marca + '! 👋',
            renovar
                ? 'Quiero renovar o cambiar mi plan' + (restaurante ? ' de *' + restaurante + '*' : '') + '.'
                : 'Quiero contratar el sistema para mi restaurante.',
            '',
            '*Plan:* ' + plan.nombre,
            '*Pago:* ' + (anual ? 'anual (12 meses)' : 'mensual')
        ];
        if (n > 0) {
            lineas.push('*Usuarios extra:* ' + n);
        }
        lineas.push('*Total:* ' + simbolo + dinero(total) + ' ' + (formulario.getAttribute('data-moneda') || 'CRC') + ' (IVA incluido)', '');
        if (!restaurante) {
            lineas.push('*Mi restaurante:* ');
        }
        lineas.push('*Mi nombre:* ');
        return lineas.join('\n');
    }

    function actualizarContacto(plan, anual, n, total) {
        if (!contacto) {
            return;
        }
        var mensaje = mensajeContacto(plan, anual, n, total);
        var whatsapp = contacto.querySelector('[data-contacto-whatsapp]');
        var correo = contacto.querySelector('[data-contacto-correo]');
        if (whatsapp) {
            whatsapp.href = 'https://wa.me/' + whatsapp.getAttribute('data-numero') + '?text=' + encodeURIComponent(mensaje);
        }
        if (correo) {
            correo.href = 'mailto:' + correo.getAttribute('data-correo')
                + '?subject=' + encodeURIComponent(contacto.getAttribute('data-asunto') + ' ' + plan.nombre)
                + '&body=' + encodeURIComponent(mensaje.replace(/\*/g, ''));
        }
    }

    function leerExtra() {
        var valor = parseInt(extra.value, 10);
        var maximo = parseInt(extra.max, 10) || 120;
        return isNaN(valor) || valor < 0 ? 0 : Math.min(valor, maximo);
    }

    // Mismo cálculo que App\Support\Cotizacion
    function actualizar() {
        var clave = (formulario.querySelector('input[name="plan"]:checked') || {}).value;
        var plan = planes.filter(function (p) { return p.clave === clave; })[0] || planes[0];
        var anual = (formulario.querySelector('input[name="periodo"]:checked') || {}).value === 'anual';
        var n = leerExtra();
        var meses = anual ? 12 : 1;
        var precioPlan = anual ? plan.anual : plan.mensual;
        var precioExtras = Math.round(n * plan.extra * meses * 100) / 100;
        var subtotal = Math.round((precioPlan + precioExtras) * 100) / 100;
        var impuesto = Math.round(subtotal * iva) / 100;
        var total = Math.round((subtotal + impuesto) * 100) / 100;

        texto('concepto-plan').textContent = t('concepto', 'Plan :plan', { plan: plan.nombre }) + ' · ' + (anual ? t('meses12', '12 meses') : t('mes1', '1 mes'));
        texto('precio-plan').textContent = simbolo + dinero(precioPlan);
        texto('concepto-extras').textContent = (n === 1 ? t('extra1', ':n usuario extra', { n: n }) : t('extras', ':n usuarios extra', { n: n })) + (anual ? ' · ' + t('meses12', '12 meses') : '');
        texto('precio-extras').textContent = simbolo + dinero(precioExtras);
        formulario.querySelector('[data-pago-fila="extras"]').hidden = n === 0;
        texto('subtotal').textContent = simbolo + dinero(subtotal);
        texto('iva').textContent = simbolo + dinero(impuesto);
        texto('total').textContent = simbolo + dinero(total);
        if (texto('total-boton')) {
            texto('total-boton').textContent = simbolo + dinero(total);
        }
        texto('ayuda-extra').textContent = t('ayuda', 'Además de los :n incluidos, de cualquier rol. :monto al mes cada uno.',
            { n: plan.incluidos, monto: simbolo + dinero(plan.extra) });
        texto('condicion').textContent = anual
            ? t('anual', 'Un solo pago por 12 meses de servicio.')
            : t('mensual', 'Cubre el primer mes. Sin permanencia: cancela cuando quiera.');
        actualizarContacto(plan, anual, n, total);

        formulario.querySelector('[data-paso="-1"]').disabled = n <= 0;
        formulario.querySelector('[data-paso="1"]').disabled = n >= (parseInt(extra.max, 10) || 120);
    }

    formulario.querySelectorAll('[data-paso]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            extra.value = Math.max(0, leerExtra() + parseInt(boton.getAttribute('data-paso'), 10));
            actualizar();
        });
    });
    extra.addEventListener('input', actualizar);
    extra.addEventListener('change', function () { extra.value = leerExtra(); actualizar(); });
    formulario.querySelectorAll('input[name="plan"], input[name="periodo"]').forEach(function (opcion) {
        opcion.addEventListener('change', actualizar);
    });

    // Validación propia con mensajes junto a cada campo (sin las burbujas del navegador)
    formulario.noValidate = true;

    function error(campo) {
        var valor = campo.type === 'checkbox' ? campo.checked : String(campo.value || '').trim();
        if (campo.type === 'checkbox') {
            return valor ? '' : MENSAJES_PAGO[campo.name];
        }
        if (!valor) {
            return MENSAJES_PAGO[campo.name] || 'Complete este campo.';
        }
        if (campo.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(valor)) {
            return MENSAJES_PAGO.correo;
        }
        if (campo.type === 'tel' && valor.replace(/\D+/g, '').length < 8) {
            return MENSAJES_PAGO.telefono;
        }
        return '';
    }

    function mostrar(campo, mensaje) {
        var caja = document.getElementById(campo.id + '-error');
        if (!caja) {
            return;
        }
        caja.textContent = mensaje;
        caja.hidden = !mensaje;
        if (mensaje) {
            campo.setAttribute('aria-invalid', 'true');
            campo.setAttribute('aria-describedby', caja.id);
        } else {
            campo.removeAttribute('aria-invalid');
            campo.removeAttribute('aria-describedby');
        }
    }

    var requeridos = Array.prototype.slice.call(formulario.querySelectorAll('[required]'));
    requeridos.forEach(function (campo) {
        // Se corrige en vivo solo después de marcarlo como inválido
        campo.addEventListener(campo.type === 'checkbox' || campo.tagName === 'SELECT' ? 'change' : 'input', function () {
            if (campo.getAttribute('aria-invalid') === 'true') {
                mostrar(campo, error(campo));
            }
        });
        campo.addEventListener('blur', function () {
            if (campo.type !== 'checkbox' && String(campo.value || '').trim() !== '') {
                mostrar(campo, error(campo));
            }
        });
    });

    formulario.addEventListener('submit', function (evento) {
        // Sin pago con tarjeta no hay nada que enviar (p. ej. Enter en «Usuarios extra»)
        if (contacto) {
            evento.preventDefault();
            return;
        }

        var primero = null;
        requeridos.forEach(function (campo) {
            var mensaje = error(campo);
            mostrar(campo, mensaje);
            if (mensaje && !primero) {
                primero = campo;
            }
        });

        if (primero) {
            evento.preventDefault();
            primero.focus();
            return;
        }

        if (enviar) {
            enviar.disabled = true;
            enviar.classList.add('es-cargando');
            enviar.querySelector('span').textContent = 'Abriendo el pago seguro…';
        }
    });

    // Al volver con el botón «atrás» del navegador, el botón no queda bloqueado
    window.addEventListener('pageshow', function () {
        if (enviar && enviar.disabled) {
            enviar.disabled = false;
            enviar.classList.remove('es-cargando');
            enviar.querySelector('span').innerHTML = 'Pagar <span class="cifra" data-pago-texto="total-boton"></span> con tarjeta';
            actualizar();
        }
    });

    formulario.elegir = function (clave, periodo, n) {
        var opcionPlan = formulario.querySelector('input[name="plan"][value="' + clave + '"]');
        var opcionPeriodo = formulario.querySelector('input[name="periodo"][value="' + periodo + '"]');
        if (opcionPlan) { opcionPlan.checked = true; }
        if (opcionPeriodo) { opcionPeriodo.checked = true; }
        if (typeof n === 'number' && !isNaN(n)) { extra.value = Math.max(0, n); }
        actualizar();
    };

    actualizar();
}

function iniciarDialogoPago() {
    var dialogo = document.getElementById('dialogo-pago');
    if (!dialogo || typeof dialogo.showModal !== 'function') {
        return; // Sin soporte de <dialog>, los enlaces llevan a la página /contratar
    }

    var formulario = dialogo.querySelector('[data-pago]');
    var titulo = dialogo.querySelector('h2');
    var origen = null;
    titulo.tabIndex = -1;

    function abrir(disparador) {
        origen = disparador || null;
        if (disparador && formulario.elegir) {
            formulario.elegir(
                disparador.getAttribute('data-plan'),
                disparador.getAttribute('data-periodo') || 'mensual',
                parseInt(disparador.getAttribute('data-extra') || '0', 10)
            );
        }
        dialogo.showModal();
        titulo.focus();
    }

    document.querySelectorAll('[data-abrir-pago]').forEach(function (disparador) {
        disparador.addEventListener('click', function (evento) {
            evento.preventDefault();
            abrir(disparador);
        });
    });

    dialogo.querySelector('[data-cerrar-pago]').addEventListener('click', function () { dialogo.close(); });

    // Clic fuera de la ventana (en el fondo) la cierra
    dialogo.addEventListener('click', function (evento) {
        if (evento.target === dialogo) {
            dialogo.close();
        }
    });

    dialogo.addEventListener('close', function () {
        if (origen && document.body.contains(origen)) {
            origen.focus();
        }
    });

    // Volvió del servidor con errores: la ventana se abre con lo que había escrito
    if (dialogo.hasAttribute('data-abrir-al-cargar')) {
        dialogo.showModal();
        var invalido = dialogo.querySelector('[aria-invalid="true"]');
        (invalido || titulo).focus();
    }
}

// País y provincia: solo se ofrecen las provincias o departamentos del país elegido, y la
// etiqueta dice «Provincia» o «Departamento» según el país. Sin JavaScript se ven todas agrupadas.
function paisYProvincia(formulario) {
    var pais = formulario.querySelector('[data-pais]');
    var provincia = formulario.querySelector('[data-provincia]');
    var etiqueta = formulario.querySelector('label[data-division]');
    if (!pais || !provincia) return;

    var grupos = Array.prototype.slice.call(provincia.querySelectorAll('optgroup'));
    var opciones = {};
    grupos.forEach(function (grupo) {
        opciones[grupo.getAttribute('data-pais')] = {
            division: grupo.getAttribute('data-division'),
            lista: Array.prototype.slice.call(grupo.querySelectorAll('option'))
        };
    });
    var vacia = provincia.querySelector('option[value=""]');

    function mostrar() {
        var elegido = opciones[pais.value];
        if (!elegido) return;
        var valor = provincia.value;
        provincia.replaceChildren(vacia);
        elegido.lista.forEach(function (opcion) { provincia.appendChild(opcion); });
        var sigue = elegido.lista.some(function (opcion) { return opcion.value === valor; });
        provincia.value = sigue ? valor : '';
        if (etiqueta && elegido.division) etiqueta.textContent = elegido.division;
    }

    pais.addEventListener('change', mostrar);
    mostrar();
}
