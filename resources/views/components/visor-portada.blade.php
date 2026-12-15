{{-- Visor de portadas: cualquier miniatura abre la foto en grande con el evento "ver-portada". --}}
<div x-data="{ abierto: false, src: '', titulo: '' }"
    @ver-portada.window="src = $event.detail.src; titulo = $event.detail.titulo; abierto = true"
    @keydown.escape.window="abierto = false"
    x-show="abierto" x-transition.opacity style="display: none"
    class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/80 p-4"
    @click="abierto = false" role="dialog" aria-modal="true" :aria-label="titulo">
    <div class="relative flex max-h-full flex-col items-center gap-3" @click.stop>
        <img :src="src" :alt="'Portada de ' + titulo" class="max-h-[80vh] max-w-full rounded-lg bg-white object-contain shadow-2xl">
        <p class="text-center text-sm font-semibold text-white" x-text="titulo"></p>
        <button type="button" @click="abierto = false" aria-label="Cerrar"
            class="absolute -right-3 -top-3 flex h-9 w-9 items-center justify-center rounded-full bg-white text-lg font-bold text-slate-700 shadow hover:bg-slate-100">&times;</button>
    </div>
</div>
