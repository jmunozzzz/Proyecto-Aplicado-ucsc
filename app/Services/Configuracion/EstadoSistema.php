<?php

namespace App\Services\Configuracion;

use App\Support\RegistroTareas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Estado del sistema para la pantalla de Configuración (solo lectura): integraciones, tareas
 * programadas, colas, correo y entorno. Nunca muestra claves ni tokens: solo si están configurados.
 *
 * Cada revisión es ['titulo', 'estado' (ok|aviso|error|apagado), 'resumen', 'detalle' (?string), 'enlace' (?string)].
 */
class EstadoSistema
{
    public const ESTADOS = [
        'ok'      => 'Funcionando',
        'aviso'   => 'Revisar',
        'error'   => 'Con problemas',
        'apagado' => 'Sin configurar',
    ];

    /** Correos que no salen de la aplicación: se escriben en el log o quedan en memoria. */
    public const MAILERS_SIN_ENVIO = ['log', 'array'];

    /** @return array<string, array{titulo: string, revisiones: list<array>}> */
    public function secciones(): array
    {
        return [
            'integraciones' => ['titulo' => 'Integraciones', 'revisiones' => [
                $this->seguro('Systeme.io (API)', fn () => $this->systemeApi()),
                $this->seguro('Webhooks de Systeme.io', fn () => $this->webhooks('systeme', 'Webhooks de Systeme.io', (bool) config('services.systeme.webhook_token') || (bool) config('services.systeme.eventos_secret'))),
                $this->seguro('Calendly', fn () => $this->calendly()),
                $this->seguro('Evaluaciones EC (planilla)', fn () => $this->evaluacionesEc()),
            ]],
            'tareas' => ['titulo' => 'Tareas programadas', 'revisiones' => array_map(
                fn (string $comando) => $this->seguro(RegistroTareas::TAREAS[$comando][0], fn () => $this->tarea($comando)),
                array_keys(RegistroTareas::TAREAS),
            )],
            'colas' => ['titulo' => 'Colas y envíos', 'revisiones' => [
                $this->seguro('Operaciones hacia Systeme.io', fn () => $this->operacionesSysteme()),
                $this->seguro('Trabajos en segundo plano', fn () => $this->trabajos()),
                $this->seguro('Reportes a empresas', fn () => $this->reportes()),
            ]],
            'plataforma' => ['titulo' => 'Correo y entorno', 'revisiones' => [
                $this->seguro('Correo', fn () => $this->correo()),
                $this->seguro('Entorno', fn () => $this->entorno()),
                $this->seguro('Base de datos', fn () => $this->migraciones()),
                $this->seguro('Responsable de los datos personales', fn () => $this->responsablePrivacidad()),
            ]],
        ];
    }

    /** Conteo por estado de todas las revisiones (para el resumen de arriba). */
    public function totales(array $secciones): array
    {
        $totales = array_fill_keys(array_keys(self::ESTADOS), 0);
        foreach ($secciones as $seccion) {
            foreach ($seccion['revisiones'] as $r) {
                $totales[$r['estado']]++;
            }
        }

        return $totales;
    }

    // ── Integraciones ──

    private function systemeApi(): array
    {
        if (! config('services.systeme.api_key')) {
            return $this->r('Systeme.io (API)', 'apagado', 'Falta SYSTEME_API_KEY: no se sincronizan cursos, inscripciones ni ventas.');
        }

        $ultima = $this->maximo('programa', 'sincronizado_en');
        $conError = Schema::hasTable('programa') && Schema::hasColumn('programa', 'estructura_estado')
            ? DB::table('programa')->where('estructura_estado', 'error')->count() : 0;

        return $this->r('Systeme.io (API)', $conError > 0 ? 'aviso' : 'ok',
            'Clave configurada. ' . ($ultima ? 'Último programa sincronizado ' . $this->hace($ultima) . '.' : 'Aún no se sincroniza ningún programa.'),
            $conError > 0 ? $conError . ' ' . ($conError === 1 ? 'programa tiene' : 'programas tienen') . ' errores en su estructura.' : null,
            $this->ruta('programas.index'));
    }

    private function webhooks(string $proveedor, string $titulo, bool $configurado): array
    {
        if (! $configurado) {
            return $this->r($titulo, 'apagado', 'Sin token ni secreto: Systeme.io no puede avisar de compras e inscripciones.');
        }

        return $this->eventos($proveedor, $titulo, 'Configurados.');
    }

