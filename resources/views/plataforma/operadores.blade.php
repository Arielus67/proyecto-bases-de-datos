@extends('plataforma.marco')

@section('titulo', 'Operadores')

@section('contenido')
    <header class="encabezado">
        <div>
            <h1>Operadores</h1>
            <p>Las cuentas con acceso a esta consola. Son independientes de las cuentas de los restaurantes: ningún administrador de un restaurante puede verlas ni cambiarlas.</p>
        </div>
    </header>

    <section class="tarjeta" aria-label="Operadores de la consola">
        <div class="tabla-envoltura">
            <table class="tabla tabla--compacta tabla--apilable">
                <thead>
                    <tr>
                        <th scope="col">Operador</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Verificación en dos pasos</th>
                        <th scope="col" class="numero">Último acceso</th>
                        <th scope="col"><span class="solo-lectores">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($operadores as $o)
                        <tr class="{{ $o->activo ? '' : 'fila-inactiva' }}">
                            <td data-etiqueta="Operador">
                                <span class="tabla__principal">{{ $o->nombre }}@if ((int) $o->id_operador === (int) $yo) <span class="tenue">(usted)</span>@endif</span>
                                <span class="tabla__secundario">{{ $o->correo }}</span>
                            </td>
                            <td data-etiqueta="Estado"><span class="estado estado--{{ $o->activo ? 'activo' : 'inactivo' }}">{{ $o->activo ? 'Activo' : 'Desactivado' }}</span></td>
                            <td data-etiqueta="Dos pasos">
                                @if ($o->tieneDosPasos())
                                    <span class="estado estado--activo">Activa</span> <span class="tabla__secundario">desde <span class="cifra">{{ $o->dos_pasos_desde?->format('d/m/Y') }}</span></span>
                                @else
                                    <span class="estado estado--gracia">Pendiente</span> <span class="tabla__secundario">la configura al entrar</span>
                                @endif
                            </td>
                            <td data-etiqueta="Último acceso" class="numero"><span class="cifra">{{ $o->ultimo_acceso ? \Carbon\Carbon::parse($o->ultimo_acceso)->format('d/m/Y H:i') : '—' }}</span></td>
                            <td class="tabla__celda-acciones">
                                <div class="tabla__acciones">
                                    @if ((int) $o->id_operador !== (int) $yo)
                                        <form method="POST" action="{{ route('plataforma.operadores.activo', $o) }}" @if ($o->activo) data-confirmar="No podrá entrar a la consola y su sesión se cierra en su próxima acción." data-confirmar-titulo="¿Desactivar a {{ $o->nombre }}?" data-confirmar-boton="Desactivar" @endif>
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="activo" value="{{ $o->activo ? 0 : 1 }}">
                                            <button type="submit" class="boton-texto {{ $o->activo ? 'boton-texto--peligro' : '' }}">{{ $o->activo ? 'Desactivar' : 'Activar' }}<span class="solo-lectores"> a {{ $o->nombre }}</span></button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="tarjeta__pie">
            <p>Para crear un operador o cambiar su contraseña, en el servidor: <code>php artisan plataforma:operador correo@dominio.com --nombre="Nombre"</code>. La contraseña se escribe en la terminal y nunca pasa por el navegador.</p>
            <p>Si alguien pierde su teléfono: <code>php artisan plataforma:operador correo@dominio.com --reiniciar-dos-pasos</code>.</p>
        </div>
    </section>
@endsection
