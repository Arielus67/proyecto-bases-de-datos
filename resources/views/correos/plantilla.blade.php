{{-- Plantilla común de los correos, con la identidad de Arqenta System (DESIGN.md: niebla, tinta, hondo y el verde de acción).
     Estilos en línea y tablas: los clientes de correo (Gmail, Outlook) no cargan hojas de estilo ni SVG.
     Secciones: previa (texto que muestra la bandeja), encabezado (opcional: reemplaza el logo), contenido y pie (opcional). --}}
@php
    $fuente = "'Schibsted Grotesk','Segoe UI',Roboto,Helvetica,Arial,sans-serif";
    $sitio = rtrim((string) config('app.url'), '/');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'en' ? 'en' : 'es' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>@yield('titulo', 'Arqenta System')</title>
</head>
<body style="margin:0;padding:0;background:#f5f8f7;font-family:{{ $fuente }};color:#0f3b3a;line-height:1.5;-webkit-text-size-adjust:100%;">
    <div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;">@yield('previa')&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f8f7;">
        <tr>
            <td align="center" style="padding:32px 12px 40px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;">
                    <tr>
                        <td style="background:#ffffff;border:1px solid #dde6e3;border-radius:14px 14px 0 0;border-bottom:0;padding:28px 36px 22px;">
                            @hasSection('encabezado')
                                @yield('encabezado')
                            @else
                                <a href="{{ $sitio }}" style="text-decoration:none;">
                                    <img src="{{ $sitio }}/img/correo/arqenta-system.png" width="157" height="48" alt="Arqenta System" style="display:block;border:0;width:157px;height:48px;">
                                </a>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#ffffff;border-left:1px solid #dde6e3;border-right:1px solid #dde6e3;padding:0 36px;">
                            <div style="height:1px;line-height:1px;font-size:1px;background:#eaf0ee;">&nbsp;</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#ffffff;border-left:1px solid #dde6e3;border-right:1px solid #dde6e3;padding:28px 36px 32px;font-size:16px;color:#3f5a58;">
                            @yield('contenido')
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#0c2f2e;border-radius:0 0 14px 14px;padding:22px 36px 24px;font-size:13px;line-height:1.55;color:#a9c9c4;">
                            @hasSection('pie')
                                @yield('pie')
                            @else
                                <p style="margin:0 0 4px;color:#d3e6e2;font-weight:bold;">Arqenta System</p>
                                <p style="margin:0;">{{ __('Sistema para restaurantes en Costa Rica: pedidos, cocina, caja y factura electrónica.') }}</p>
                            @endif
                            <p style="margin:10px 0 0;"><a href="{{ $sitio }}" style="color:#3ccb98;text-decoration:none;font-weight:bold;">{{ preg_replace('#^https?://#', '', $sitio) }}</a></p>
                        </td>
                    </tr>
                    @hasSection('nota')
                        <tr>
                            <td style="padding:16px 36px 0;font-size:12px;line-height:1.5;color:#5a7270;text-align:center;">@yield('nota')</td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
