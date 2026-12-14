<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Services\Equipo\GestionEquipo;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password as ReglaPassword;
use Illuminate\View\View;

/**
 * Páginas públicas de contraseña: activar la invitación al equipo, «Olvidé mi contraseña» y
 * restablecerla desde el enlace. Los enlaces van firmados con vencimiento (middleware «signed»)
 * y llevan un token de un solo uso.
 */
class ClaveController extends Controller
{
    public function __construct(private GestionEquipo $equipo) {}

    // ── Invitación al equipo ──

    public function mostrarActivacion(Request $request, Usuario $usuario, string $token): View
    {
        return view('auth.definir-clave', [
            'titulo'  => 'Activa tu acceso',
            'intro'   => 'Hola ' . $usuario->nombreVisible() . '. Crea tu contraseña para entrar al panel de NeuroManagement.',
            'email'   => $usuario->cuentaAcceso()?->email,
            'boton'   => 'Crear contraseña',
            'accion'  => $request->fullUrl(),
            'vigencia' => 'El enlace es personal, vence a las ' . GestionEquipo::HORAS_INVITACION . ' horas y sirve una sola vez.',
        ]);
    }

    public function activar(Request $request, Usuario $usuario, string $token): RedirectResponse
    {
        return $this->definir($request, $usuario, $token, 'invitacion', 'Tu cuenta quedó activa. Ya puedes ingresar.');
    }

    // ── Olvidé mi contraseña ──

    public function solicitarForm(): View
    {
        return view('auth.olvide-clave');
    }

    public function solicitar(Request $request): RedirectResponse
    {
        $datos = $request->validate(['email' => ['required', 'email', 'max:255']], [
            'email.required' => 'Escribe tu correo.',
            'email.email'    => 'Escribe un correo válido.',
        ]);

        $this->equipo->solicitarRestablecimiento($datos['email']);

        // Mismo mensaje exista o no la cuenta
        return redirect()->route('login')->with('status',
            'Si el correo corresponde a una cuenta activa, te enviamos un enlace para elegir una contraseña nueva. Revisa tu bandeja de entrada.');
    }

    public function mostrarRestablecer(Request $request, Usuario $usuario, string $token): View
    {
        return view('auth.definir-clave', [
            'titulo'  => 'Elige una contraseña nueva',
            'intro'   => 'Hola ' . $usuario->nombreVisible() . '. Escribe tu contraseña nueva.',
            'email'   => $usuario->cuentaAcceso()?->email,
            'boton'   => 'Guardar contraseña',
            'accion'  => $request->fullUrl(),
            'vigencia' => 'El enlace es personal, vence a los ' . GestionEquipo::MINUTOS_RESTABLECER . ' minutos y sirve una sola vez.',
        ]);
    }

    public function restablecer(Request $request, Usuario $usuario, string $token): RedirectResponse
    {
        return $this->definir($request, $usuario, $token, 'restablecer', 'Tu contraseña se actualizó. Ya puedes ingresar con ella.');
    }

    private function definir(Request $request, Usuario $usuario, string $token, string $tipo, string $exito): RedirectResponse
    {
        $datos = $request->validate([
            'password' => ['required', 'confirmed', ReglaPassword::min(10)->letters()->numbers()],
        ], [
            'password.required'  => 'Elige una contraseña.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min'       => 'La contraseña debe tener al menos 10 caracteres.',
            'password.letters'   => 'La contraseña debe incluir letras.',
            'password.numbers'   => 'La contraseña debe incluir números.',
        ]);

        try {
            $this->equipo->definirClave($usuario, $token, $datos['password'], $tipo);
        } catch (DomainException $e) {
            return back()->withErrors(['password' => $e->getMessage()]);
        }

        return redirect()->route('login')->with('status', $exito);
    }
}
