<?php

namespace App\Services\Portal;

use App\Mail\InvitacionPortal;
use App\Models\ContactoEmpresa;
use App\Models\Persona;
use App\Models\User;
use App\Models\Usuario;
use App\Models\UsuarioRol;
use App\Services\Auditoria\RegistroAuditoria;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Invitaciones al Portal de RRHH.
 *
 * Invitar crea (o reutiliza) la cuenta del contacto: users (inactiva, contraseña aleatoria),
 * usuario y usuario_rol «rrhh» fijo a la empresa del contacto. El enlace es una URL firmada que
 * vence a las 72 horas y lleva un token de un solo uso (guardado con hash por el broker
 * «invitaciones» en password_reset_tokens). Reenviar invalida el enlace anterior.
 */
class InvitacionesPortal
{
    public const BROKER = 'invitaciones';
    public const HORAS_VIGENCIA = 72;

    public function __construct(private RegistroAuditoria $auditoria) {}

    /**
     * @return string enlace de activación (se envía por correo; con MAIL_MAILER=log también se muestra al administrador)
     *
     * @throws DomainException si el contacto no puede recibir acceso o el correo ya tiene otra cuenta
     */
    public function invitar(ContactoEmpresa $contacto, User $actor): string
    {
        if (! $contacto->activo) {
            throw new DomainException('El contacto está inactivo: actívalo antes de invitarlo al portal.');
        }
        if (array_intersect($contacto->roles(), ContactoEmpresa::ROLES_PORTAL) === []) {
            throw new DomainException('Solo los contactos con rol «RR. HH.» o «Usuario del portal» pueden acceder al portal.');
        }

        $email = mb_strtolower(trim($contacto->email));

        [$user, $usuario] = DB::transaction(function () use ($contacto, $email) {
            $contacto = ContactoEmpresa::query()->lockForUpdate()->findOrFail($contacto->id);

            if ($contacto->usuario_id !== null) {
                $usuario = Usuario::query()->findOrFail($contacto->usuario_id);
                $user = $usuario->cuentaAcceso();
                if ($user === null) {
                    throw new DomainException('No se encontró la cuenta de acceso del contacto.');
                }
                $usuario->update(['activo' => true]);
            } else {
                if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                    throw new DomainException('Ese correo ya tiene una cuenta de acceso (por ejemplo, del equipo interno). Usa otro correo para el portal.');
                }

                $user = User::query()->create([
                    'name'      => $contacto->nombre,
                    'email'     => $email,
                    'password'  => Hash::make(Str::random(64)), // nadie la conoce: se define al activar
                    'is_active' => false,
                ]);

                // Si ya existe una persona con ese correo, la cuenta queda vinculada a ella
                $personas = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->limit(2)->pluck('id');
                $usuario = Usuario::query()->create([
                    'persona_id'     => $personas->count() === 1 ? $personas->first() : null,
                    'proveedor_auth' => Usuario::PROVEEDOR_LOCAL,
                    'sujeto_auth'    => (string) $user->id,
                    'activo'         => true,
                ]);
                $contacto->usuario_id = $usuario->id;
            }

            UsuarioRol::query()->firstOrCreate(['usuario_id' => $usuario->id, 'rol' => UsuarioRol::ROL_RRHH, 'empresa_id' => $contacto->empresa_id]);

            $contacto->portal_invitado_en = now();
            $contacto->save();

            return [$user, $usuario];
        });

        // Token de un solo uso (reemplaza al anterior) y enlace firmado con vencimiento
        $token = Password::broker(self::BROKER)->createToken($user);
        $enlace = URL::temporarySignedRoute('portal.invitacion', now()->addHours(self::HORAS_VIGENCIA), [
            'contacto' => $contacto->id,
            'token'    => $token,
        ]);

        Mail::to($email)->send(new InvitacionPortal($contacto->fresh('empresa'), $enlace, self::HORAS_VIGENCIA));

        $this->auditoria->registrar('creacion', 'portal.invitacion', $contacto->id, $contacto->empresa_id, $actor);
        Log::info('Invitación al Portal de RRHH', ['contacto_id' => $contacto->id, 'empresa_id' => $contacto->empresa_id, 'usuario_id' => $usuario->id]);

        return $enlace;
    }

    /**
     * Activa la cuenta con la contraseña elegida. El token se consume (un solo uso).
     *
     * @throws DomainException si el enlace ya se usó, venció o el acceso fue retirado
     */
    public function aceptar(ContactoEmpresa $contacto, string $token, string $password): User
    {
        $usuario = $contacto->usuario_id ? Usuario::query()->find($contacto->usuario_id) : null;
        $user = $usuario?->cuentaAcceso();
        $broker = Password::broker(self::BROKER);

        if ($user === null || ! $usuario->activo || ! $contacto->activo || ! $broker->tokenExists($user, $token)) {
            throw new DomainException('El enlace de invitación ya se usó, venció o el acceso fue retirado. Pide una nueva invitación.');
        }

        DB::transaction(function () use ($user, $contacto, $password) {
            $user->forceFill(['password' => Hash::make($password), 'is_active' => true])->save();
            $contacto->forceFill(['portal_activado_en' => now()])->save();
        });
        $broker->deleteToken($user);

        $this->auditoria->registrar('modificacion', 'portal.activacion', $contacto->id, $contacto->empresa_id, $user);

        return $user;
    }

    /** Retira el acceso: desactiva la cuenta e invalida cualquier invitación pendiente. */
    public function quitarAcceso(ContactoEmpresa $contacto, ?User $actor): void
    {
        if ($contacto->usuario_id === null) {
            return;
        }
        $usuario = Usuario::query()->find($contacto->usuario_id);
        $user = $usuario?->cuentaAcceso();

        DB::transaction(function () use ($usuario, $user) {
            $usuario?->update(['activo' => false]);
            $user?->forceFill(['is_active' => false])->save();
        });
        if ($user !== null) {
            Password::broker(self::BROKER)->deleteToken($user);
        }

        if ($actor !== null) {
            $this->auditoria->registrar('modificacion', 'portal.retiro', $contacto->id, $contacto->empresa_id, $actor);
        }
    }
}
