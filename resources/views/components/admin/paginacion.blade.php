{{--
    Paginación del panel (la misma de Personas, Empresas, Pagos…).
    Uso: <x-admin.paginacion :paginador="$filas" nombre="colaboradores" />
--}}
@props(['paginador', 'nombre' => 'registros'])

@once
    <style>
        .pg-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 2rem; height: 2rem; padding: 0 .5rem;
            border-radius: .375rem; font-size: .8rem; font-weight: 500; color: #cbd5e1; border: 1px solid #334155; transition: background .15s, color .15s; }
        .pg-btn:hover { background: #1e293b; color: #fff; }
        .pg-btn.active { background: #0891b2; color: #fff; border-color: #0891b2; }
        .pg-btn.disabled { opacity: .35; pointer-events: none; }
    </style>
@endonce

@if ($paginador->hasPages())
    <nav class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-4 border-t border-slate-800" aria-label="Paginación">
        <p class="text-xs text-slate-400">
            Mostrando <span class="text-slate-200 font-medium">{{ $paginador->firstItem() }}</span>–<span class="text-slate-200 font-medium">{{ $paginador->lastItem() }}</span>
            de <span class="text-slate-200 font-medium">{{ $paginador->total() }}</span> {{ $nombre }}
        </p>
        <div class="flex items-center gap-1 flex-wrap">
            <a href="{{ $paginador->previousPageUrl() ?? '#' }}" aria-label="Página anterior"
               class="pg-btn admin-focus {{ $paginador->onFirstPage() ? 'disabled' : '' }}" @if ($paginador->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>
                <x-icon name="chevron-left" class="w-4 h-4" />
            </a>
            @foreach ($paginador->getUrlRange(max(1, $paginador->currentPage() - 2), min($paginador->lastPage(), $paginador->currentPage() + 2)) as $pagina => $url)
                <a href="{{ $url }}" class="pg-btn admin-focus {{ $pagina == $paginador->currentPage() ? 'active' : '' }}"
                   @if ($pagina == $paginador->currentPage()) aria-current="page" @endif>{{ $pagina }}</a>
            @endforeach
            <a href="{{ $paginador->nextPageUrl() ?? '#' }}" aria-label="Página siguiente"
               class="pg-btn admin-focus {{ ! $paginador->hasMorePages() ? 'disabled' : '' }}" @if (! $paginador->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>
                <x-icon name="chevron-right" class="w-4 h-4" />
            </a>
        </div>
    </nav>
@endif
