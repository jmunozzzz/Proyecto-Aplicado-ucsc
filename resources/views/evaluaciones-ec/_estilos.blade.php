{{-- Estilos del panel de Evolución Consciente. Gráficos sobre la superficie oscura del panel (#0f172a):
     una serie = #338ced; escala ordinal de 4 tramos (menor → mayor) = #1757ac, #338ced, #6aabf1, #b6d5f8
     (validada con el validador de paletas: un tono, luminosidad monótona y contraste ≥ 2:1 con la superficie). --}}
<style>
    .ec-tabs { display: flex; gap: .25rem; border-bottom: 1px solid #1e293b; }
    .ec-tab { display: inline-flex; align-items: center; gap: .5rem; padding: .625rem .875rem; margin-bottom: -1px;
        font-size: .875rem; font-weight: 500; color: #94a3b8; border-bottom: 2px solid transparent; text-decoration: none; }
    .ec-tab:hover { color: #e2e8f0; }
    .ec-tab[aria-current="page"] { color: #fff; border-bottom-color: #06b6d4; }

    .ec-nota { font-size: .75rem; color: #94a3b8; }
    .ec-insuficiente { display: flex; gap: .5rem; align-items: flex-start; padding: .75rem .875rem; border-radius: .5rem;
        background: #0b1222; border: 1px solid #1e293b; font-size: .8125rem; color: #94a3b8; }

    /* Barras horizontales (una serie) y pesas (inicial → final) */
    .ecb { display: grid; grid-template-columns: minmax(7rem, 15rem) minmax(0, 1fr); column-gap: .875rem; }
    .ecb-fila { display: contents; }
    .ecb-etq { font-size: .8125rem; color: #cbd5e1; padding: .3rem 0; line-height: 1.25; align-self: center; }
    .ecb-etq small { color: #64748b; font-size: .7rem; margin-right: .25rem; font-variant-numeric: tabular-nums; }
    .ecb-pista { position: relative; min-height: 1.875rem; margin-right: 3.25rem; }
    .ecb-grid { position: absolute; top: 0; bottom: 0; width: 1px; background: #1e293b; }
    .ecb-barra { position: absolute; left: 0; top: 50%; height: 12px; transform: translateY(-50%);
        background: #338ced; border-radius: 0 4px 4px 0; min-width: 2px; }
    .ecb-valor { position: absolute; top: 50%; transform: translateY(-50%); padding-left: .375rem;
        font-size: .75rem; color: #e2e8f0; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ecb-eje { position: relative; height: 1.25rem; margin-right: 3.25rem; }
    .ecb-eje span { position: absolute; transform: translateX(-50%); font-size: .6875rem; color: #64748b; font-variant-numeric: tabular-nums; }
    .ecb-eje span:first-child { transform: none; }
    .ecb-fila:hover .ecb-etq { color: #fff; }
    .ecb-fila:hover .ecb-barra { background: #519ced; }

    .ecd-linea { position: absolute; top: 50%; height: 2px; transform: translateY(-50%); background: #475569; border-radius: 2px; }
    .ecd-punto { position: absolute; top: 50%; width: 10px; height: 10px; border-radius: 9999px;
        transform: translate(-50%, -50%); box-shadow: 0 0 0 2px #0f172a; }
    .ecd-punto.ini { background: #338ced; }
    .ecd-punto.fin { background: #b6d5f8; }

    /* Barra segmentada (distribución por nivel o rango) */
    .ecs { display: flex; gap: 2px; height: 12px; width: 100%; }
    .ecs-seg { min-width: 3px; }
    .ecs-seg:first-child { border-radius: 4px 0 0 4px; }
    .ecs-seg:last-child { border-radius: 0 4px 4px 0; }
    .ecs-seg:only-child { border-radius: 4px; }
    .ecs-seg:hover { filter: brightness(1.15); }
    .ec-t1 { background: #1757ac; } .ec-t2 { background: #338ced; } .ec-t3 { background: #6aabf1; } .ec-t4 { background: #b6d5f8; }
    .ec-leyenda { display: flex; flex-wrap: wrap; gap: .375rem 1rem; font-size: .75rem; color: #cbd5e1; }
    .ec-leyenda span { display: inline-flex; align-items: center; gap: .375rem; }
    .ec-leyenda i { width: .625rem; height: .625rem; border-radius: 2px; display: inline-block; }
    .ec-leyenda i.punto { border-radius: 9999px; }
    .ec-leyenda i.ini { background: #338ced; } .ec-leyenda i.fin { background: #b6d5f8; }

    .ec-tabla summary { cursor: pointer; font-size: .75rem; color: #67e8f9; width: max-content; }
    .ec-tabla summary:hover { text-decoration: underline; }
    .ec-tabla table { min-width: 0; margin-top: .5rem; font-size: .8125rem; }
    .ec-tabla th, .ec-tabla td { padding: .375rem .5rem; text-align: left; }
    .ec-tabla td.num, .ec-tabla th.num { text-align: right; font-variant-numeric: tabular-nums; }

    @media (max-width: 640px) {
        .ecb { grid-template-columns: minmax(0, 1fr); }
        .ecb-etq { padding-bottom: 0; }
    }
</style>
