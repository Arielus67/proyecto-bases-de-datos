<?php

return [

    // Verificación en dos pasos (TOTP). obligatoria: «administradores», «todos» o «nadie».
    // Se considera administrador a quien tenga cualquiera de los permisos de la lista.
    'dos_pasos' => [
        // Apagada por defecto: no se pide código al entrar ni se ofrece activarla. SEGURIDAD_2FA=true la vuelve a encender
        'activa' => (bool) env('SEGURIDAD_2FA', false),
        'obligatoria' => env('SEGURIDAD_2FA_OBLIGATORIA', 'administradores'),
        'permisos_administrativos' => ['roles.crear', 'roles.editar', 'empleados.crear', 'empleados.editar', 'respaldos.restaurar', 'empresa.configurar'],
        // Minutos para escribir el código después de la contraseña
        'minutos_desafio' => 5,
        // Empresas (id_empresa, separados por coma) que no piden la 2FA: p. ej. la demo que se muestra a clientes
        'empresas_exentas' => array_values(array_filter(array_map('intval', explode(',', (string) env('SEGURIDAD_2FA_EMPRESAS_EXENTAS', ''))))),
    ],

    // Marca del software (quien lo desarrolla), distinta del nombre del restaurante que lo usa
    // Proxies inversos de confianza (TRUSTED_PROXIES, separados por coma, o *): detrás de Nginx o de un
    // túnel de Cloudflare se usan sus X-Forwarded-* (HTTPS y la IP real de cada dispositivo)
    'proxies_confiables' => env('TRUSTED_PROXIES'),

    'marca' => [
        'nombre' => env('SISTEMA_MARCA', 'Arqenta System'),
        'url' => env('SISTEMA_MARCA_URL'),
        // Correo de ventas: los botones «Elegir plan» de la página comercial abren un correo a esta dirección
        'correo' => env('SISTEMA_MARCA_CORREO', 'arqentasystem@gmail.com'),
        // WhatsApp de ventas (solo dígitos, con código de país); vacío para ocultar el botón
        'whatsapp' => preg_replace('/\D+/', '', (string) env('SISTEMA_MARCA_WHATSAPP', '50686913917')),
        // Quién vende los planes (aparece en las condiciones de contratación y lo exige la venta en línea)
        'razon_social' => env('SISTEMA_MARCA_RAZON_SOCIAL'),
        'cedula' => env('SISTEMA_MARCA_CEDULA'),
    ],

    // Página comercial con los planes en «/» para visitantes sin sesión. En la instalación de un
    // restaurante puede apagarse (false) para que «/» lleve directo al inicio de sesión.
    'pagina_comercial' => (bool) env('PAGINA_COMERCIAL', true),

    // Plataforma multiempresa: cada empresa cliente tiene su propia base (RestauranteDB_e<id>)
    // registrada en la base central (DB_CENTRAL_DATABASE). Con false, el sistema atiende a un
    // solo restaurante, la base de DB_DATABASE, como antes.
    'multiempresa' => [
        'activa' => (bool) env('MULTIEMPRESA', false),
        // Prefijo de las bases nuevas: RestauranteDB_e2, RestauranteDB_e3...
        'prefijo_base' => env('MULTIEMPRESA_PREFIJO_BASE', 'RestauranteDB_e'),
        // Días que se sigue operando con normalidad después del vencimiento del plan
        'dias_gracia' => (int) env('MULTIEMPRESA_DIAS_GRACIA', 7),
        // Días de vigencia del enlace para crear la contraseña del administrador nuevo
        'dias_enlace_bienvenida' => 7,
        // Minutos sin uso tras los que se cierra la sesión de la consola de la plataforma
        'minutos_consola' => (int) env('MULTIEMPRESA_MINUTOS_CONSOLA', 30),
    ],

    'impersonar_roles_sql' => (bool) env('DB_IMPERSONAR_ROLES', false),

    // Genera todos los enlaces con https:// (servidor detrás de un proxy con TLS)
    'forzar_https' => (bool) env('FORZAR_HTTPS', false),

    'respaldos' => [
        // Carpeta donde la aplicación guarda los respaldos .sql (mysqldump)
        'ruta' => env('DB_BACKUP_PATH', storage_path('app/respaldos')),
        // Carpeta con mysqldump.exe y mysql.exe; vacía = se buscan en el PATH
        'mysql_bin' => env('MYSQL_BIN_PATH', ''),
        // Cuenta administradora para mysqldump / mysql (restaurar recrea procedimientos y triggers
        // con DEFINER, algo que restaurante_app no puede hacer). Vacía = la misma cuenta de la aplicación.
        'usuario' => env('DB_BACKUP_USERNAME'),
        'contrasena' => env('DB_BACKUP_PASSWORD'),
        // Respaldo automático diario (php artisan schedule:run cada minuto, o schedule:work)
        'hora_automatica' => env('DB_BACKUP_HORA', '03:00'),
        // Cuántos respaldos automáticos se conservan (los manuales no se borran solos)
        'conservar' => (int) env('DB_BACKUP_CONSERVAR', 14),
        // Segunda copia fuera del equipo (unidad de red, disco externo, carpeta sincronizada). Vacía = sin copia
        'copia_externa' => env('DB_BACKUP_COPIA_EXTERNA', ''),
        // Si tiene valor, la copia externa se cifra con AES-256 (openssl) usando esta frase
        'frase_cifrado' => env('DB_BACKUP_FRASE', ''),
    ],

    'intervalo_actualizacion_ms' => 5000,

    'sesion_unica_minutos' => (int) env('SESION_UNICA_MINUTOS', 5),

    // Fondo de caja con el que se abre automáticamente el turno del cajero al iniciar sesión
    'caja_monto_inicial' => (float) env('CAJA_MONTO_INICIAL', 0),

    // Carpeta dentro de public/ donde se guardan las fotos de los productos
    'carpeta_fotos' => 'img/productos',

    // Consulta de cédulas al registrar clientes en la caja (App\Support\Padron). GoMeta carga el
    // padrón del TSE; sin llave permite 20 consultas cada 5 minutos por IP (llave gratuita en
    // https://apis.gometa.org/cedulas/signup). Hacienda es la fuente de respaldo.
    'padron' => [
        'gometa_url' => env('PADRON_GOMETA_URL', 'https://apis.gometa.org/cedulas'),
        'gometa_llave' => env('PADRON_GOMETA_LLAVE', ''),
        'hacienda_url' => env('PADRON_HACIENDA_URL', 'https://api.hacienda.go.cr/fe/ae'),
    ],

];
