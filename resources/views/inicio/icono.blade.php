{{-- Íconos SVG de la página comercial (trazos de Lucide, licencia ISC). Uso: @include('inicio.icono', ['n' => 'check']) --}}
<svg class="icono {{ $clase ?? '' }}" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
@switch($n)
    @case('check')<path d="M20 6 9 17l-5-5"/>@break
    @case('menos')<path d="M5 12h14"/>@break
    @case('mas')<path d="M5 12h14"/><path d="M12 5v14"/>@break
    @case('flecha')<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>@break
    @case('escudo')<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>@break
    @case('bandeja')<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>@break
    @case('caja')<rect width="20" height="14" x="2" y="5" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/>@break
    @case('cocina')<path d="M17 21a1 1 0 0 0 1-1v-5.35c0-.457.316-.844.727-1.041a4 4 0 0 0-2.134-7.589 5 5 0 0 0-9.186 0 4 4 0 0 0-2.134 7.588c.411.198.727.585.727 1.041V20a1 1 0 0 0 1 1Z"/><path d="M6 17h12"/>@break
    @case('usuarios')<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>@break
    @case('inventario')<path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"/><path d="M12 22V12"/><path d="m3.3 7 7.703 4.734a2 2 0 0 0 1.994 0L20.7 7"/>@break
    @case('grafico')<path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>@break
    @case('respaldo')<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5V19A9 3 0 0 0 21 19V5"/><path d="M3 12A9 3 0 0 0 21 12"/>@break
    @case('celular')<rect width="14" height="20" x="5" y="2" rx="2"/><path d="M12 18h.01"/>@break
    @case('tiquete')<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6"/><path d="M16 12h-6"/><path d="M13 16h-3"/>@break
    @case('chevron')<path d="m6 9 6 6 6-6"/>@break
    @case('tarjeta')<rect width="20" height="14" x="2" y="5" rx="2"/><path d="M2 10h20"/>@break
    @case('candado')<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>@break
    @case('cerrar')<path d="M18 6 6 18"/><path d="m6 6 12 12"/>@break
    @case('alerta')<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>@break
    @case('reloj')<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>@break
    @case('whatsapp')<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>@break
    @case('correo')<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>@break
@endswitch
</svg>
