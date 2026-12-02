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
        {--desactivar : Desactiva la cuenta en lugar de crearla}
        {--reiniciar-dos-pasos : Quita la verificación en dos pasos (teléfono perdido); se configura de nuevo al entrar}';

    protected $description = 'Crea o actualiza una cuenta de la consola de la plataforma (/plataforma)';

    public function handle(): int
    {
        $correo = mb_strtolower(trim((string) $this->argument('correo')));

        if ($this->option('desactivar') || $this->option('reiniciar-dos-pasos')) {
            $operador = OperadorPlataforma::where('correo', $correo)->first();

            if (! $operador) {
                $this->error('No existe esa cuenta.');

                return self::FAILURE;
            }

            if ($this->option('reiniciar-dos-pasos')) {
                \App\Support\Plataforma\DosPasosOperador::reiniciar($operador);
                $this->info('Verificación en dos pasos quitada. Al entrar a /plataforma se pedirá configurarla otra vez.');

                return self::SUCCESS;
            }

            // Siempre debe quedar al menos un operador activo
            if ($operador->esElUltimoActivo()) {
                $this->error('Es el único operador activo: cree otro antes de desactivar este.');

                return self::FAILURE;
            }

            $operador->update(['activo' => false]);
            $this->info('Cuenta desactivada.');

            return self::SUCCESS;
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
