@include('empresas._estilos')
<style>
    /* Estados de la cohorte y de la inscripción: punto de color + texto (nunca solo color) */
    .badge-planificada { color: #67e8f9; }
    .badge-activa      { color: #34d399; }
    .badge-finalizada  { color: #94a3b8; }
    .badge-cancelada   { color: #f87171; }
    .badge-inscrito    { color: #67e8f9; }
    .badge-aprobado    { color: #34d399; }
    .badge-reprobado   { color: #fbbf24; }
    .badge-retirado    { color: #94a3b8; }
    .badge-vigente     { color: #34d399; }
    .badge-suspendido  { color: #fbbf24; }
    .badge-cerrado     { color: #94a3b8; }

    .sence-alerta { display: inline-flex; align-items: center; gap: .3rem; font-size: .75rem; font-weight: 500; color: #fcd34d; white-space: nowrap; }
    .sence-ok     { display: inline-flex; align-items: center; gap: .3rem; font-size: .75rem; font-weight: 500; color: #6ee7b7; white-space: nowrap; }

    .barra { height: .375rem; border-radius: 9999px; background: #1e293b; overflow: hidden; }
    .barra > span { display: block; height: 100%; border-radius: 9999px; background: #06b6d4; }
    .barra.llena > span { background: #f59e0b; }

    .nm-input-dark:disabled { opacity: .6; cursor: not-allowed; }
</style>
