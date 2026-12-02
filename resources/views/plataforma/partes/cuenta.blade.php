{{-- Pastilla con el estado de una cuenta del personal --}}
<span class="estado estado--{{ $u['estado'] }}">{{ ['activo' => 'Activo', 'inactivo' => 'Inactivo', 'bloqueado' => 'Bloqueado'][$u['estado']] ?? $u['estado'] }}</span>
