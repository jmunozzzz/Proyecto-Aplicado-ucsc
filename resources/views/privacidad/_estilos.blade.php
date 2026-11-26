@include('empresas._estilos')
<style>
    .badge-pendiente   { color: #fbbf24; }
    .badge-en_proceso  { color: #67e8f9; }
    .badge-respondida  { color: #34d399; }
    .badge-rechazada   { color: #94a3b8; }
    .plazo { display: inline-flex; align-items: center; gap: .35rem; font-size: .8125rem; font-weight: 500; white-space: nowrap; }
    .plazo-vencida    { color: #fca5a5; }
    .plazo-por_vencer { color: #fcd34d; }
    .plazo-al_dia     { color: #cbd5e1; }
    .plazo-cerrada    { color: #94a3b8; }
    .aviso-borrador { border-color: rgba(251, 191, 36, .3); }
    .paso-ok   { color: #34d399; }
    .paso-pend { color: #94a3b8; }
</style>