    private function calendly(): array
    {
        $faltan = array_keys(array_filter([
            'CALENDLY_EVENT_URL'             => ! config('services.calendly.event_url'),
            'CALENDLY_PERSONAL_ACCESS_TOKEN' => ! config('services.calendly.token'),
            'CALENDLY_WEBHOOK_SIGNING_KEY'   => ! config('services.calendly.webhook_signing_key'),
        ]));

        if (count($faltan) === 3) {
            return $this->r('Calendly', 'apagado', 'Sin configurar: la landing no ofrece agendar reuniones.');
        }

        $base = $this->eventos('calendly', 'Calendly', 'Configurado.', $this->ruta('reuniones.index'));
        if ($faltan !== []) {
            $base['estado'] = $base['estado'] === 'error' ? 'error' : 'aviso';
            $base['detalle'] = trim('Falta ' . implode(', ', $faltan) . '. ' . ($base['detalle'] ?? ''));
        }

        return $base;
    }

    /** Último evento recibido y errores de la última semana de un proveedor de webhooks. */
    private function eventos(string $proveedor, string $titulo, string $prefijo, ?string $enlace = null): array
    {
        if (! Schema::hasTable('evento_integracion')) {
            return $this->r($titulo, 'aviso', $prefijo . ' Falta la tabla evento_integracion.');
        }

        $base = DB::table('evento_integracion')->where('proveedor', $proveedor);
        $ultimo = (clone $base)->max('recibido_en');
        $errores = (clone $base)->where('estado', 'error')->where('recibido_en', '>=', now()->subDays(7))->count();

        return $this->r($titulo, $errores > 0 ? 'error' : 'ok',
            $prefijo . ' ' . ($ultimo ? 'Último aviso recibido ' . $this->hace(Carbon::parse($ultimo)) . '.' : 'Aún no llega ningún aviso.'),
            $errores > 0 ? $errores . ' ' . ($errores === 1 ? 'aviso falló' : 'avisos fallaron') . ' al procesarse en los últimos 7 días.' : null,
            $enlace);
    }

    private function evaluacionesEc(): array
    {
        $titulo = 'Evaluaciones EC (planilla)';
        if (! config('services.evaluaciones_ec.url') || ! config('services.evaluaciones_ec.token')) {
            return $this->r($titulo, 'apagado', 'Falta EC_APPS_SCRIPT_URL o EC_APPS_SCRIPT_TOKEN: no se leen los resultados de la planilla.');
        }
        if (! Schema::hasTable('ec_sincronizacion')) {
            return $this->r($titulo, 'aviso', 'Configurada, pero falta la tabla ec_sincronizacion.');
        }

        $ultima = DB::table('ec_sincronizacion')->orderByDesc('id')->first();
        $enlace = $this->ruta('evaluaciones-ec.index');
        if ($ultima === null) {
            return $this->r($titulo, 'aviso', 'Configurada. Aún no se sincroniza nunca.', null, $enlace);
        }

        $cuando = Carbon::parse($ultima->terminada_en ?? $ultima->iniciada_en);
        if ($ultima->estado !== 'ok') {
            return $this->r($titulo, 'error', 'La última sincronización falló ' . $this->hace($cuando) . '.',
                $ultima->error ? mb_strimwidth((string) $ultima->error, 0, 200, '…') : null, $enlace);
        }

        return $this->r($titulo, $cuando->lt(now()->subHours(2)) ? 'aviso' : 'ok',
            'Última sincronización correcta ' . $this->hace($cuando) . '.',
            $cuando->lt(now()->subHours(2)) ? 'Debería sincronizarse cada 15 minutos: revisa las tareas programadas.' : null, $enlace);
    }

    // ── Tareas programadas ──

    private function tarea(string $comando): array
    {
        [$titulo, $cada] = RegistroTareas::TAREAS[$comando];
        $u = RegistroTareas::ultima($comando);
        $tolerancia = max(5, $cada * 2 + 5);

        if ($u['inicio'] === null) {
            return $this->r($titulo, 'aviso', 'No hay registro de que haya corrido.',
                'Las tareas necesitan «php artisan schedule:run» cada minuto (cron o Programador de tareas). El registro empezó con esta versión.');
        }

        $sinTerminar = $u['fin'] === null || $u['fin']->lt($u['inicio']);
        if ($sinTerminar && $u['inicio']->lt(now()->subMinutes($tolerancia))) {
            return $this->r($titulo, 'error', 'Empezó ' . $this->hace($u['inicio']) . ' y no ha terminado.', 'Puede haberse detenido a la mitad.');
        }
        if ($u['ok'] === false && ! $sinTerminar) {
            return $this->r($titulo, 'error', 'La última ejecución falló ' . $this->hace($u['fin']) . '.', 'El detalle está en el log de la aplicación (storage/logs).');
        }
        if ($u['inicio']->lt(now()->subMinutes($tolerancia))) {
            return $this->r($titulo, 'aviso', 'Última ejecución ' . $this->hace($u['inicio']) . '.', 'Debería correr ' . $this->frecuencia($cada) . ': revisa que schedule:run esté activo.');
        }

        return $this->r($titulo, 'ok', 'Última ejecución ' . $this->hace($u['inicio']) . ', ' . $this->frecuencia($cada) . '.');
    }

