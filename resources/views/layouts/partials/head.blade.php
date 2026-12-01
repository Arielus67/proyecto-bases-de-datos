<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#234C3B">

<title>@yield('titulo', 'Inicio') · {{ config('app.name') }}</title>

<link rel="shortcut icon" href="{{ asset('img/marca/favicon.png') }}">
@include('layouts.partials.pwa')
<link rel="stylesheet" href="{{ asset('vendor/fuentes/fuentes.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/tabler-icons/tabler-icons.min.css') }}">

<link rel="stylesheet" href="{{ asset('css/sistema/tokens.css') }}">
<link rel="stylesheet" href="{{ asset('css/sistema/base.css') }}">
<link rel="stylesheet" href="{{ asset('css/sistema/animaciones.css') }}">
<link rel="stylesheet" href="{{ asset('css/sistema/componentes.css') }}">
