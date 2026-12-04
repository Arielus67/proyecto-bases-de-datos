{{-- Titular del correo y, opcional, la línea que lo explica. --}}
@props(['bajada' => null])
<h1 style="margin:0 0 {{ $bajada ? '8px' : '20px' }};font-size:24px;line-height:1.25;font-weight:bold;color:#0f3b3a;letter-spacing:-0.01em;">{{ $slot }}</h1>
@if ($bajada)
    <p style="margin:0 0 22px;font-size:16px;color:#3f5a58;">{{ $bajada }}</p>
@endif
