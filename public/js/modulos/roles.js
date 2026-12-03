// Asignación de permisos: contadores, «todo el módulo», «todos los permisos» y búsqueda
(function () {
    const contenedor = document.getElementById('permisos-rol');
    if (!contenedor) return;

    const todos = contenedor.querySelector('[data-marcar-todo]');
    const contador = contenedor.querySelector('[data-contador]');
    const progreso = contenedor.querySelector('[data-progreso]');
    const buscar = contenedor.querySelector('[data-buscar]');
    const sinResultados = contenedor.querySelector('[data-sin-resultados]');
    const modulos = Array.from(contenedor.querySelectorAll('[data-modulo]'));
    const secciones = Array.from(contenedor.querySelectorAll('[data-seccion]'));
    const casillas = raiz => Array.from(raiz.querySelectorAll('input[name="permisos[]"]'));
    // Los interruptores solo mueven los permisos que quien edita puede dar
    const disponibles = raiz => casillas(raiz).filter(c => !c.disabled);

    function reflejar(interruptor, lista) {
        const marcadas = lista.filter(c => c.checked).length;
        interruptor.checked = marcadas === lista.length && lista.length > 0;
        interruptor.indeterminate = marcadas > 0 && marcadas < lista.length;
        return marcadas;
    }

    function actualizar() {
        modulos.forEach(modulo => {
            const lista = casillas(modulo);
            const interruptor = modulo.querySelector('[data-marcar-modulo]');
            interruptor.disabled = disponibles(modulo).length === 0;
            modulo.classList.toggle('modulo-permisos--bloqueado', interruptor.disabled);
            reflejar(interruptor, disponibles(modulo));
            const marcadas = lista.filter(c => c.checked).length;
            modulo.querySelector('[data-conteo]').textContent = marcadas + '/' + lista.length;
            modulo.classList.toggle('modulo-permisos--activo', marcadas > 0);
        });

        const lista = casillas(contenedor);
        reflejar(todos, disponibles(contenedor));
        const posibles = disponibles(contenedor).length;
        const marcadas = lista.filter(c => c.checked).length;
        contador.textContent = marcadas;
        progreso.style.width = (posibles ? (marcadas / posibles) * 100 : 0) + '%';
    }

    modulos.forEach(modulo => {
        modulo.querySelector('[data-marcar-modulo]').addEventListener('change', evento => {
            disponibles(modulo).forEach(c => { c.checked = evento.target.checked; });
            actualizar();
        });
    });

    todos.addEventListener('change', () => {
        disponibles(contenedor).forEach(c => { c.checked = todos.checked; });
        actualizar();
    });

    contenedor.addEventListener('change', evento => {
        if (evento.target.name === 'permisos[]') actualizar();
    });

    // Búsqueda: oculta permisos, módulos y secciones sin coincidencias (sin acentos ni mayúsculas)
    const normalizar = texto => texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

    buscar.addEventListener('input', () => {
        const termino = normalizar(buscar.value);
        let visibles = 0;

        modulos.forEach(modulo => {
            let enModulo = 0;
            modulo.querySelectorAll('[data-permiso]').forEach(permiso => {
                const coincide = termino === '' || normalizar(permiso.dataset.texto).includes(termino);
                permiso.hidden = !coincide;
                enModulo += coincide ? 1 : 0;
            });
            modulo.hidden = enModulo === 0;
            visibles += enModulo;
        });

        secciones.forEach(seccion => {
            seccion.hidden = !seccion.querySelector('[data-modulo]:not([hidden])');
        });

        sinResultados.hidden = visibles > 0;
    });

    // Enter en el buscador no debe enviar el formulario
    buscar.addEventListener('keydown', evento => {
        if (evento.key === 'Enter') evento.preventDefault();
        if (evento.key === 'Escape') { buscar.value = ''; buscar.dispatchEvent(new Event('input')); }
    });

    actualizar();
})();
