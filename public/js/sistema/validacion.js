/*
 * Validación de formularios con mensajes propios (reemplaza las burbujas nativas del navegador,
 * como «Completa este campo»).
 *
 * El navegador sigue validando (required, type="email", minlength, min, max, pattern…), pero:
 *   - se cancela su burbuja (evento «invalid» en captura → preventDefault);
 *   - debajo de cada campo aparece un mensaje en español, enlazado con aria-describedby;
 *   - el campo queda con aria-invalid="true" y borde rojo;
 *   - se enfoca el primer campo con error y se anuncia a los lectores de pantalla;
 *   - el mensaje se actualiza o desaparece mientras la persona corrige.
 *
 * Mensaje a la medida de un campo:  data-mensaje="Escribe la cédula sin guiones"
 * (o data-mensaje-patron solo para pattern; si no, se usa el atributo title).
 */
(function () {
    'use strict';

    if (window.__validacionPropia) return;
    window.__validacionPropia = true;

    let contador = 0;
    let pendientes = [];
    let programado = false;

    function etiquetaDe(campo) {
        if (campo.labels && campo.labels[0]) {
            return campo.labels[0].textContent.replace(/\*/g, '').trim();
        }
        return (campo.getAttribute('aria-label') || campo.getAttribute('placeholder') || '').trim();
    }

    function mensajePara(campo) {
        const v = campo.validity;
        const tipo = (campo.type || '').toLowerCase();

        if (campo.dataset.mensaje) return campo.dataset.mensaje;

        if (v.valueMissing) {
            if (tipo === 'checkbox') return 'Marca esta casilla para continuar.';
            if (tipo === 'radio') return 'Elige una de las opciones.';
            if (tipo === 'file') return 'Selecciona un archivo.';
            if (campo.tagName === 'SELECT') return 'Selecciona una opción de la lista.';
            const etiqueta = etiquetaDe(campo);
            return etiqueta ? `Completa «${etiqueta}».` : 'Este campo es obligatorio.';
        }
        if (v.typeMismatch) {
            if (tipo === 'email') return 'Escribe un correo válido, por ejemplo nombre@dominio.com.';
            if (tipo === 'url') return 'Escribe una dirección web válida, por ejemplo https://misitio.com.';
            return 'El formato no es válido.';
        }
        if (v.badInput) {
            if (tipo === 'number') return 'Escribe solo números.';
            if (tipo === 'date' || tipo === 'datetime-local' || tipo === 'time') return 'Escribe una fecha u hora válida.';
            return 'El valor no es válido.';
        }
        if (v.patternMismatch) {
            return campo.dataset.mensajePatron || campo.getAttribute('title') || 'El formato no es válido.';
        }
        if (v.tooShort) {
            return `Escribe al menos ${campo.minLength} caracteres (llevas ${campo.value.length}).`;
        }
        if (v.tooLong) {
            return `Escribe como máximo ${campo.maxLength} caracteres.`;
        }
        if (v.rangeUnderflow) {
            return `El valor mínimo es ${formatear(campo, campo.min)}.`;
        }
        if (v.rangeOverflow) {
            return `El valor máximo es ${formatear(campo, campo.max)}.`;
        }
        if (v.stepMismatch) {
            const paso = parseFloat(campo.step);
            return paso === 1 ? 'Escribe un número entero.' : `Usa múltiplos de ${campo.step}.`;
        }
        if (v.customError) return campo.validationMessage;

        return 'Revisa este campo.';
    }

    function formatear(campo, valor) {
        if (campo.type === 'date' && /^\d{4}-\d{2}-\d{2}$/.test(valor)) {
            const [a, m, d] = valor.split('-');
            return `${d}/${m}/${a}`;
        }
        return valor;
    }

    // Dónde se coloca el mensaje: al final del bloque del campo si existe; si el control está
    // envuelto con un botón (p. ej. mostrar contraseña), después del envoltorio; si no, después del control.
    function anclaDe(campo) {
        const bloque = campo.closest('.campo, .dato, [data-campo]');
        if (bloque) return { nodo: bloque, dentro: true };

        if (campo.type === 'radio' || campo.type === 'checkbox') {
            const grupo = campo.closest('fieldset, [role="radiogroup"], [role="group"]') || campo.closest('label') || campo;
            return { nodo: grupo, dentro: grupo.tagName === 'FIELDSET' };
        }

        const padre = campo.parentElement;
        if (padre && padre.tagName !== 'FORM' && padre.tagName !== 'LABEL' && padre.querySelector('button') && padre.children.length <= 3) {
            return { nodo: padre, dentro: false };
        }
        return { nodo: campo, dentro: false };
    }

    function grupoDe(campo) {
        if (campo.type === 'radio' && campo.name && campo.form) {
            return Array.from(campo.form.querySelectorAll('input[type="radio"]')).filter(r => r.name === campo.name);
        }
        return [campo];
    }

    function marcar(campo) {
        const texto = mensajePara(campo);
        let mensaje = campo.__mensajeError;

        if (!mensaje || !mensaje.isConnected) {
            mensaje = document.createElement('p');
            mensaje.className = 'validacion-mensaje';
            mensaje.id = 'validacion-' + (++contador);
            mensaje.innerHTML = '<i class="ti ti-alert-circle" aria-hidden="true"></i><span></span>';

            const ancla = anclaDe(campo);
            if (ancla.dentro) ancla.nodo.appendChild(mensaje);
            else ancla.nodo.insertAdjacentElement('afterend', mensaje);
        }
        mensaje.querySelector('span').textContent = texto;

        grupoDe(campo).forEach(control => {
            control.__mensajeError = mensaje;
            control.classList.add('validacion--invalido');
            control.setAttribute('aria-invalid', 'true');
            const descritos = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            if (!descritos.includes(mensaje.id)) {
                control.setAttribute('aria-describedby', descritos.concat(mensaje.id).join(' '));
            }
        });
    }

    function limpiar(campo) {
        grupoDe(campo).forEach(control => {
            const mensaje = control.__mensajeError;
            control.classList.remove('validacion--invalido');
            control.removeAttribute('aria-invalid');
            if (mensaje) {
                const descritos = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== mensaje.id);
                if (descritos.length) control.setAttribute('aria-describedby', descritos.join(' '));
                else control.removeAttribute('aria-describedby');
                mensaje.remove();
                control.__mensajeError = null;
            }
        });
    }

    function visible(campo) {
        return !!(campo.offsetWidth || campo.offsetHeight || campo.getClientRects().length);
    }

    // Tras una ronda de validación: enfocar el primer campo con error y avisar cuántos hay
    function resumir() {
        programado = false;
        const campos = pendientes.filter(c => c.isConnected);
        pendientes = [];
        if (!campos.length) return;

        const primero = campos.find(visible) || campos[0];
        const destino = visible(primero) ? primero : (primero.__mensajeError || primero);

        if (destino.scrollIntoView) {
            const sinMovimiento = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            destino.scrollIntoView({ block: 'center', behavior: sinMovimiento ? 'auto' : 'smooth' });
        }
        if (visible(primero)) primero.focus({ preventScroll: true });

        const total = new Set(campos.map(c => c.__mensajeError)).size;
        if (window.Restaurante && typeof window.Restaurante.notificar === 'function') {
            window.Restaurante.notificar(total === 1 ? 'Revisa el campo marcado.' : `Revisa los ${total} campos marcados.`, 'aviso', 3500);
        }
    }

    document.addEventListener('invalid', evento => {
        const campo = evento.target;
        if (!(campo instanceof HTMLElement)) return;

        evento.preventDefault(); // sin burbuja del navegador
        marcar(campo);
        pendientes.push(campo);

        if (!programado) {
            programado = true;
            setTimeout(resumir, 0);
        }
    }, true);

    function revisar(evento) {
        const campo = evento.target;
        if (!campo || !campo.__mensajeError || typeof campo.checkValidity !== 'function') return;

        // validity se consulta sin disparar «invalid» para no volver a enfocar mientras se escribe
        if (campo.validity.valid) limpiar(campo);
        else marcar(campo);
    }

    document.addEventListener('input', revisar, true);
    document.addEventListener('change', revisar, true);

    document.addEventListener('reset', evento => {
        Array.from(evento.target.elements || []).forEach(limpiar);
    }, true);
})();
