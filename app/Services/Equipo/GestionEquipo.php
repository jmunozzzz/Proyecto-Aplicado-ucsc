<?php

namespace App\Services\Equipo;

use App\Mail\InvitacionEquipo;
use App\Mail\RestablecerClave;
use App\Models\Persona;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Auditoria\RegistroAuditoria;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Equipo interno (administradores y facilitadores): invitar, cambiar el rol, desactivar, reactivar y
 * enviar enlaces para restablecer la contraseña. Las cuentas de RRHH se gestionan desde su empresa.
 *
 * Estado de una cuenta:
 * - activa: usuario.activo y users.is_active.
 * - invitada: usuario.activo, pero aún no define su contraseña (users.is_active = false).
 * - desactivada: usuario.activo = false (no entra; sus roles y su historial se conservan).
 * users.email_verified_at marca que la persona ya definió su contraseña alguna vez.
 *
 * Salvaguardas: nadie cambia su propio rol ni desactiva su propia cuenta, y siempre queda al menos
 * un administrador activo. Cada cambio queda en la auditoría (Historial de actividad).
 */
class GestionEquipo
{
    public const ROLES = [
        UsuarioRol::ROL_ADMINISTRADOR => 'Administrador',
        UsuarioRol::ROL_FACILITADOR   => 'Facilitador',
    ];

    public const ESTADOS = [
        'activa'      => 'Activa',
        'invitada'    => 'Invitación pendiente',
        'desactivada' => 'Desactivada',
    ];

    /** Broker de las invitaciones (72 horas) y de los restablecimientos (60 minutos). */
    public const BROKER_INVITACION = 'invitaciones';
    public const BROKER_RESTABLECER = 'users';
    public const HORAS_INVITACION = 72;
    public const MINUTOS_RESTABLECER = 60;

    public function __construct(private RegistroAuditoria $auditoria) {}

    // ── Consulta ──

    /** Cuentas del equipo interno: tienen (o tuvieron) un rol interno sin empresa. */
    public function cuentas(): Collection
    {
        return Usuario::query()
            ->with(['persona', 'roles'])
            ->whereHas('roles', fn ($q) => $q->whereIn('rol', array_keys(self::ROLES))->whereNull('empresa_id'))
            ->get()
            ->map(fn (Usuario $u) => $this->describir($u))
            ->sortBy(fn ($c) => [$c->estado === 'desactivada' ? 1 : 0, mb_strtolower($c->nombre)])
            ->values();
    }

    public function describir(Usuario $usuario): object
    {
        $user = $usuario->cuentaAcceso();
        $rol = $this->rolInterno($usuario);

        return (object) [
            'id'           => $usuario->id,
            'usuario'      => $usuario,
            'user'         => $user,
            'nombre'       => $usuario->nombreVisible(),
            'email'        => $user?->email,
            'rol'          => $rol,
            'rol_label'    => self::ROLES[$rol] ?? 'Sin rol interno',
            'estado'       => $this->estado($usuario, $user),
            'ultimo_ingreso' => $this->ultimoIngreso($usuario->id),
        ];
    }

    public function estado(Usuario $usuario, ?User $user): string
    {
        return match (true) {
            ! $usuario->activo           => 'desactivada',
            ! (bool) $user?->is_active   => 'invitada',
            default                      => 'activa',
        };
    }

    public function rolInterno(Usuario $usuario): ?string
    {
        $roles = $usuario->roles()->whereNull('empresa_id')->whereIn('rol', array_keys(self::ROLES))->pluck('rol');

        return $roles->contains(UsuarioRol::ROL_ADMINISTRADOR) ? UsuarioRol::ROL_ADMINISTRADOR : $roles->first();
    }

    private function ultimoIngreso(int $usuarioId): ?\Illuminate\Support\Carbon
    {
        $fecha = DB::table('auditoria_acceso')->where('usuario_id', $usuarioId)->where('recurso', 'sesion.ingreso')->max('ocurrido_en');

        return $fecha ? \Illuminate\Support\Carbon::parse($fecha) : null;
    }

    // ── Acciones ──

