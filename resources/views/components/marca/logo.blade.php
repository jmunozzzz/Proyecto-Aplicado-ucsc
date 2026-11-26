{{--
    Logo oficial de NeuroManagement (archivo entregado por la marca; dibujo y proporción sin alterar).
    - Negro:  public/images/marca/neuromanagement-logo.png (2063×344; solo se recortó el margen transparente del original de 2172×724).
              Para fondos blancos o grises claros.
    - Blanco: public/images/marca/neuromanagement-logo-blanco.png (mismo dibujo y alfa, relleno blanco), como en el
              afiche oficial de Evolución Consciente. Para fondos navy.
    Reglas del manual: no deformar ni filtrar. Solo se escala por altura (el ancho es automático y conserva la proporción).
    ACTIVO PENDIENTE: versiones vectoriales (SVG) entregadas por la marca.
--}}
@props(['alto' => 'h-7', 'variante' => 'negro'])

<img src="{{ asset($variante === 'blanco' ? 'images/marca/neuromanagement-logo-blanco.png' : 'images/marca/neuromanagement-logo.png') }}"
     width="2063" height="344"
     alt="NeuroManagement"
     {{ $attributes->merge(['class' => $alto . ' w-auto max-w-none select-none']) }}>