    // ── Colas ──

    private function operacionesSysteme(): array
    {
        $titulo = 'Operaciones hacia Systeme.io';
        if (! Schema::hasTable('operacion_systeme')) {
            return $this->r($titulo, 'apagado', 'Falta la tabla operacion_systeme.');
        }

        $conteo = DB::table('operacion_systeme')->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado');
        $pendientes = (int) ($conteo['pendiente'] ?? 0) + (int) ($conteo['en_proceso'] ?? 0);
        $fallidas = (int) ($conteo['fallida'] ?? 0);
        $antigua = DB::table('operacion_systeme')->whereIn('estado', ['pendiente', 'en_proceso'])->min('creada_en');
        $atascada = $antigua !== null && Carbon::parse($antigua)->lt(now()->subHour());

        $estado = $fallidas > 0 ? 'error' : ($atascada ? 'aviso' : 'ok');
        $resumen = $pendientes === 0 && $fallidas === 0
            ? 'Sin operaciones pendientes.'
            : trim(($pendientes > 0 ? $pendientes . ' ' . ($pendientes === 1 ? 'pendiente' : 'pendientes') . '. ' : '')
                . ($fallidas > 0 ? $fallidas . ' ' . ($fallidas === 1 ? 'fallida' : 'fallidas') . '.' : ''));

        return $this->r($titulo, $estado, $resumen,
            $atascada ? 'La más antigua espera desde ' . $this->hace(Carbon::parse($antigua)) . '.' : null,
            $this->ruta('accesos.index'));
    }

    private function trabajos(): array
    {
        $titulo = 'Trabajos en segundo plano';
        $conexion = (string) config('queue.default');
        if ($conexion === 'sync') {
            return $this->r($titulo, 'ok', 'Se ejecutan al instante (QUEUE_CONNECTION=sync).');
        }
        if ($conexion !== 'database' || ! Schema::hasTable('jobs')) {
            return $this->r($titulo, 'ok', 'Cola «' . $conexion . '».');
        }

        $pendientes = DB::table('jobs')->count();
        $fallidos = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $antiguo = DB::table('jobs')->min('created_at');
        $atascado = $antiguo !== null && Carbon::createFromTimestamp((int) $antiguo)->lt(now()->subMinutes(30));

        return $this->r($titulo, $fallidos > 0 ? 'error' : ($atascado ? 'aviso' : 'ok'),
            $pendientes . ' en espera, ' . $fallidos . ' ' . ($fallidos === 1 ? 'fallido' : 'fallidos') . '.',
            $atascado ? 'Hay trabajos esperando desde ' . $this->hace(Carbon::createFromTimestamp((int) $antiguo)) . ': ¿está corriendo «php artisan queue:work»?' : null);
    }

    private function reportes(): array
    {
        $titulo = 'Reportes a empresas';
        if (! Schema::hasTable('reporte_envio')) {
            return $this->r($titulo, 'apagado', 'Falta la tabla reporte_envio.');
        }

        $semana = DB::table('reporte_envio')->where('procesado_en', '>=', now()->subDays(7));
        $enviados = (clone $semana)->where('estado', 'enviado')->count();
        $fallidos = (clone $semana)->where('estado', 'fallido')->count();

        return $this->r($titulo, $fallidos > 0 ? 'error' : 'ok',
            'Últimos 7 días: ' . $enviados . ' ' . ($enviados === 1 ? 'enviado' : 'enviados') . ', ' . $fallidos . ' ' . ($fallidos === 1 ? 'fallido' : 'fallidos') . '.');
    }

    // ── Correo y entorno ──

    private function correo(): array
    {
        $mailer = (string) config('mail.default');
        $remitente = config('mail.from.address');

        if (in_array($mailer, self::MAILERS_SIN_ENVIO, true)) {
            // En producción es un problema: nadie recibe correos y los enlaces personales quedan en un archivo
            return $this->r('Correo', config('app.env') === 'production' ? 'error' : 'aviso', 'Los correos no se envían: se escriben en el log (MAIL_MAILER=' . $mailer . ').',
                'Invitaciones, reportes y enlaces de contraseña no llegan a nadie y quedan en storage/logs/correos.log (se borra a los 7 días). Configura un servidor SMTP antes de producción.');
        }

        return $this->r('Correo', $remitente ? 'ok' : 'aviso', 'Se envían por «' . $mailer . '»' . ($remitente ? ' desde ' . $remitente . '.' : '.'),
            $remitente ? null : 'Falta MAIL_FROM_ADDRESS.');
    }