    /**
     * Crea la cuenta (inactiva, sin contraseña conocida) con su rol y envía la invitación.
     *
     * @return array{0: Usuario, 1: string} usuario y enlace de activación
     *
     * @throws DomainException si el correo ya tiene una cuenta o el rol no es interno
     */
    public function invitar(string $nombre, string $email, string $rol, User $actor): array
    {
        $this->validarRol($rol);
        $email = mb_strtolower(trim($email));

        $usuario = DB::transaction(function () use ($nombre, $email, $rol) {
            if (User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->exists()) {
                throw new DomainException('Ese correo ya tiene una cuenta (del equipo o del Portal de RRHH).');
            }

            $user = User::query()->create([
                'name'      => trim($nombre),
                'email'     => $email,
                'password'  => Hash::make(Str::random(64)), // nadie la conoce: se define al activar
                'is_active' => false,
            ]);

            // Si existe una sola persona con ese correo, la cuenta queda vinculada a ella
            $personas = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->limit(2)->pluck('id');
            $usuario = Usuario::query()->create([
                'persona_id'     => $personas->count() === 1 && ! Usuario::query()->where('persona_id', $personas->first())->exists() ? $personas->first() : null,
                'proveedor_auth' => Usuario::PROVEEDOR_LOCAL,
                'sujeto_auth'    => (string) $user->id,
                'activo'         => true,
            ]);
            UsuarioRol::query()->create(['usuario_id' => $usuario->id, 'rol' => $rol]);

            return $usuario;
        });

        $enlace = $this->enviarInvitacion($usuario);

        $this->auditoria->registrar('creacion', 'equipo.invitacion', $usuario->id, null, $actor, ['rol' => $rol]);
        Log::info('Invitación al equipo interno', ['usuario_id' => $usuario->id, 'rol' => $rol]);

        return [$usuario, $enlace];
    }

    /** Envía una invitación nueva (la anterior deja de servir). Solo a cuentas con invitación pendiente. */
    public function reenviarInvitacion(Usuario $usuario, User $actor): string
    {
        if ($this->estado($usuario, $usuario->cuentaAcceso()) !== 'invitada') {
            throw new DomainException('Solo se reenvía la invitación a una cuenta que aún no la ha aceptado.');
        }

        $enlace = $this->enviarInvitacion($usuario);
        $this->auditoria->registrar('modificacion', 'equipo.reenvio', $usuario->id, null, $actor);

        return $enlace;
    }

    public function cambiarRol(Usuario $usuario, string $rol, User $actor): void
    {
        $this->validarRol($rol);
        $this->noSobreSiMismo($usuario, $actor, 'No puedes cambiar tu propio rol.');

        $anterior = $this->rolInterno($usuario);
        if ($anterior === $rol) {
            return;
        }

        DB::transaction(function () use ($usuario, $rol, $anterior) {
            if ($anterior === UsuarioRol::ROL_ADMINISTRADOR) {
                $this->asegurarOtroAdministrador($usuario);
            }
            UsuarioRol::query()->where('usuario_id', $usuario->id)->whereNull('empresa_id')->whereIn('rol', array_keys(self::ROLES))->delete();
            UsuarioRol::query()->create(['usuario_id' => $usuario->id, 'rol' => $rol]);
        });

        $this->auditoria->registrar('modificacion', 'equipo.rol', $usuario->id, null, $actor,
            ['antes' => self::ROLES[$anterior] ?? 'Sin rol', 'despues' => self::ROLES[$rol]]);
    }

    /** Desactiva la cuenta: no puede entrar y sus enlaces pendientes dejan de servir. No borra nada. */
    public function desactivar(Usuario $usuario, User $actor): void
    {
        $this->noSobreSiMismo($usuario, $actor, 'No puedes desactivar tu propia cuenta.');
        if (! $usuario->activo) {
            return;
        }

        $user = $usuario->cuentaAcceso();
        DB::transaction(function () use ($usuario, $user) {
            if ($this->rolInterno($usuario) === UsuarioRol::ROL_ADMINISTRADOR) {
                $this->asegurarOtroAdministrador($usuario);
            }
            $usuario->update(['activo' => false]);
            $user?->forceFill(['is_active' => false])->save();
        });
        if ($user !== null) {
            Password::broker(self::BROKER_INVITACION)->deleteToken($user);
        }

        $this->auditoria->registrar('modificacion', 'equipo.desactivacion', $usuario->id, null, $actor);
    }

    /**
     * Reactiva la cuenta. Si la persona ya había definido su contraseña, vuelve a entrar con ella;
     * si nunca aceptó la invitación, queda con invitación pendiente (hay que reenviarla).
     */
    public function reactivar(Usuario $usuario, User $actor): void
    {
        if ($usuario->activo) {
            return;
        }

        $user = $usuario->cuentaAcceso();
        DB::transaction(function () use ($usuario, $user) {
            $usuario->update(['activo' => true]);
            $user?->forceFill(['is_active' => $user->email_verified_at !== null])->save();
        });

        $this->auditoria->registrar('modificacion', 'equipo.reactivacion', $usuario->id, null, $actor);
    }

    /** El administrador envía a la persona un enlace para elegir una contraseña nueva. */
    public function enviarRestablecimiento(Usuario $usuario, User $actor): string
    {
        $user = $usuario->cuentaAcceso();
        if ($user === null || $this->estado($usuario, $user) !== 'activa') {
            throw new DomainException('Solo se puede restablecer la contraseña de una cuenta activa.');
        }

        $enlace = $this->enviarEnlaceRestablecer($user);
        $this->auditoria->registrar('modificacion', 'equipo.restablecimiento', $usuario->id, null, $actor);

        return $enlace;
    }

