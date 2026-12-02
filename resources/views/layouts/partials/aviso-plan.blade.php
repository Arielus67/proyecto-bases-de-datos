{{-- Aviso del vencimiento del plan (plataforma multiempresa): faltan 7 días o menos, en gracia o vencido --}}
@php
    $empresaPlan = \App\Support\Inquilino::actual();
    $diasPlan = $empresaPlan?->diasParaVencer();
    $vigenciaPlan = $empresaPlan?->vigencia();
    $puedeRenovar = auth()->user()?->can('empresa.configurar');
@endphp

@if ($empresaPlan && $diasPlan !== null && $diasPlan <= 7)
    <link rel="stylesheet" href="{{ asset('css/modulos/plan.css') }}?v={{ @filemtime(public_path('css/modulos/plan.css')) }}">
    <div class="aviso-plan {{ $vigenciaPlan === \App\Models\EmpresaCliente::VENCIDA ? 'aviso-plan--vencido' : '' }}" role="status">
        <i class="ti ti-alert-triangle" aria-hidden="true"></i>
        <span>
            @if ($vigenciaPlan === \App\Models\EmpresaCliente::VENCIDA)
                El plan venció el {{ $empresaPlan->vence_en->format('d/m/Y') }}. Puede consultar la información, pero no registrar pedidos, cobros ni cambios hasta renovarlo.
            @elseif ($vigenciaPlan === \App\Models\EmpresaCliente::EN_GRACIA)
                El plan venció el {{ $empresaPlan->vence_en->format('d/m/Y') }}. El sistema sigue funcionando hasta el {{ $empresaPlan->finGracia()->format('d/m/Y') }}; después quedará solo para consulta.
            @else
                El plan vence {{ $diasPlan === 0 ? 'hoy' : ($diasPlan === 1 ? 'mañana' : "en {$diasPlan} días") }} ({{ $empresaPlan->vence_en->format('d/m/Y') }}).
            @endif
            @unless ($puedeRenovar)
                Avise a un administrador.
            @endunless
        </span>
        @if ($puedeRenovar)
            <a href="{{ route('mi-cuenta.plan') }}">Renovar ahora</a>
        @endif
    </div>
@endif
