Hola {{ $intento->persona->nombres }}:

@if ($recordatorio)
Te recordamos que la evaluación del módulo «{{ $intento->cuestionario->modulo->titulo }}» de {{ $intento->cuestionario->modulo->programa->nombre }} sigue pendiente. Puedes responderla hasta el {{ $intento->vence_en->timezone('America/Santiago')->format('d-m-Y') }}:
@elseif ($intento->numero > 1)
Se habilitó un nuevo intento para la evaluación del módulo «{{ $intento->cuestionario->modulo->titulo }}» de {{ $intento->cuestionario->modulo->programa->nombre }}.
@else
Completaste el módulo «{{ $intento->cuestionario->modulo->titulo }}» de {{ $intento->cuestionario->modulo->programa->nombre }}. Ahora responde su evaluación:
@endif

{{ $enlace }}

@if ($recordatorio)
- Este enlace reemplaza al del correo anterior. Si ya habías empezado, tus respuestas siguen guardadas.
@endif
- Tienes un solo intento. Puedes cerrar la página y continuar después con este mismo enlace, hasta que envíes tus respuestas.
- {{ $recordatorio ? 'El enlace es personal.' : "El enlace es personal y vence en {$dias} días." }}
- La nota va de 1,0 a 7,0. Tu empresa verá solo tu nota y si aprobaste.

Si no esperabas este correo, puedes ignorarlo.

NeuroManagement Chile
