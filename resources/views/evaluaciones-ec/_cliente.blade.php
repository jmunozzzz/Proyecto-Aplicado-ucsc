{{-- Vista de Evolución Consciente para una empresa cliente: la usan el portal de RRHH y la vista previa del
     panel interno. Variables de PanelEjecutivoEc::paraEmpresa(): $resumen, $modulos, $avance, $liderazgo y $minimo. --}}
@include('evaluaciones-ec._estilos')

@if ($resumen['personas_quiz'] + $resumen['personas_liderazgo'] === 0)
    <div class="panel p-8 text-center" id="evaluaciones-vacio">
        <x-icon name="chart-bar" class="w-8 h-8 mx-auto text-slate-600" />
        <p class="mt-3 text-white font-medium">Todavía no hay resultados de evaluaciones de sus colaboradores.</p>
        <p class="mt-1 text-sm text-slate-400 max-w-xl mx-auto">
            Aparecerán aquí cuando sus colaboradores respondan los quizzes de los módulos o el Test de Liderazgo.
        </p>
    </div>
@else
    <div class="grid grid-cols-2 gap-3 sm:gap-4">
        <div class="stat-card" data-kpi="personas-quiz">
            <p class="text-sm text-slate-400">Colaboradores que respondieron quizzes</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums">{{ $resumen['personas_quiz'] }}</p>
        </div>
        <div class="stat-card" data-kpi="personas-liderazgo">
            <p class="text-sm text-slate-400">Respondieron el Test de Liderazgo</p>
            <p class="mt-2 font-jakarta text-2xl font-semibold text-white tabular-nums">{{ $resumen['personas_liderazgo'] }}</p>
        </div>
    </div>

    <div class="ec-insuficiente" id="nota-confidencialidad">
        <x-icon name="lock" class="w-4 h-4 shrink-0 mt-0.5" />
        <span>
            Por confidencialidad, solo se muestran resultados del grupo y cada promedio necesita al menos {{ $minimo }} personas.
            No se muestran resultados individuales: cada colaborador recibe su propio informe.
        </span>
    </div>

    @include('evaluaciones-ec._resultados')
@endif
