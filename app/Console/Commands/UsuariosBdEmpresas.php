<?php

namespace App\Console\Commands;

use App\Models\EmpresaCliente;
use App\Support\Inquilino;
use App\Support\RespaldoMysql;
use App\Support\UsuarioBdEmpresa;
use Illuminate\Console\Command;

/**
 * Da a cada empresa su propio usuario de MySQL (auditoría AUD-04) y le pasa los permisos que
 * tenían los roles compartidos sobre su base. Se puede repetir: también vuelve a sincronizar
 * las contraseñas (derivadas de APP_KEY) si APP_KEY cambió. La empresa principal no cambia.
 */
class UsuariosBdEmpresas extends Command
{
    protected $signature = 'empresas:usuarios-bd';

    protected $description = 'Crea o sincroniza el usuario de MySQL propio de cada empresa';

    public function handle(): int
    {
        if (! Inquilino::habilitado()) {
            $this->info('La plataforma multiempresa no está activa: no hay nada que hacer.');

            return self::SUCCESS;
        }

        UsuarioBdEmpresa::asegurarColumna();
        $bases = array_map('strtolower', array_filter(preg_split('/\R/', trim(RespaldoMysql::ejecutarSql('SHOW DATABASES;')))));
        $fallas = 0;

        foreach (EmpresaCliente::orderBy('id_empresa')->get() as $empresa) {
            if (UsuarioBdEmpresa::usuario($empresa->base_datos) === null) {
                continue; // la principal sigue con el usuario de la aplicación
            }

            if (! in_array(strtolower($empresa->base_datos), $bases, true)) {
                $this->warn("{$empresa->nombre}: la base {$empresa->base_datos} no existe; se omite.");

                continue;
            }

            try {
                $movidos = UsuarioBdEmpresa::asegurar($empresa);
                $this->line("{$empresa->nombre}: usuario " . UsuarioBdEmpresa::usuario($empresa->base_datos) . " listo ({$movidos} permisos pasados de los roles compartidos).");
            } catch (\Throwable $e) {
                $fallas++;
                $this->error("{$empresa->nombre}: " . $e->getMessage());
            }
        }

        return $fallas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
