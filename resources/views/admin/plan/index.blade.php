@extends('layouts.app')

@section('titulo', 'Mi plan')

@php
    $vigencia = $empresaCliente->vigencia();
    $dias = $empresaCliente->diasParaVencer();
    $totalIncluidos = array_sum($incluidos);
    $totalEnUso = array_sum($enUso);
@endphp

@section('botones')
    <a href="{{ $enlaceRenovar }}" class="rounded-md bg-primary px-4 py-2 text-sm text-white">
        <i class="ti ti-refresh" aria-hidden="true"></i> Renovar o cambiar de plan
    </a>
@endsection

@section('contenido')
    <div class="plan-rejilla">
        <section class="bg-white border border-gray-200 rounded-lg shadow-sm p-6 text-sm" aria-labelledby="plan-actual">
            <p class="text-gray-500">Plan contratado</p>
            <h2 id="plan-actual" class="text-xl font-semibold mt-1">{{ $empresaCliente->nombrePlan() }}
                <span class="text-sm font-normal text-gray-500">· pago {{ $empresaCliente->periodo }}</span>
            </h2>
            <p class="text-gray-600 mt-2">{{ $plan['descripcion'] ?? '' }}</p>

            <dl class="mt-4 space-y-2">
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Vigente hasta</dt>
                    <dd class="font-medium">{{ $empresaCliente->vence_en?->format('d/m/Y') ?? 'Sin vencimiento' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Estado</dt>
                    <dd>
                        @if ($vigencia === \App\Models\EmpresaCliente::VIGENTE)
                            <x-admin.badge color="green">Vigente{{ $dias !== null ? ' · ' . ($dias === 0 ? 'vence hoy' : "faltan {$dias} días") : '' }}</x-admin.badge>
                        @elseif ($vigencia === \App\Models\EmpresaCliente::EN_GRACIA)
                            <x-admin.badge color="yellow">Vencido · puede operar hasta el {{ $empresaCliente->finGracia()->format('d/m/Y') }}</x-admin.badge>
                        @else
                            <x-admin.badge color="red">Vencido · solo consulta</x-admin.badge>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>

        <section class="bg-white border border-gray-200 rounded-lg shadow-sm p-6 text-sm" aria-labelledby="plan-usuarios">
            <h2 id="plan-usuarios" class="text-base font-semibold">Usuarios activos</h2>
            <p class="text-gray-500 mt-1">
                {{ $totalEnUso }} en uso de {{ $totalIncluidos + $empresaCliente->usuarios_extra }}
                ({{ $totalIncluidos }} incluidos + {{ $empresaCliente->usuarios_extra }} extra, de cualquier rol).
            </p>
            <table class="w-full mt-4">
                <thead class="text-left text-gray-500">
                    <tr><th class="py-1 font-normal">Rol</th><th class="py-1 font-normal text-right">En uso</th><th class="py-1 font-normal text-right">Incluidos</th></tr>
                </thead>
                <tbody>
                    @foreach ($incluidos as $grupo => $cantidad)
                        <tr class="border-t border-gray-100">
                            <td class="py-2">{{ $roles[$grupo]['plural'] ?? ucfirst($grupo) }}</td>
                            <td class="py-2 text-right font-medium">{{ $enUso[$grupo] }}</td>
                            <td class="py-2 text-right">{{ $cantidad }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="text-gray-500 mt-3">Usuarios extra en uso: {{ $extraEnUso }} de {{ $empresaCliente->usuarios_extra }}.</p>
        </section>
    </div>

    <div class="plan-rejilla">
        <section class="bg-white border border-gray-200 rounded-lg shadow-sm p-6 text-sm" aria-labelledby="plan-incluye">
            <h2 id="plan-incluye" class="text-base font-semibold">Incluye</h2>
            @if (! empty($plan['incluye_anterior']))
                <p class="text-gray-500 mt-1">{{ $plan['incluye_anterior'] }}</p>
            @endif
            <ul class="mt-3 space-y-2">
                @foreach ($plan['incluye'] ?? [] as $linea)
                    <li class="flex gap-2"><i class="ti ti-check plan-incluido" aria-hidden="true"></i><span>{{ $linea }}</span></li>
                @endforeach
            </ul>
        </section>

        @if ($noIncluye->isNotEmpty())
            <section class="bg-white border border-gray-200 rounded-lg shadow-sm p-6 text-sm" aria-labelledby="plan-no-incluye">
                <h2 id="plan-no-incluye" class="text-base font-semibold">Disponible en un plan superior</h2>
                <p class="text-gray-500 mt-1">Estos módulos no aparecen en el menú con su plan actual.</p>
                <ul class="mt-3 space-y-2">
                    @foreach ($noIncluye as $linea)
                        <li class="flex gap-2"><i class="ti ti-lock text-gray-400" aria-hidden="true"></i><span>{{ $linea }}</span></li>
                    @endforeach
                </ul>
                <a href="{{ $enlaceRenovar }}" class="inline-block mt-4 text-primary font-medium">Cambiar de plan →</a>
            </section>
        @endif
    </div>
@endsection

@push('css')
    <link rel="stylesheet" href="{{ asset('css/modulos/plan.css') }}?v={{ @filemtime(public_path('css/modulos/plan.css')) }}">
@endpush
