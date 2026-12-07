@props(['visita'])

@php
    // Seguimiento de la visita (observación del jurado, TITA2).
    $estilos = [
        'programada' => ['Programada', 'bg-blue-50 text-blue-700 ring-blue-200'],
        'vencida' => ['Vencida', 'bg-amber-50 text-amber-800 ring-amber-200'],
        'realizada' => ['Realizada', 'bg-green-50 text-green-700 ring-green-200'],
        'cancelada' => ['Cancelada', 'bg-slate-100 text-slate-600 ring-slate-200'],
    ];
    [$texto, $clases] = $estilos[$visita->estado_seguimiento] ?? [ucfirst($visita->estado), 'bg-slate-100 text-slate-600 ring-slate-200'];
@endphp

<span {{ $attributes->class(['inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1', $clases]) }}>{{ $texto }}</span>