    private function entorno(): array
    {
        $entorno = (string) config('app.env');
        $debug = (bool) config('app.debug');
        $produccion = $entorno === 'production';

        $resumen = ($produccion ? 'Producción' : 'Desarrollo (' . $entorno . ')') . ' · PHP ' . PHP_VERSION . ' · Laravel ' . app()->version() . '.';

        if ($produccion && $debug) {
            return $this->r('Entorno', 'error', $resumen, 'APP_DEBUG está encendido en producción: los errores muestran detalles internos. Ponlo en false.');
        }

        return $this->r('Entorno', 'ok', $resumen, $debug ? 'Modo de depuración encendido (normal en desarrollo).' : null);
    }

    /** Los textos legales (avisos de privacidad, paquete de datos) muestran el nombre, RUT y domicilio del responsable. */
    private function responsablePrivacidad(): array
    {
        $titulo = 'Responsable de los datos personales';
        $faltan = collect((array) config('privacidad.responsable', []))
            ->only(['nombre', 'rut', 'domicilio', 'correo_derechos'])
            ->filter(fn ($v) => blank($v) || str_contains((string) $v, 'por completar'))
            ->keys()->map(fn ($k) => ['nombre' => 'nombre', 'rut' => 'RUT', 'domicilio' => 'domicilio', 'correo_derechos' => 'correo para derechos'][$k]);

        if ($faltan->isEmpty()) {
            return $this->r($titulo, 'ok', 'Datos completos en los avisos de privacidad.');
        }

        return $this->r($titulo, config('app.env') === 'production' ? 'error' : 'aviso', 'Falta: ' . $faltan->implode(', ') . '.',
            'Los avisos de privacidad muestran estos datos (Ley 21.719). Complétalos con las variables PRIVACIDAD_RESPONSABLE_* del .env.');
    }

    private function migraciones(): array
    {
        $migrador = app('migrator');
        if (! $migrador->repositoryExists()) {
            return $this->r('Base de datos', 'error', 'No existe la tabla de migraciones.');
        }

        $archivos = array_keys($migrador->getMigrationFiles(array_merge([database_path('migrations')], $migrador->paths())));
        $pendientes = array_values(array_diff($archivos, $migrador->getRepository()->getRan()));

        if ($pendientes !== []) {
            return $this->r('Base de datos', 'error', count($pendientes) . ' ' . (count($pendientes) === 1 ? 'migración pendiente' : 'migraciones pendientes') . '.',
                'Ejecuta «php artisan migrate». Pendientes: ' . implode(', ', array_slice($pendientes, 0, 5)) . (count($pendientes) > 5 ? '…' : ''));
        }

        return $this->r('Base de datos', 'ok', 'Conectada (' . DB::connection()->getDriverName() . '), sin migraciones pendientes.');
    }

    // ── Ayudantes ──

    private function r(string $titulo, string $estado, string $resumen, ?string $detalle = null, ?string $enlace = null): array
    {
        return compact('titulo', 'estado', 'resumen', 'detalle', 'enlace');
    }

    /** Una revisión que falla no rompe la pantalla: se muestra como error. */
    private function seguro(string $titulo, callable $revision): array
    {
        try {
            return $revision();
        } catch (Throwable $e) {
            report($e);

            return $this->r($titulo, 'error', 'No se pudo revisar.', class_basename($e) . ': ' . mb_strimwidth($e->getMessage(), 0, 160, '…'));
        }
    }

    private function maximo(string $tabla, string $columna): ?Carbon
    {
        if (! Schema::hasTable($tabla) || ! Schema::hasColumn($tabla, $columna)) {
            return null;
        }
        $valor = DB::table($tabla)->max($columna);

        return $valor ? Carbon::parse($valor) : null;
    }

    private function hace(Carbon $momento): string
    {
        return $momento->locale('es')->diffForHumans() . ' (' . $momento->format('d/m/Y H:i') . ')';
    }

    private function frecuencia(int $minutos): string
    {
        return match (true) {
            $minutos === 1    => 'cada minuto',
            $minutos % 60 === 0 => $minutos === 60 ? 'cada hora' : 'cada ' . ($minutos / 60) . ' horas',
            default           => 'cada ' . $minutos . ' minutos',
        };
    }

    private function ruta(string $nombre): ?string
    {
        return Route::has($nombre) ? route($nombre) : null;
    }
}
