{{-- Aplicación instalable: manifiesto, íconos y registro del service worker (public/js/pwa.js) --}}
<link rel="manifest" href="{{ route('pwa.manifiesto') }}">
<link rel="apple-touch-icon" href="{{ asset('img/pwa/apple-touch-icon.png') }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ \App\Http\Controllers\PwaController::nombreSistema() }}">
<meta name="application-name" content="{{ \App\Http\Controllers\PwaController::nombreSistema() }}">
<script src="{{ asset('js/pwa.js') }}?v={{ @filemtime(public_path('js/pwa.js')) }}" defer></script>
