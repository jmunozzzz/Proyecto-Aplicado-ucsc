<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerificaPertenenciaEmpresa;
use App\Models\ContactoEmpresa;
use App\Models\Empresa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Contactos comerciales de una empresa. Se agregan desde la ficha y se editan en su propia
 * página. No se eliminan (los referencian otras tablas): se desactivan.
 */
class EmpresaContactoController extends Controller
{
    use VerificaPertenenciaEmpresa;

    public function store(Request $request, Empresa $empresa): RedirectResponse
    {
        try {
            $datos = $this->validar($request, $empresa, null, 'contacto');
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Vuelve a la sección de contactos de la ficha, con el formulario abierto y los datos escritos
            return redirect()->to(route('empresas.show', $empresa) . '#contactos-empresa')
                ->withErrors($e->validator, 'contacto')->withInput();
        }

        $roles = $datos['roles'];
        unset($datos['roles']);
        $empresa->contactos()->create($datos + ['activo' => true])->sincronizarRoles($roles);

        return redirect()->to(route('empresas.show', $empresa) . '#contactos-empresa')->with('status', 'Contacto agregado.');
    }

    public function edit(Empresa $empresa, ContactoEmpresa $contacto): View
    {
        $this->asegurarDeEmpresa($empresa, $contacto);

        $roles = $contacto->roles();

        return view('empresas.contactos.form', compact('empresa', 'contacto', 'roles'));
    }

    public function update(Request $request, Empresa $empresa, ContactoEmpresa $contacto): RedirectResponse
    {
        $this->asegurarDeEmpresa($empresa, $contacto);
        $datos = $this->validar($request, $empresa, $contacto);
        $datos['activo'] = $request->boolean('activo');
        $roles = $datos['roles'];
        unset($datos['roles']);

        $contacto->fill($datos)->save();
        $contacto->sincronizarRoles($roles);

        // Sin estar activo o sin rol de portal, el contacto pierde el acceso al Portal de RRHH
        if ($contacto->usuario_id !== null && (! $contacto->activo || array_intersect($roles, ContactoEmpresa::ROLES_PORTAL) === [])) {
            app(\App\Services\Portal\InvitacionesPortal::class)->quitarAcceso($contacto, $request->user());
        }

        return redirect()->to(route('empresas.show', $empresa) . '#contactos-empresa')->with('status', 'Contacto actualizado.');
    }

    private function validar(Request $request, Empresa $empresa, ?ContactoEmpresa $contacto, string $bolsa = 'default'): array
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $datos = validator($request->all(), [
            'nombre'   => ['required', 'string', 'max:255'],
            'cargo'    => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'email', 'max:255',
                           Rule::unique('contacto_empresa', 'email')->where('empresa_id', $empresa->id)->ignore($contacto?->id)],
            'telefono' => ['required', 'string', 'max:50', 'regex:/^[0-9+()\s.-]{6,}$/'],
            'roles'    => ['nullable', 'array'],
            'roles.*'  => ['string', Rule::in(array_keys(ContactoEmpresa::ROLES))],
        ], [
            'roles.*.in'        => 'Selecciona roles de la lista.',
            'nombre.required'   => 'El nombre del contacto es obligatorio.',
            'cargo.required'    => 'El cargo es obligatorio.',
            'email.required'    => 'El correo es obligatorio.',
            'email.email'       => 'Ingresa un correo válido.',
            'email.unique'      => 'Esta empresa ya tiene un contacto con ese correo.',
            'telefono.required' => 'El teléfono es obligatorio.',
            'telefono.regex'    => 'Ingresa un teléfono válido, por ejemplo +56 9 1234 5678.',
        ])->validateWithBag($bolsa);

        return [
            'nombre'   => trim($datos['nombre']),
            'cargo'    => trim($datos['cargo']),
            'email'    => $datos['email'],
            'telefono' => trim(preg_replace('/\s+/', ' ', $datos['telefono'])),
            'roles'    => array_values(array_unique((array) ($datos['roles'] ?? []))),
        ];
    }
}
