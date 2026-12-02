<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Consulta de cédulas costarricenses para llenar el nombre del cliente en la caja.
 *
 * El Registro Civil (TSE) no publica una API; se usa el servicio público de GoMeta, que carga
 * el padrón del TSE y hace de caché del API de contribuyentes de Hacienda. Si GoMeta no
 * responde, se consulta directamente a Hacienda (solo conoce a los inscritos como
 * contribuyentes). Las respuestas se guardan en caché un día; el resultado es una sugerencia
 * que el cajero confirma o corrige antes de guardar.
 */
final class Padron
{
    /**
     * @return array{cedula: string, nombre: string, apellido: string, completo: string, tipo: string, fuente: string}|null
     *         null si la cédula no aparece en ninguna fuente
     *
     * @throws \RuntimeException si ninguna fuente respondió
     */
    public static function consultar(string $cedula): ?array
    {
        $cedula = self::normalizar($cedula);

        if (! preg_match('/^\d{9,12}$/', $cedula)) {
            throw new \InvalidArgumentException('La cédula debe tener entre 9 y 12 dígitos, sin guiones.');
        }

        $guardado = Cache::get('padron.' . $cedula);

        if (is_array($guardado)) {
            return $guardado['encontrado'] ? $guardado['datos'] : null;
        }

        $respondio = false;
        $datos = null;

        foreach (['gometa', 'hacienda'] as $fuente) {
            try {
                $datos = self::$fuente($cedula);
                $respondio = true;
            } catch (\Throwable $e) {
                Log::info('Padrón: la fuente ' . $fuente . ' no respondió', ['error' => $e->getMessage()]);

                continue;
            }

            if ($datos !== null) {
                break;
            }
        }

        if (! $respondio) {
            throw new \RuntimeException('No se pudo consultar el padrón en este momento. Escriba el nombre a mano.');
        }

        Cache::put('padron.' . $cedula, ['encontrado' => $datos !== null, 'datos' => $datos], now()->addDay());

        return $datos;
    }

    public static function normalizar(string $cedula): string
    {
        return preg_replace('/[\s\-.]/', '', trim($cedula));
    }

    /** Cédula jurídica: 10 dígitos que empiezan con 2 (Gobierno), 3 (sociedades) o 4 (autónomas). */
    public static function esJuridica(string $cedula): bool
    {
        return (bool) preg_match('/^[234]\d{9}$/', self::normalizar($cedula));
    }

    private static function gometa(string $cedula): ?array
    {
        $url = rtrim((string) config('restaurante.padron.gometa_url'), '/') . '/' . $cedula;
        $llave = (string) config('restaurante.padron.gometa_llave');

        $respuesta = self::http()->get($url, $llave !== '' ? ['key' => $llave] : []);

        if (! $respuesta->successful()) {
            throw new \RuntimeException('HTTP ' . $respuesta->status());
        }

        $resultados = (array) $respuesta->json('results', []);

        foreach ($resultados as $r) {
            if (! is_array($r)) {
                continue;
            }

            if (isset($r['cedula']) && self::normalizar((string) $r['cedula']) !== '' && ! str_starts_with(self::normalizar((string) $r['cedula']), $cedula)) {
                continue;
            }

            $nombre = self::texto($r['firstname'] ?? trim(($r['firstname1'] ?? '') . ' ' . ($r['firstname2'] ?? '')));
            $apellido = self::texto($r['lastname'] ?? trim(($r['lastname1'] ?? '') . ' ' . ($r['lastname2'] ?? '')));
            $completo = self::texto($r['fullname'] ?? ($r['nombre'] ?? trim($nombre . ' ' . $apellido)));

            if ($completo === '' && $nombre === '') {
                continue;
            }

            $tipo = self::tipo($r['guess_type'] ?? $respuesta->json('tipoIdentificacion'), $cedula);

            return self::armar($cedula, $completo, $nombre, $apellido, 'GoMeta (padrón del TSE)', $tipo);
        }

        // Algunas respuestas traen el nombre arriba, sin «results»
        $arriba = self::texto((string) $respuesta->json('nombre', ''));

        return $arriba !== ''
            ? self::armar($cedula, $arriba, '', '', 'GoMeta (padrón del TSE)', self::tipo($respuesta->json('tipoIdentificacion'), $cedula))
            : null;
    }

    private static function hacienda(string $cedula): ?array
    {
        $respuesta = self::http()->get((string) config('restaurante.padron.hacienda_url'), ['identificacion' => $cedula]);

        if ($respuesta->status() === 404) {
            return null;
        }

        if (! $respuesta->successful()) {
            throw new \RuntimeException('HTTP ' . $respuesta->status());
        }

        $nombre = self::texto((string) $respuesta->json('nombre', ''));

        return $nombre !== ''
            ? self::armar($cedula, $nombre, '', '', 'Hacienda (contribuyentes)', self::tipo($respuesta->json('tipoIdentificacion'), $cedula))
            : null;
    }

    /**
     * Reparte el nombre en «nombre» y «apellido» como los guarda CLIENTE. En personas físicas
     * los dos últimos términos son los apellidos; en jurídicas el último término (S.A., S.R.L.)
     * va en «apellido» para que juntos reproduzcan la razón social exacta.
     */
    private static function armar(string $cedula, string $completo, string $nombre, string $apellido, string $fuente, string $tipo): array
    {
        $juridica = $tipo === 'JURIDICA';

        if ($nombre === '' || $apellido === '') {
            $partes = preg_split('/\s+/', $completo) ?: [];
            $cuantos = $juridica ? 1 : (count($partes) >= 3 ? 2 : 1);

            if (count($partes) > $cuantos) {
                $apellido = implode(' ', array_slice($partes, -$cuantos));
                $nombre = implode(' ', array_slice($partes, 0, -$cuantos));
            } else {
                $nombre = $completo;
                $apellido = '';
            }
        }

        $titulo = fn (string $t) => $juridica ? $t : mb_convert_case(mb_strtolower($t), MB_CASE_TITLE);

        return [
            'cedula' => $cedula,
            'nombre' => mb_substr($titulo($nombre), 0, 50),
            'apellido' => mb_substr($titulo($apellido), 0, 50),
            'completo' => $titulo($completo !== '' ? $completo : trim($nombre . ' ' . $apellido)),
            'tipo' => $tipo,
            'fuente' => $fuente,
        ];
    }

    /** Tipo de identificación según la fuente (FISICA, JURIDICA, DIMEX, NITE) o, si no lo dice, el número. */
    private static function tipo(mixed $valor, string $cedula): string
    {
        $valor = strtoupper(trim((string) $valor));
        $codigos = ['01' => 'FISICA', '02' => 'JURIDICA', '03' => 'DIMEX', '04' => 'NITE'];

        if (isset($codigos[$valor])) {
            return $codigos[$valor];
        }

        if (in_array($valor, $codigos, true)) {
            return $valor;
        }

        return match (true) {
            self::esJuridica($cedula) => 'JURIDICA',
            strlen($cedula) >= 11 => 'DIMEX',
            default => 'FISICA',
        };
    }

    private static function texto(mixed $valor): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $valor));
    }

    private static function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::timeout(8)->connectTimeout(4)->acceptJson();
    }
}
