{{-- Pastilla con la situación de un restaurante. Uso: @include('plataforma.partes.situacion', ['s' => 'vigente']) --}}
<span class="estado estado--{{ $s }}">{{ [
    'vigente' => 'Vigente', 'gracia' => 'En gracia', 'vencida' => 'Vencido', 'bloqueada' => 'Bloqueado',
    'suspendida' => 'Suspendido', 'inactiva' => 'Desactivado', 'creando' => 'Creando',
    'inaccesible' => 'Sin respuesta', 'eliminada' => 'Eliminado',
][$s] ?? ucfirst($s) }}</span>
