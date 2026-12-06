{{-- Llamado final: demostración, WhatsApp y planes. $mensajeWhatsapp opcional. --}}
@php
    $marcaCierre = \App\Support\Comercial::marca();
    $waCierre = \App\Support\Comercial::enlaceWhatsapp($mensajeWhatsapp ?? __("¡Hola, equipo de :marca! 👋\nQuiero saber más del sistema para mi restaurante.", ['marca' => $marcaCierre]));
@endphp
<section class="cierre" aria-labelledby="cierre-titulo">
    <div class="contenedor cierre__rejilla">
        <div>
            <h2 id="cierre-titulo">{{ __($tituloCierre ?? 'Véalo funcionando con su menú') }}</h2>
            <p>{{ __($textoCierre ?? 'En una demostración le enseñamos el sistema con un restaurante de prueba y resolvemos sus dudas. Sin compromiso.') }}</p>
        </div>
        <div class="cierre__acciones">
            <a class="boton boton--claro boton--grande" href="{{ route('demostracion') }}" data-evento="clic_demostracion" data-ubicacion="cierre">{{ __('Pedir una demostración') }}</a>
            @if ($waCierre)
                <a class="boton boton--transparente boton--grande" href="{{ $waCierre }}" target="_blank" rel="noopener" data-ubicacion="cierre">
                    @include('inicio.icono', ['n' => 'whatsapp']) WhatsApp<span class="solo-lectores"> {{ __('(se abre en otra pestaña)') }}</span>
                </a>
            @endif
        </div>
        <p class="cierre__datos">{{ __('¿Ya sabe lo que necesita?') }} <a href="{{ route('inicio') }}#planes" data-evento="clic_planes" data-ubicacion="cierre">{{ __('Vea los planes y precios') }}</a></p>
    </div>
</section>
