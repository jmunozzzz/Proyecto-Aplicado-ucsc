<?php

namespace App\Http\Controllers;

use App\Models\ContactoEmpresa;
use App\Services\Portal\InvitacionesPortal;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password as ReglaPassword;
use Illuminate\View\View;

/**
 * Activación de la cuenta del Portal de RRHH desde la invitación. Ruta pública protegida por la
 * firma con vencimiento (middleware «signed») y por el token de un solo uso.
 */
class PortalInvitacionController extends Controller
{
    public function __construct(private InvitacionesPortal $invitaciones) {}

    public function mostrar(Request $request, ContactoEmpresa $contacto, string $token): View
    {
        return view('portal.invitacion', [
            'contacto' => $contacto->load('empresa'),
            'accion'   => $request->fullUrl(),
        ]);
    }

    public function aceptar(Request $request, ContactoEmpresa $contacto, string $token): RedirectResponse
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
            $user = $this->invitaciones->aceptar($contacto, $token, $datos['password']);
        } catch (DomainException $e) {
            return back()->withErrors(['password' => $e->getMessage()]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('portal.inicio')->with('status', 'Tu cuenta quedó activa. Bienvenido al Portal de RRHH.');
    }
}
