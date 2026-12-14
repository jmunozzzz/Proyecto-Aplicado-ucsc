<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Equipo\GestionEquipo;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Equipo y permisos: cuentas del equipo interno (invitar, rol, desactivar, reactivar, restablecer
 * contraseña), cuentas del Portal de RRHH (solo consulta) y matriz de permisos por rol.
 */
class EquipoController extends Controller
{
    public function __construct(private GestionEquipo $equipo) {}

    public function index(Request $request): View
    {
        $cuentas = $this->equipo->cuentas();
        $estado = (string) $request->input('estado', '');
        $rol = (string) $request->input('rol', '');

        $filtradas = $cuentas
            ->when(isset(GestionEquipo::ESTADOS[$estado]), fn ($c) => $c->where('estado', $estado))
            ->when(isset(GestionEquipo::ROLES[$rol]), fn ($c) => $c->where('rol', $rol))
            ->values();

        return view('equipo.index', [
            'cuentas'  => $filtradas,
            'totales'  => ['total' => $cuentas->count()] + $cuentas->countBy('estado')->all(),
            'portal'   => $this->cuentasPortal(),
            'yo'       => $request->user()->usuarioDominio()?->id,
        ]);
    }

    public function permisos(): View
    {
        return view('equipo.permisos', [
            'totales' => ['total' => $this->equipo->cuentas()->count()],
            'roles'   => config('permisos.roles'),
            'matriz'  => config('permisos.matriz'),
        ]);
    }

    public function create(): View
    {
        return view('equipo.invitar', ['roles' => GestionEquipo::ROLES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'email'  => ['required', 'email', 'max:255'],
            'rol'    => ['required', Rule::in(array_keys(GestionEquipo::ROLES))],
        ], [
            'nombre.required' => 'Escribe el nombre de la persona.',
            'email.required'  => 'Escribe su correo.',
            'email.email'     => 'Escribe un correo válido.',
            'rol.required'    => 'Elige un rol.',
            'rol.in'          => 'Elige un rol válido.',
        ]);

        try {
            [$usuario, $enlace] = $this->equipo->invitar($datos['nombre'], $datos['email'], $datos['rol'], $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['email' => $e->getMessage()]);
        }

        return $this->conEnlace(
            redirect()->route('equipo.show', $usuario->id)->with('status', 'Invitación enviada a ' . mb_strtolower(trim($datos['email'])) . '. El enlace vence en ' . GestionEquipo::HORAS_INVITACION . ' horas.'),
            $enlace
        );
    }

    public function show(Request $request, Usuario $usuario): View
    {
        $cuenta = $this->cuentaInterna($usuario);

        return view('equipo.show', [
            'cuenta' => $cuenta,
            'roles'  => GestionEquipo::ROLES,
            'esYo'   => $request->user()->usuarioDominio()?->id === $usuario->id,
        ]);
    }

    public function rol(Request $request, Usuario $usuario): RedirectResponse
    {
        $this->cuentaInterna($usuario);
        $datos = $request->validate(['rol' => ['required', Rule::in(array_keys(GestionEquipo::ROLES))]]);

        return $this->accion($usuario, fn () => $this->equipo->cambiarRol($usuario, $datos['rol'], $request->user()), 'Rol actualizado.');
    }

    public function desactivar(Request $request, Usuario $usuario): RedirectResponse
    {
        $this->cuentaInterna($usuario);

        return $this->accion($usuario, fn () => $this->equipo->desactivar($usuario, $request->user()), 'Cuenta desactivada: ya no puede entrar al panel.');
    }

    public function reactivar(Request $request, Usuario $usuario): RedirectResponse
    {
        $this->cuentaInterna($usuario);

        return $this->accion($usuario, fn () => $this->equipo->reactivar($usuario, $request->user()), 'Cuenta reactivada.');
    }

    public function reenviar(Request $request, Usuario $usuario): RedirectResponse
    {
        $this->cuentaInterna($usuario);

        return $this->accion($usuario, fn () => $this->equipo->reenviarInvitacion($usuario, $request->user()),
            'Invitación reenviada. El enlace anterior ya no sirve.');
    }

    public function restablecer(Request $request, Usuario $usuario): RedirectResponse
    {
        $this->cuentaInterna($usuario);

        return $this->accion($usuario, fn () => $this->equipo->enviarRestablecimiento($usuario, $request->user()),
            'Enlace para restablecer la contraseña enviado. Vence en ' . GestionEquipo::MINUTOS_RESTABLECER . ' minutos.');
    }

    // ── Ayudantes ──

    /** Ejecuta la acción y vuelve a la ficha; si devuelve un enlace, se muestra cuando no se envían correos reales. */
    private function accion(Usuario $usuario, callable $hacer, string $mensaje): RedirectResponse
    {
        $volver = redirect()->route('equipo.show', $usuario->id);

        try {
            $resultado = $hacer();
        } catch (DomainException $e) {
            return $volver->withErrors(['equipo' => $e->getMessage()]);
        }

        return $this->conEnlace($volver->with('status', $mensaje), is_string($resultado) ? $resultado : null);
    }

    /** Sin envío real de correos (MAIL_MAILER=log/array), el administrador puede copiar el enlace. */
    private function conEnlace(RedirectResponse $respuesta, ?string $enlace): RedirectResponse
    {
        if ($enlace !== null && in_array(config('mail.default'), ['log', 'array'], true)) {
            $respuesta->with('enlace_equipo', $enlace);
        }

        return $respuesta;
    }

    /** Solo cuentas del equipo interno; las del portal se gestionan desde su empresa. */
    private function cuentaInterna(Usuario $usuario): object
    {
        $cuenta = $this->equipo->describir($usuario->load(['persona', 'roles']));
        abort_if($cuenta->rol === null, 404);

        return $cuenta;
    }

    private function cuentasPortal()
    {
        return Usuario::query()->with(['persona', 'roles.empresa'])
            ->whereHas('roles', fn ($q) => $q->where('rol', UsuarioRol::ROL_RRHH)->whereNotNull('empresa_id'))
            ->get()
            ->map(fn (Usuario $u) => (object) [
                'nombre'   => $u->nombreVisible(),
                'email'    => $u->cuentaAcceso()?->email,
                'estado'   => $this->equipo->estado($u, $u->cuentaAcceso()),
                'empresas' => $u->roles->where('rol', UsuarioRol::ROL_RRHH)->pluck('empresa')->filter()->unique('id')->values(),
            ])
            ->sortBy(fn ($c) => mb_strtolower($c->nombre))->values();
    }
}
