@auth
    <div class="sesion">
        <span class="sesion__avatar" aria-hidden="true">{{ mb_substr(auth()->user()->nombre, 0, 1) }}{{ mb_substr(auth()->user()->apellido ?? '', 0, 1) }}</span>
        <span class="sesion__datos">
            <span class="sesion__nombre">{{ auth()->user()->nombre }} {{ auth()->user()->apellido }}</span>
            <span class="sesion__rol">{{ auth()->user()->rol->nombre_rol ?? $etiqueta }}</span>
        </span>
        @if (\App\Support\DosPasos::habilitada())
            <a href="{{ route('cuenta.seguridad') }}" class="sesion__salir sesion__seguridad" title="Seguridad de la cuenta" aria-label="Seguridad de la cuenta">
                <i class="ti ti-shield-lock" aria-hidden="true"></i>
            </a>
        @endif
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="sesion__salir" aria-label="Cerrar sesión">
                <i class="ti ti-logout" aria-hidden="true"></i><span>Salir</span>
            </button>
        </form>
    </div>
@else
    <span class="text-sm font-medium">{{ $etiqueta }}</span>
@endauth
