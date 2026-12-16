<?php

namespace App\Providers;

use App\Models\Cohorte;
use App\Models\Persona;
use App\Policies\CohortePolicy;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Auditoria\CambiosDePeticion;
use App\Support\CacheUsuarioDominio;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Memoria de User::usuarioDominio(): una instancia por petición o job (scoped).
        $this->app->scoped(CacheUsuarioDominio::class);

        // Historial de actividad: registros tocados durante la petición auditada (scoped)
        $this->app->scoped(CambiosDePeticion::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Búsqueda sin distinguir mayúsculas: las tablas usan utf8mb4_bin, donde LIKE sí distingue.
        // Uso: ->whereContiene('nombres', $texto) / ->orWhereContiene('email', $texto)
        \Illuminate\Database\Query\Builder::macro('whereContiene', function (string $columna, string $texto, string $boolean = 'and') {
            /** @var \Illuminate\Database\Query\Builder $this */
            $patron = '%' . mb_strtolower($texto) . '%';

            return $this->whereRaw('LOWER(' . $this->getGrammar()->wrap($columna) . ') LIKE ?', [$patron], $boolean);
        });
        \Illuminate\Database\Query\Builder::macro('orWhereContiene', function (string $columna, string $texto) {
            /** @var \Illuminate\Database\Query\Builder $this */
            return $this->whereContiene($columna, $texto, 'or');
        });

        // Hora de Chile para mostrar: $fecha->local()->format('d/m/Y H:i') (la base guarda en UTC)
        \Illuminate\Support\Carbon::macro('local', function () {
            /** @var \Illuminate\Support\Carbon $this */
            return $this->copy()->setTimezone(config('app.zona_visible', 'America/Santiago'));
        });

        // La memoria de cuentas de dominio se vacía al terminar cada petición y cuando cambia
        // cualquier dato que interviene en la vinculación User → Usuario o en sus roles.
        $olvidarCuentas = fn () => $this->app->make(CacheUsuarioDominio::class)->olvidar();
        Event::listen(RequestHandled::class, $olvidarCuentas);
        foreach ([User::class, Usuario::class, UsuarioRol::class, Persona::class] as $modelo) {
            $modelo::saved($olvidarCuentas);
            $modelo::deleted($olvidarCuentas);
        }

        // Historial de actividad: qué registros y columnas cambió una acción auditada por ruta
        foreach (['created' => 'creacion', 'updated' => 'modificacion', 'deleted' => 'eliminacion'] as $evento => $tipo) {
            Event::listen("eloquent.{$evento}: *", function (string $nombre, array $datos) use ($tipo) {
                $cambios = $this->app->make(CambiosDePeticion::class);
                if ($cambios->activo() && ($datos[0] ?? null) instanceof Model) {
                    $cambios->anotar($tipo, $datos[0]);
                }
            });
        }

        // Equipo y permisos: invitar, cambiar roles y desactivar cuentas internas. Solo administradores activos.
        Gate::define('manage-equipo', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Pagos: registrar y anular pagos de contratos, saldos por cobrar. Solo administradores activos.
        Gate::define('manage-pagos', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Configuración: estado de integraciones, tareas, colas y correo. Solo administradores activos.
        Gate::define('view-configuracion', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Historial de actividad (auditoria_acceso): solo administradores activos
        Gate::define('view-actividad', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Lectura del directorio de Personas / Alumnos (contiene datos personales):
        // solo administradores activos.
        Gate::define('view-personas', function (User $user): bool {
            return $user->tieneAlgunRol([UsuarioRol::ROL_ADMINISTRADOR]);
        });

        // Lectura del catálogo de Programas / Cursos (listado y detalle):
        // administradores y facilitadores activos. Sincronizar y editar siguen en 'manage-programas'.
        Gate::define('view-programas', function (User $user): bool {
            return $user->tieneAlgunRol([UsuarioRol::ROL_ADMINISTRADOR, UsuarioRol::ROL_FACILITADOR]);
        });

        // Lectura del módulo Ventas e ingresos (pagos e importes): solo administradores activos.
        Gate::define('view-ventas', function (User $user): bool {
            return $user->tieneAlgunRol([UsuarioRol::ROL_ADMINISTRADOR]);
        });

        // Autorización administrativa para sincronizar y editar programas/cursos:
        // requiere que el usuario esté activo y posea el rol 'administrador_nm'.
        Gate::define('manage-programas', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Autorización administrativa para consultar y sincronizar la bandeja de inscripciones:
        // requiere que el usuario esté activo y posea el rol 'administrador_nm'.
        Gate::define('manage-inscripciones', function (User $user): bool {
            return $user->esAdministradorActivo();
        });
        // Reuniones agendadas desde la landing y su seguimiento comercial (datos personales):
        // solo administradores activos.
        Gate::define('manage-reuniones', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Empresas (clientes y prospectos, datos comerciales): consulta, alta y edición
        // solo para administradores activos.
        Gate::define('manage-empresas', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Solicitudes de derechos (Ley 21.719): acceso a datos personales completos, exportación,
        // rectificación, bloqueo y anonimización. Solo administradores activos.
        Gate::define('manage-privacidad', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Cohortes: el detalle incluye datos de los participantes. Las acciones se autorizan con
        // CohortePolicy; este gate controla el acceso al módulo (rutas y menú).
        Gate::policy(Cohorte::class, CohortePolicy::class);
        Gate::define('manage-cohortes', function (User $user): bool {
            return $user->can('viewAny', Cohorte::class);
        });

        // Reglas automáticas (fase 6): pueden matricular, habilitar o suspender licencias. Solo administradores activos.
        Gate::define('manage-reglas', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Gestión de accesos: muestra datos personales de alumnos y puede reenviar operaciones a Systeme.io.
        // Solo administradores activos (el facilitador no entra).
        Gate::define('manage-accesos', function (User $user): bool {
            return $user->esAdministradorActivo();
        });

        // Formulario público de solicitud de reunión: pocos envíos por conexión.
        RateLimiter::for('solicitud-reunion', function (Request $request) {
            $respuesta = fn () => back()->withInput()->withErrors([
                'formulario' => 'Recibimos varios envíos seguidos desde tu conexión. Espera unos minutos y vuelve a intentarlo.',
            ])->withFragment('contacto');

            return [
                Limit::perMinute(3)->by('solicitud-min:' . $request->ip())->response($respuesta),
                Limit::perHour(10)->by('solicitud-hora:' . $request->ip())->response($respuesta),
            ];
        });

        // Consulta del estado de la solicitud desde la landing (mientras espera la confirmación)
        RateLimiter::for('estado-solicitud', fn (Request $request) => Limit::perMinute(40)->by('estado:' . $request->ip()));

        // Evaluaciones por módulo. Muchos trabajadores de una empresa pueden salir a internet por la
        // misma IP, así que el límite va por enlace personal (token) y no por IP.
        RateLimiter::for('evaluacion', fn (Request $request) => Limit::perMinute(60)
            ->by('evaluacion:' . ($request->route('token') ?? $request->ip())));
        RateLimiter::for('evaluacion-renovar', fn (Request $request) => Limit::perMinute(3)
            ->by('evaluacion-renovar:' . ($request->route('token') ?? $request->ip())));

        // Recuadro de la lección: por IP con margen amplio (oficinas con IP compartida) y por correo
        // pedido (además, GestionIntentos no reenvía a la misma persona antes de unos minutos).
        RateLimiter::for('evaluacion-acceso', function (Request $request) {
            $limites = [Limit::perMinute(120)->by('evaluacion-acceso-ip:' . $request->ip())];
            if ($request->isMethod('post')) {
                $limites[] = Limit::perMinute(5)->by('evaluacion-acceso-email:' . mb_strtolower(trim((string) $request->input('email'))));
            }

            return $limites;
        });
    }
}
