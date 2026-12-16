<?php

namespace App\Http\Controllers;

use App\Mail\CorreoPrueba;
use App\Services\Auditoria\RegistroAuditoria;
use App\Services\Configuracion\EstadoSistema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/**
 * Configuración (fase 1): estado del sistema en solo lectura y un correo de prueba.
 * Las claves y tokens siguen en .env y nunca se muestran. Solo administradores activos.
 */
class ConfiguracionController extends Controller
{
    public function index(EstadoSistema $estado): View
    {
        $secciones = $estado->secciones();

        return view('configuracion.index', [
            'secciones'   => $secciones,
            'totales'     => $estado->totales($secciones),
            'estados'     => EstadoSistema::ESTADOS,
            'revisadoEn'  => now(),
            'sinEnvio'    => in_array(config('mail.default'), EstadoSistema::MAILERS_SIN_ENVIO, true),
        ]);
    }

    /** Envía al administrador un correo de prueba, en el momento (sin cola), para ver el error si falla. */
    public function correoPrueba(Request $request, RegistroAuditoria $auditoria): RedirectResponse
    {
        $user = $request->user();
        $mailer = (string) config('mail.default');

        try {
            Mail::to($user->email)->send(new CorreoPrueba($user->name, now()->format('d/m/Y H:i')));
            $ok = true;
        } catch (Throwable $e) {
            report($e);
            $ok = false;
            $error = mb_strimwidth($e->getMessage(), 0, 300, '…');
        }

        $auditoria->registrar('consulta', 'configuracion.correo_prueba', null, null, $user, ['mailer' => $mailer, 'enviado' => $ok]);

        if (! $ok) {
            return redirect()->route('configuracion.index')->withErrors(['correo' => 'No se pudo enviar el correo de prueba: ' . $error]);
        }

        return redirect()->route('configuracion.index')->with('status', in_array($mailer, EstadoSistema::MAILERS_SIN_ENVIO, true)
            ? 'El correo de prueba se generó, pero no salió: con MAIL_MAILER=' . $mailer . ' queda en el log de la aplicación.'
            : 'Correo de prueba enviado a ' . $user->email . '. Revisa tu bandeja de entrada (y la de spam).');
    }
}
