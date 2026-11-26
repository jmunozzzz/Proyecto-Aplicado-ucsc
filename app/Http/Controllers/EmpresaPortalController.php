<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerificaPertenenciaEmpresa;
use App\Models\ContactoEmpresa;
use App\Models\Empresa;
use App\Services\Portal\InvitacionesPortal;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Desde la ficha de la empresa (panel interno): invitar o reenviar la invitación de un contacto
 * al Portal de RRHH, y retirar su acceso.
 */
class EmpresaPortalController extends Controller
{
    use VerificaPertenenciaEmpresa;

    public function __construct(private InvitacionesPortal $invitaciones) {}

    public function invitar(Request $request, Empresa $empresa, ContactoEmpresa $contacto): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $contacto);
        $volver = redirect()->to(route('empresas.show', $empresa) . '#contactos-empresa');

        try {
            $enlace = $this->invitaciones->invitar($contacto, $request->user());
        } catch (DomainException $e) {
            return $volver->withErrors(['portal' => $e->getMessage()], 'portal');
        }

        $respuesta = $volver->with('status', "Invitación enviada a {$contacto->email}. El enlace vence en " . InvitacionesPortal::HORAS_VIGENCIA . ' horas.');

        // Sin envío real de correos (MAIL_MAILER=log/array), el administrador puede copiar el enlace
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $respuesta->with('enlace_invitacion', ['contacto' => $contacto->id, 'url' => $enlace]);
        }

        return $respuesta;
    }

    public function quitar(Request $request, Empresa $empresa, ContactoEmpresa $contacto): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $contacto);
        $this->invitaciones->quitarAcceso($contacto, $request->user());

        return redirect()->to(route('empresas.show', $empresa) . '#contactos-empresa')
            ->with('status', "Se retiró el acceso al portal de {$contacto->nombre}.");
    }
}
