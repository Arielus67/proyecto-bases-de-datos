@php
    $grupos = [
        'Principal' => [
            ['admin.dashboard', 'ti-layout-dashboard', 'Dashboard', 'admin.dashboard'],
        ],
        'Operación' => [
            ['mesero.index', 'ti-receipt-2', 'Gestión de comandas', 'mesero.*'],
            ['cocina.index', 'ti-flame', 'Cocina', 'cocina.*'],
            ['caja.index', 'ti-cash', 'Caja', 'caja.index'],
            ['caja.facturas', 'ti-file-invoice', 'Facturas emitidas', 'caja.facturas'],
        ],
        'Ventas' => [
            ['admin.pedidos.index', 'ti-receipt', 'Pedidos', 'admin.pedidos.*'],
            ['admin.facturas.index', 'ti-file-invoice', 'Facturas', 'admin.facturas.*'],
            ['admin.pagos.index', 'ti-cash', 'Pagos', 'admin.pagos.*'],
            ['admin.metodos-pago.index', 'ti-credit-card', 'Métodos de pago', 'admin.metodos-pago.*'],
            ['admin.turnos.index', 'ti-clock-hour-4', 'Turnos de caja', 'admin.turnos.*'],
            ['admin.reportes.ventas', 'ti-chart-bar', 'Reporte de ventas', 'admin.reportes.*'],
        ],
        'Personal' => [
            ['admin.roles.index', 'ti-shield', 'Roles y permisos', 'admin.roles.*'],
            ['admin.empleados.index', 'ti-users', 'Empleados', 'admin.empleados.*'],
        ],
        'Carta e inventario' => [
            ['admin.categorias.index', 'ti-category', 'Categorías', 'admin.categorias.*'],
            ['admin.estaciones.index', 'ti-flame', 'Estaciones', 'admin.estaciones.*'],
            ['admin.productos.index', 'ti-soup', 'Productos', 'admin.productos.*'],
            ['admin.insumos.index', 'ti-packages', 'Insumos', 'admin.insumos.*'],
            ['admin.recetas.index', 'ti-notebook', 'Recetas', 'admin.recetas.*'],
        ],
        'Salón' => [
            ['admin.mesas.index', 'ti-armchair', 'Mesas', 'admin.mesas.*'],
            ['admin.clientes.index', 'ti-user-circle', 'Clientes', 'admin.clientes.*'],
        ],
        'Control' => [
            ['admin.auditoria.index', 'ti-history', 'Auditoría de pedidos', 'admin.auditoria.*'],
            ['admin.alertas.index', 'ti-alert-triangle', 'Alertas de stock', 'admin.alertas.*'],
            ['admin.respaldos.index', 'ti-database-export', 'Respaldos', 'admin.respaldos.*'],
            ['admin.empresa.edit', 'ti-building-store', 'Empresa', 'admin.empresa.*'],
        ],
    ];
@endphp

<aside class="lateral {{ request()->cookie('menu_contraido') === '1' ? 'lateral--contraida' : '' }}" id="menu-lateral" aria-label="Menú principal">
    <button type="button" class="lateral__contraer" data-contraer-menu aria-controls="menu-lateral" aria-expanded="true" aria-label="Contraer el menú">
        <i class="ti ti-chevron-left"></i>
    </button>

    <a href="{{ route('inicio') }}" class="lateral__marca">
        @if ($logoEmpresa = \App\Support\Empresa::logoUrl())
            <img src="{{ $logoEmpresa }}" alt="" class="marca-logo marca-logo--imagen" aria-hidden="true">
        @else
            <span class="marca-logo" aria-hidden="true"></span>
        @endif
        <span class="marca-texto">
            <strong>{{ config('app.name') }}</strong>
            <small>Restaurante</small>
        </span>
    </a>

    <nav class="lateral__nav">
        @foreach ($grupos as $titulo => $enlaces)
            @php($visibles = array_filter($enlaces, fn ($enlace) => \App\Support\Acceso::permite(route($enlace[0]))))
            @if ($visibles)
                <div class="lateral__grupo">
                    <p class="lateral__titulo">{{ $titulo }}</p>
                    @foreach ($visibles as [$ruta, $icono, $etiqueta, $activa])
                        <x-lateral.enlace :href="route($ruta)" :icon="$icono" :label="$etiqueta" :active="request()->routeIs($activa)" />
                    @endforeach
                </div>
            @endif
        @endforeach
    </nav>

    {{-- Conserva la posición del menú entre páginas. Va en línea, justo después del <nav>,
         para restaurarla antes del primer pintado (sin salto visible). --}}
    <script>
        (function () {
            var nav = document.querySelector('#menu-lateral .lateral__nav');
            if (!nav) return;
            var clave = 'menu-lateral-posicion';
            var guardada = null;
            try { guardada = sessionStorage.getItem(clave); } catch (e) {}
            var listo = false;

            function aplicar() {
                if (guardada !== null) nav.scrollTop = parseInt(guardada, 10) || 0;

                // Si el enlace de la página actual quedó fuera de la vista (p. ej. al entrar por una URL), se centra
                var activo = nav.querySelector('.lateral__enlace--activo');
                if (activo) {
                    var a = activo.getBoundingClientRect(), n = nav.getBoundingClientRect();
                    if (a.top < n.top || a.bottom > n.bottom) nav.scrollTop += a.top - n.top - (n.height - a.height) / 2;
                }
            }

            function guardar() { if (listo) { try { sessionStorage.setItem(clave, String(nav.scrollTop)); } catch (e) {} } }

            aplicar();
            // Las fuentes cambian el alto de los enlaces: se vuelve a aplicar cuando terminan de cargar
            var fin = function () { aplicar(); listo = true; };
            if (document.fonts && document.fonts.ready) document.fonts.ready.then(fin); else window.addEventListener('load', fin);
            setTimeout(function () { listo = true; }, 1500);

            nav.addEventListener('scroll', guardar, { passive: true });
            nav.addEventListener('click', guardar);
            window.addEventListener('pagehide', guardar);
        })();
    </script>

</aside>
