@php
    $k = $contenido['kpis'];
    $pct = fn ($v, $d = 0) => $v === null ? '—' : number_format((float) $v, $d, ',', '.') . ' %';
    $num = fn ($v) => $v === null ? '—' : number_format((float) $v, 1, ',', '.');
    $titulos = ['colaborador' => 'Colaborador', 'programa' => 'Programa', 'licencia' => 'Licencia', 'avance' => 'Avance', 'ultima' => 'Última actividad', 'asistencia' => 'Asistencia', 'nota' => 'Nota'];
    $celda = 'padding:8px 10px;border-bottom:1px solid #e2e8f0;font-size:13px;color:#1e293b;';
@endphp
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>{{ $reporte->nombre }}</title></head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="640" cellpadding="0" cellspacing="0" style="max-width:640px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;">
    <tr><td style="background:#0f172a;padding:20px 24px;">
        <p style="margin:0;color:#67e8f9;font-size:12px;letter-spacing:1px;text-transform:uppercase;">NeuroManagement Chile</p>
        <h1 style="margin:6px 0 0;color:#ffffff;font-size:20px;">{{ $reporte->nombre }}</h1>
        <p style="margin:4px 0 0;color:#94a3b8;font-size:13px;">{{ $reporte->empresa?->razon_social }} · {{ now()->timezone($reporte->zona_horaria)->format('d/m/Y') }}</p>
    </td></tr>
    <tr><td style="padding:20px 24px 4px;">
        <p style="margin:0 0 14px;font-size:14px;color:#334155;">Hola {{ $contacto->nombre }}, este es el resumen {{ mb_strtolower($reporte->frecuenciaLabel()) }} de la formación de tus colaboradores.</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
            <tr>
                @foreach ([['Con licencia', $k['colaboradores']], ['Cupos en uso', $k['en_uso'] . ' / ' . $k['contratados']], ['Avance promedio', $pct($k['avance'], 1)], ['Completaron', $k['completaron']]] as [$etiqueta, $valor])
                    <td style="padding:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;" width="25%">
                        <p style="margin:0;font-size:11px;color:#64748b;">{{ $etiqueta }}</p>
                        <p style="margin:4px 0 0;font-size:18px;font-weight:bold;color:#0f172a;">{{ $valor }}</p>
                    </td>
                @endforeach
            </tr>
        </table>
    </td></tr>

    @if ($contenido['columnas'] !== [] && $contenido['filas'] !== [])
        <tr><td style="padding:16px 24px 4px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
                <tr>@foreach ($contenido['columnas'] as $c)<th align="left" style="padding:8px 10px;border-bottom:2px solid #cbd5e1;font-size:12px;color:#475569;">{{ $titulos[$c] }}</th>@endforeach</tr>
                @foreach ($contenido['filas'] as $f)
                    <tr>
                        @foreach ($contenido['columnas'] as $c)
                            <td style="{{ $celda }}">
                                @switch($c)
                                    @case('avance') @case('asistencia') {{ $pct($f[$c]) }} @break
                                    @case('nota') {{ $num($f[$c]) }} @break
                                    @default {{ $f[$c] ?? '—' }}
                                @endswitch
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </td></tr>
    @endif

    @if ($contenido['indicadores'] !== [])
        <tr><td style="padding:16px 24px 4px;">
            <p style="margin:0 0 8px;font-size:14px;font-weight:bold;color:#0f172a;">Indicadores de impacto</p>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
                <tr>@foreach (['Indicador', 'Antes', 'Después', 'Variación', 'Retorno'] as $t)<th align="left" style="padding:8px 10px;border-bottom:2px solid #cbd5e1;font-size:12px;color:#475569;">{{ $t }}</th>@endforeach</tr>
                @foreach ($contenido['indicadores'] as $i)
                    <tr>
                        <td style="{{ $celda }}">{{ $i['indicador'] }}</td>
                        <td style="{{ $celda }}">{{ $num($i['antes']) }}</td>
                        <td style="{{ $celda }}">{{ $num($i['despues']) }}</td>
                        <td style="{{ $celda }}">{{ $pct($i['variacion'], 1) }}</td>
                        <td style="{{ $celda }}">{{ $pct($i['roi'], 1) }}</td>
                    </tr>
                @endforeach
            </table>
        </td></tr>
    @endif

    <tr><td style="padding:18px 24px 22px;">
        <p style="margin:0;font-size:12px;color:#64748b;">Avance: módulos completados del programa. Información tratada por encargo de {{ $reporte->empresa?->razon_social }} (Ley 21.719).
            Recibes este correo porque figuras como destinatario de este reporte; para dejar de recibirlo, avísanos.</p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
