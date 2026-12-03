<?php

/*
|--------------------------------------------------------------------------
| Planes de suscripción de Arqenta System (página comercial)
|--------------------------------------------------------------------------
|
| Precios en colones costarricenses (CRC), sin IVA. El plan anual equivale a
| pagar 10 meses (≈ 17 % de descuento) y se expresa como precio mensual exacto
| para que la comparación sea transparente. Se cobran en colones con ONVO Pay.
|
| Cada plan incluye cuentas de administrador y un número de usuarios del
| personal por rol (mesero, cajero, cocina). Usuarios adicionales de
| cualquier rol se cobran aparte, por mes.
|
| Razonamiento de precios (mercado de restaurantes pequeños y medianos en
| Costa Rica y Centroamérica):
|  - Esencial: una soda o cafetería con un turno; menos que el costo de un
|    rollo de papel térmico diario. Cubre lo básico para dejar la libreta.
|  - Profesional: restaurante de 10–20 mesas con inventario y recetas; es el
|    plan recomendado porque el control de insumos suele pagar el plan solo.
|  - Premium: restaurante con varios turnos y auditoría; incluye instalación,
|    capacitación y soporte prioritario, que es lo que más cuesta prestar.
|
*/

return [

    'moneda' => 'CRC',
    'simbolo' => '₡',
    'meses_gratis_anual' => 2,
    // IVA de Costa Rica que se suma a los precios (solo para mostrar el total al cliente)
    'iva_porcentaje' => 13,

    'roles' => [
        'administrador' => ['nombre' => 'Administrador', 'plural' => 'Administradores', 'icono' => 'escudo'],
        'mesero' => ['nombre' => 'Mesero', 'plural' => 'Meseros', 'icono' => 'bandeja'],
        'cajero' => ['nombre' => 'Cajero', 'plural' => 'Cajeros', 'icono' => 'caja'],
        'cocina' => ['nombre' => 'Cocina', 'plural' => 'Cocina', 'icono' => 'cocina'],
    ],

    'lista' => [
        'esencial' => [
            'nombre' => 'Esencial',
            'descripcion' => 'Para sodas, cafeterías y locales pequeños que quieren dejar la libreta.',
            'mensual' => 12900,
            'anual' => 129000,
            'usuarios' => ['administrador' => 1, 'mesero' => 1, 'cajero' => 1, 'cocina' => 1],
            'usuario_extra' => 2900,
            'destacado' => false,
            'incluye' => [
                'Toma de pedidos por mesa desde celular o tablet',
                'Caja con efectivo, tarjeta y SINPE Móvil',
                'Pantalla de cocina con las comandas y sus notas',
                'Menú con categorías y fotos',
                'Tiquetes con IVA y servicio',
                'Reporte de ventas del día',
                'Respaldo automático diario',
            ],
        ],

        'profesional' => [
            'nombre' => 'Profesional',
            'descripcion' => 'Para restaurantes que necesitan controlar inventario, turnos y costos.',
            'mensual' => 24900,
            'anual' => 249000,
            'usuarios' => ['administrador' => 1, 'mesero' => 4, 'cajero' => 2, 'cocina' => 2],
            'usuario_extra' => 2500,
            'destacado' => true,
            'incluye_anterior' => 'Todo lo de Esencial, más:',
            'incluye' => [
                'Inventario de insumos con recetas que descuentan solas',
                'Alertas de existencias bajas',
                'Turnos de caja con cierre y supervisión',
                'Clientes frecuentes',
                'Panel y reportes de ventas por período y producto',
                'Roles y permisos a la medida',
                'Soporte por correo en horario hábil',
            ],
        ],

        'premium' => [
            'nombre' => 'Premium',
            'descripcion' => 'Para restaurantes con varios turnos que necesitan auditoría y acompañamiento.',
            'mensual' => 46900,
            'anual' => 469000,
            'usuarios' => ['administrador' => 2, 'mesero' => 10, 'cajero' => 3, 'cocina' => 5],
            'usuario_extra' => 1900,
            'destacado' => false,
            'incluye_anterior' => 'Todo lo de Profesional, más:',
            'incluye' => [
                'Bitácora de auditoría de cada cambio',
                'Verificación en dos pasos para todo el personal',
                'Respaldos cifrados con copia fuera del servidor',
                'Restauración de respaldos asistida',
                'Instalación y capacitación del personal incluidas',
                'Soporte prioritario por WhatsApp, 7 días',
            ],
        ],
    ],

    // Lo que cada plan NO incluye, como permisos del sistema (se admite el comodín «modulo.*»).
    // Un permiso bloqueado no aparece en el menú ni deja entrar a su pantalla, aunque el rol lo tenga.
    // Debe coincidir con la tabla «comparacion» de abajo.
    'restricciones' => [
        'esencial' => [
            'insumos.*', 'recetas.*', 'alertas.*',          // Inventario y recetas
            'turnos.*',                                     // Turnos de caja con supervisión
            'clientes.*',                                   // Clientes frecuentes
            'reportes.*',                                   // Reportes por período y producto
            'roles.crear', 'roles.editar', 'roles.eliminar', // Roles y permisos a la medida
            'auditoria.*',                                  // Bitácora de auditoría
            'respaldos.restaurar',                          // Restauración asistida
        ],
        'profesional' => [
            'auditoria.*',
            'respaldos.restaurar',
        ],
        'premium' => [],
    ],

    // Tabla comparativa: [texto, esencial, profesional, premium]; true/false o un texto
    'comparacion' => [
        ['Pedidos por mesa, caja y cocina', true, true, true],
        ['Tiquetes con IVA y servicio', true, true, true],
        ['Respaldo automático diario', true, true, true],
        ['Inventario y recetas', false, true, true],
        ['Turnos de caja', false, true, true],
        ['Reportes avanzados', false, true, true],
        ['Roles y permisos a la medida', false, true, true],
        ['Bitácora de auditoría', false, false, true],
        ['Respaldos cifrados fuera del servidor', false, false, true],
        ['Instalación y capacitación', 'Guía en línea', 'Guía en línea', 'Incluidas'],
        ['Soporte', 'Centro de ayuda', 'Correo, horario hábil', 'WhatsApp, 7 días'],
    ],

    'preguntas' => [
        ['¿Puedo cambiar de plan después?', 'Sí. Puede subir de plan en cualquier momento y se cobra solo la diferencia proporcional del período. Al bajar de plan, el cambio aplica en la siguiente renovación.'],
        ['¿Qué pasa si necesito más usuarios?', 'Agregue los que necesite, de cualquier rol, por el precio de usuario adicional de su plan. Por ejemplo, un mesero extra para la temporada alta y lo quita cuando ya no lo ocupe.'],
        ['¿Los precios incluyen IVA?', 'No. Los precios están en colones y se les suma el IVA vigente (13 % en Costa Rica). El total con IVA se muestra antes de pagar.'],
        ['¿Hay permanencia mínima?', 'El plan mensual no tiene permanencia: lo cancela cuando quiera. El plan anual se paga por adelantado con el equivalente a 2 meses gratis.'],
        ['¿Emite factura electrónica?', 'El sistema ya genera y firma el tiquete, la factura y la nota de crédito electrónicos (versión 4.4) y los envía a Hacienda al cobrar. Estamos terminando la certificación con el ambiente de pruebas de Hacienda, así que todavía no la activamos en restaurantes: le avisamos cuando esté lista. Para usarla necesitará su usuario de ATV y su llave criptográfica; si no sabe dónde sacarlos, le explicamos.'],
        ['¿Sirve en mi provincia?', 'Sí. Funciona por internet, así que sirve igual en San José, Heredia, Alajuela, Cartago, Guanacaste, Puntarenas o Limón. La activación se coordina por WhatsApp o correo, sin importar dónde esté.'],
        ['¿Necesito comprar equipo especial?', 'No. Funciona en el navegador del celular, la tablet o la computadora que ya tenga. Para los tiquetes, la impresora térmica se conecta por Bluetooth o USB desde la caja; en iPhone se imprime con AirPrint.'],
        ['¿Qué pasa con mis datos si cancelo?', 'Le entregamos un respaldo completo de su información. Los datos personales de sus clientes se manejan según la Ley 8968 de protección de datos.'],
    ],
];
