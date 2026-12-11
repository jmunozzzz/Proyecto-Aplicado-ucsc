@include('empresas._estilos')
<style>
    /* Estados del acceso: punto de color + texto (nunca solo color) */
    .badge-acc-activo        { color: #34d399; }
    .badge-acc-pendiente     { color: #67e8f9; }
    .badge-acc-suspendido    { color: #fbbf24; }
    .badge-acc-revocado      { color: #f87171; }
    .badge-acc-inactivo      { color: #94a3b8; }
    .badge-acc-inconsistente { color: #fb923c; }
    .badge-op-fallida        { color: #f87171; }
    .badge-op-pendiente,
    .badge-op-en_proceso     { color: #fbbf24; }
    .badge-op-completada     { color: #34d399; }
    .badge-op-cancelada      { color: #94a3b8; }

    .origen { display: inline-flex; align-items: center; gap: .3rem; font-size: .75rem; color: #94a3b8; white-space: nowrap; }

    /* Pestañas Accesos / Requiere atención */
    .acc-tabs { display: flex; gap: .25rem; border-bottom: 1px solid #1e293b; }
    .acc-tab {
        display: inline-flex; align-items: center; gap: .5rem;
        padding: .625rem .875rem; margin-bottom: -1px;
        font-size: .875rem; font-weight: 500; color: #94a3b8;
        border-bottom: 2px solid transparent; text-decoration: none;
    }
    .acc-tab:hover { color: #e2e8f0; }
    .acc-tab[aria-current="page"] { color: #fff; border-bottom-color: #06b6d4; }
    .acc-contador {
        min-width: 1.25rem; padding: 0 .375rem; border-radius: 9999px;
        font-size: .7rem; line-height: 1.25rem; text-align: center;
        background: #1e293b; color: #cbd5e1;
    }
    .acc-contador.alerta { background: rgba(251, 146, 60, .15); color: #fdba74; }

    .error-op { font-size: .75rem; color: #fca5a5; max-width: 28rem; overflow-wrap: anywhere; }
</style>
