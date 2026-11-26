<style>
    .stat-card { background: #0f172a; border: 1px solid #1e293b; border-radius: .75rem; padding: 1rem 1.125rem; }
    .nm-input-dark {
        width: 100%; min-height: 2.5rem; background: #0b1222; border: 1px solid #334155; border-radius: .5rem;
        color: #e2e8f0; padding: .5rem .85rem; font-size: .875rem; font-family: 'Inter', sans-serif; color-scheme: dark;
        transition: border-color .15s;
    }
    .nm-input-dark::placeholder { color: #64748b; }
    .nm-input-dark:hover { border-color: #475569; }
    .nm-input-dark:focus { outline: none; border-color: #06b6d4; }
    .nm-input-dark[aria-invalid="true"] { border-color: #f87171; }
    select.nm-input-dark { appearance: none; padding-right: 2.25rem; cursor: pointer;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke-width='2' stroke='%2394a3b8'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='m19.5 8.25-7.5 7.5-7.5-7.5'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right .7rem center; background-size: 1rem; }
    .nm-table { width: 100%; min-width: 600px; border-collapse: collapse; }
    .nm-table thead tr { border-bottom: 1px solid #1e293b; }
    .nm-table th { padding: .75rem 1rem; text-align: left; font-size: .75rem; font-weight: 500; color: #94a3b8; white-space: nowrap; }
    .nm-table th a { color: inherit; text-decoration: none; display: inline-flex; align-items: center; gap: .3rem; border-radius: .25rem; }
    .nm-table th a:hover { color: #fff; }
    .nm-table tbody tr { border-bottom: 1px solid #172033; transition: background .15s; }
    .nm-table tbody tr:last-child { border-bottom: none; }
    .nm-table tbody tr:hover { background: #111b2e; }
    .nm-table td { padding: .9rem 1rem; font-size: .875rem; vertical-align: middle; color: #cbd5e1; }
    .sort-asc::after  { content: ' ↑'; }
    .sort-desc::after { content: ' ↓'; }

    /* Estado: punto de color + texto (nunca solo color) */
    .badge { display: inline-flex; align-items: center; gap: .4rem; font-size: .8125rem; font-weight: 500; white-space: nowrap; color: #cbd5e1; }
    .badge::before { content: ''; width: .45rem; height: .45rem; border-radius: 9999px; background: currentColor; flex-shrink: 0; }
    .badge-prospecto      { color: #fbbf24; }
    .badge-cliente_activo { color: #34d399; }
    .badge-ex_cliente     { color: #94a3b8; }
    .badge-propuesta      { color: #67e8f9; }
    .badge-negociacion    { color: #fbbf24; }
    .badge-ganada         { color: #34d399; }
    .badge-perdida        { color: #f87171; }
    .badge-activo         { color: #34d399; }
    .badge-inactivo       { color: #94a3b8; }

    .btn-peligro { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; height: 2.5rem; padding: 0 1rem;
        border-radius: .5rem; border: 1px solid rgba(248, 113, 113, .4); color: #fca5a5; font-size: .875rem; font-weight: 500; transition: background .15s; }
    .btn-peligro:hover { background: rgba(248, 113, 113, .1); }
    .btn-peligro:disabled { opacity: .4; cursor: not-allowed; }
    .enlace-accion { font-size: .8125rem; font-weight: 500; color: #67e8f9; border-radius: .25rem; }
    .enlace-accion:hover { color: #a5f3fc; }

    .tag { display: inline-flex; align-items: center; padding: .15rem .6rem; border-radius: 9999px; font-size: .75rem; font-weight: 500;
        background: rgba(6, 182, 212, .1); color: #67e8f9; border: 1px solid rgba(6, 182, 212, .25); }

    .pg-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 2rem; height: 2rem; padding: 0 .5rem;
        border-radius: .375rem; font-size: .8rem; font-weight: 500; border: 1px solid #334155; color: #cbd5e1; background: transparent;
        text-decoration: none; transition: background .15s, color .15s; }
    .pg-btn:hover { background: #1e293b; color: #fff; }
    .pg-btn.active { background: #0891b2; color: #fff; border-color: #0891b2; }
    .pg-btn.disabled { opacity: .35; pointer-events: none; }

    .dato dt { font-size: .75rem; color: #94a3b8; }
    .dato dd { margin-top: .15rem; font-size: .875rem; color: #e2e8f0; overflow-wrap: anywhere; }

    .btn-sec { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; height: 2.5rem; padding: 0 1rem;
        border-radius: .5rem; border: 1px solid #334155; color: #e2e8f0; font-size: .875rem; font-weight: 500; transition: background .15s; }
    .btn-sec:hover { background: #1e293b; }
    .btn-pri { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; height: 2.5rem; padding: 0 1rem;
        border-radius: .5rem; background: #0891b2; color: #fff; font-size: .875rem; font-weight: 600; transition: background .15s; }
    .btn-pri:hover { background: #0e7490; }

    .campo-error { margin-top: .35rem; font-size: .75rem; color: #fda4af; }
    .campo-ayuda { margin-top: .35rem; font-size: .75rem; color: #64748b; }
</style>
