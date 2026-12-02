<?php

namespace App\Console\Commands;

use App\Models\OperadorPlataforma;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crea (o cambia la contraseña de) una cuenta de la consola de la plataforma. La contraseña se
 * pide oculta para que no quede en el historial de la terminal.
 *
 *   php artisan plataforma:operador correo@dominio.com --nombre="Su nombre"
 */
class CrearOperadorPlataforma extends Command
{
    protected $signature = 'plataforma:operador
        {correo : Correo con el que entra a la consola}
        {--nombre= : Nombre para mostrar}
        {--desactivar : Desactiva la cuenta en lugar de crearla}';

    protected $description = 'Crea o actualiza una cuenta de la consola de la plataforma (/plataforma)';

    public function handle(): int
    {
        $correo = mb_strtolower(trim((string) $this->argument('correo')));

        if ($this->option('desactivar')) {
            $cambiadas = OperadorPlataforma::where('correo', $correo)->update(['activo' => false]);
            $cambiadas ? $this->info('Cuenta desactivada.') : $this->error('No existe esa cuenta.');

            return $cambiadas ? self::SUCCESS : self::FAILURE;
        }

        $contrasena = (string) $this->secret('Contraseña (mínimo 12 caracteres, con mayúsculas, minúsculas y números)');
        $confirmacion = (string) $this->secret('Repita la contraseña');

        $validador = Validator::make(
            ['correo' => $correo, 'contrasena' => $contrasena, 'confirmacion' => $confirmacion],
            ['correo' => ['required', 'email', 'max:100'], 'contrasena' => ['required', 'same:confirmacion', Password::defaults()]]
        );

        if ($validador->fails()) {
            $this->error($validador->errors()->first());

            return self::FAILURE;
        }

        $operador = OperadorPlataforma::updateOrCreate(['correo' => $correo], [
            'nombre' => $this->option('nombre') ?: (OperadorPlataforma::where('correo', $correo)->value('nombre') ?? 'Administrador'),
            'contrasena_hash' => Hash::make($contrasena),
            'activo' => true,
        ]);

        $this->info(($operador->wasRecentlyCreated ? 'Cuenta creada: ' : 'Contraseña actualizada: ') . $correo . '. Entre en /plataforma.');

        return self::SUCCESS;
    }
}
