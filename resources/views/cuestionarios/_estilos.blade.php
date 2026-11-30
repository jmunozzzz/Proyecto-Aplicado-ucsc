@include('empresas._estilos')
<style>
    .badge-borrador  { color: #fbbf24; }
    .badge-publicado { color: #34d399; }
    .badge-sin       { color: #94a3b8; }

    .pregunta-card { border: 1px solid #1e293b; border-radius: .75rem; background: #0b1222; }
    .alt-item { display: flex; align-items: flex-start; gap: .6rem; padding: .45rem .65rem; border-radius: .5rem; font-size: .875rem; color: #cbd5e1; }
    .alt-item.correcta { background: rgba(16, 185, 129, .08); color: #d1fae5; }
    .alt-marca { width: 1.25rem; height: 1.25rem; flex-shrink: 0; margin-top: .05rem; }

    .icon-btn { display: inline-flex; align-items: center; justify-content: center; width: 2.25rem; height: 2.25rem; border-radius: .5rem;
        border: 1px solid #334155; color: #cbd5e1; transition: background .15s, color .15s; }
    .icon-btn:hover { background: #1e293b; color: #fff; }
    .icon-btn:disabled { opacity: .35; cursor: not-allowed; }
    .icon-btn.peligro { border-color: rgba(248, 113, 113, .4); color: #fca5a5; }
    .icon-btn.peligro:hover { background: rgba(248, 113, 113, .1); }

    .regla { display: flex; justify-content: space-between; gap: 1rem; padding: .55rem 0; border-bottom: 1px solid #172033; font-size: .875rem; }
    .regla:last-child { border-bottom: none; }
    .regla dt { color: #94a3b8; }
    .regla dd { color: #f1f5f9; font-weight: 500; text-align: right; }

    .tabla-notas { width: 100%; border-collapse: collapse; font-size: .8125rem; }
    .tabla-notas th { text-align: left; font-weight: 500; color: #94a3b8; padding: .35rem .5rem; border-bottom: 1px solid #1e293b; }
    .tabla-notas td { padding: .3rem .5rem; color: #cbd5e1; border-bottom: 1px solid #111b2e; font-variant-numeric: tabular-nums; }
    .tabla-notas tr.reprueba td.nota { color: #fca5a5; }
    .tabla-notas tr.aprueba td.nota { color: #6ee7b7; }

    details.desplegable > summary { list-style: none; cursor: pointer; }
    details.desplegable > summary::-webkit-details-marker { display: none; }
    details.desplegable[open] .chevron { transform: rotate(180deg); }
</style>