    /**
     * «Olvidé mi contraseña»: envía el enlace si el correo es de una cuenta activa (del equipo o del
     * portal). No informa si la cuenta existe; el resultado solo queda en la auditoría.
     */
    public function solicitarRestablecimiento(string $email): void
    {
        $user = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->first();
        $usuario = $user?->usuarioDominio();

        if ($user === null || $usuario === null || ! $usuario->activo || ! $user->is_active) {
            $this->auditoria->registrarSistema('consulta', 'sesion.restablecimiento_solicitado', $usuario?->id, null, ['enviado' => false]);

            return;
        }

        $this->enviarEnlaceRestablecer($user);
        $this->auditoria->registrarSistema('consulta', 'sesion.restablecimiento_solicitado', $usuario->id, null, ['enviado' => true]);
    }

    // ── Enlaces (activación de la invitación y restablecimiento) ──

    /**
     * Define la contraseña desde un enlace. El token es de un solo uso.
     *
     * @param  'invitacion'|'restablecer'  $tipo
     *
     * @throws DomainException si el enlace ya se usó, venció o la cuenta está desactivada
     */
    public function definirClave(Usuario $usuario, string $token, string $password, string $tipo): User
    {
        $user = $usuario->cuentaAcceso();
        $broker = Password::broker($tipo === 'invitacion' ? self::BROKER_INVITACION : self::BROKER_RESTABLECER);
        $estadoEsperado = $tipo === 'invitacion' ? 'invitada' : 'activa';

        if ($user === null || $this->estado($usuario, $user) !== $estadoEsperado || ! $broker->tokenExists($user, $token)) {
            throw new DomainException('El enlace ya se usó, venció o la cuenta no está habilitada. Pide uno nuevo.');
        }

        $user->forceFill([
            'password'          => Hash::make($password),
            'is_active'         => true,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'remember_token'    => Str::random(60),
        ])->save();
        $broker->deleteToken($user);

        $this->auditoria->registrar('modificacion', $tipo === 'invitacion' ? 'equipo.activacion' : 'sesion.restablecimiento', $usuario->id, null, $user);

        return $user;
    }

    /** Usuario al que corresponde un enlace (la cuenta del portal también puede restablecer). */
    public function usuarioDeEnlace(int $id): ?Usuario
    {
        return Usuario::query()->with('persona')->find($id);
    }

    private function enviarInvitacion(Usuario $usuario): string
    {
        $user = $usuario->cuentaAcceso() ?? throw new DomainException('No se encontró la cuenta de acceso.');
        $token = Password::broker(self::BROKER_INVITACION)->createToken($user);
        $enlace = URL::temporarySignedRoute('equipo.activar', now()->addHours(self::HORAS_INVITACION), ['usuario' => $usuario->id, 'token' => $token]);

        Mail::to($user->email)->send(new InvitacionEquipo($user->name, self::ROLES[$this->rolInterno($usuario)] ?? 'Equipo', $enlace, self::HORAS_INVITACION));

        return $enlace;
    }

    private function enviarEnlaceRestablecer(User $user): string
    {
        $usuario = $user->usuarioDominio() ?? throw new DomainException('No se encontró la cuenta de acceso.');
        $token = Password::broker(self::BROKER_RESTABLECER)->createToken($user);
        $enlace = URL::temporarySignedRoute('password.reset', now()->addMinutes(self::MINUTOS_RESTABLECER), ['usuario' => $usuario->id, 'token' => $token]);

        Mail::to($user->email)->send(new RestablecerClave($user->name, $enlace, self::MINUTOS_RESTABLECER));

        return $enlace;
    }

    // ── Salvaguardas ──

    private function validarRol(string $rol): void
    {
        if (! isset(self::ROLES[$rol])) {
            throw new DomainException('Rol no válido para el equipo interno.');
        }
    }

    private function noSobreSiMismo(Usuario $usuario, User $actor, string $mensaje): void
    {
        if ($actor->usuarioDominio()?->id === $usuario->id) {
            throw new DomainException($mensaje);
        }
    }

    /** Debe quedar al menos otro administrador activo (cuenta y usuario activos) además de este. */
    private function asegurarOtroAdministrador(Usuario $usuario): void
    {
        $otros = Usuario::query()
            ->where('id', '!=', $usuario->id)->where('activo', true)
            ->whereHas('roles', fn ($q) => $q->where('rol', UsuarioRol::ROL_ADMINISTRADOR)->whereNull('empresa_id'))
            ->lockForUpdate()->get()
            ->filter(fn (Usuario $u) => (bool) $u->cuentaAcceso()?->is_active);

        if ($otros->isEmpty()) {
            throw new DomainException('Debe quedar al menos un administrador activo.');
        }
    }
}
