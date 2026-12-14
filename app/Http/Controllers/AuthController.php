<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Portal\ContextoPortal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Autenticación del sistema administrativo (solo equipo interno).
 * No existe registro público: las cuentas se crean de forma administrada.
 */
class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'email.required'    => 'El correo electrónico es obligatorio.',
            'email.email'       => 'Ingresa un correo electrónico válido.',
            'password.required' => 'La contraseña es obligatoria.',
        ]);

        // Una cuenta inactiva recibe el mismo mensaje genérico que unas credenciales
        // incorrectas, para no revelar que la cuenta existe.
        $autenticado = Auth::attemptWhen(
            $credentials,
            fn (User $user) => $user->estaActivo(),
            $request->boolean('remember')
        );

        if (! $autenticado) {
            $this->registrarIntentoFallido((string) $credentials['email']);

            throw ValidationException::withMessages([
                'email' => 'Las credenciales ingresadas no son correctas.',
            ]);
        }

        $request->session()->regenerate();

        // Cuenta solo de Portal de RRHH: directo a su portal (nunca a una URL interna «intended»)
        $portal = ContextoPortal::resolver($request->user());
        if ($portal !== null) {
            $request->session()->forget('url.intended');
            app(RegistroAuditoria::class)->registrar('consulta', 'portal.ingreso', null, $portal->empresa->id, $portal->user);

            return redirect()->route('portal.inicio');
        }
        if (ContextoPortal::esCuentaPortal($request->user())) {
            // Rol de empresa sin acceso vigente (p. ej. contacto desactivado): no entra a ningún lado
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw ValidationException::withMessages(['email' => 'Tu acceso al portal no está vigente. Contacta a NeuroManagement.']);
        }

        app(RegistroAuditoria::class)->registrar('consulta', 'sesion.ingreso', null, null, $request->user());

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($request->user() !== null && ContextoPortal::resolver($request->user()) === null) {
            app(RegistroAuditoria::class)->registrar('consulta', 'sesion.salida', null, null, $request->user());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Intento de ingreso fallido (historial de actividad). Sin el correo ni la contraseña: si el correo
     * corresponde a una cuenta, se anota esa cuenta (registro_id) para poder ver intentos repetidos.
     */
    private function registrarIntentoFallido(string $email): void
    {
        $cuenta = User::query()->whereRaw('LOWER(email) = ?', [strtolower(trim($email))])->first()?->usuarioDominio();

        app(RegistroAuditoria::class)->registrarSistema('consulta', 'sesion.ingreso_fallido', $cuenta?->id);
    }
}
