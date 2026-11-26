{{-- ═══════════════════════════════════════════════
    VISTA: landing/index.blade.php
    Landing pública de NeuroManagement — Jorge Vargas Fara
    Orden: hero → metodología 90 días → casos → testimonios → intervenciones → trayectoria → curso online → diagnóstico
    (los parciales problema, propuesta y resultados quedan fuera de esta versión)
══════════════════════════════════════════════ --}}

@extends('layouts.app')

@section('title', 'NeuroManagement | Jorge Vargas Fara — Transformación Organizacional para Directorios y Gerencias')

@section('content')

    {{-- ① Hero B2B — Programa insignia Evolución Consciente --}}
    @include('partials.hero')

    {{-- ② Metodología 90 días — tres etapas y diferenciadores --}}
    @include('partials.programa')

    {{-- ③ Casos y resultados — presencia en Chile y Argentina, casos documentados --}}
    @include('partials.casos')

    {{-- ④ Testimonios ejecutivos --}}
    @include('partials.testimonios')

    {{-- ⑤ Intervenciones reales — videos y fotografías originales --}}
    @include('partials.jorge-en-accion')

    {{-- ⑥ Trayectoria de Jorge Vargas Fara --}}
    @include('partials.trayectoria')

    {{-- ⑦ Enganche — compra del curso online en Systeme.io --}}
    @include('partials.curso')

    {{-- ⑧ Diagnóstico ejecutivo — formulario conectado al backend y a Calendly --}}
    @include('partials.contacto')

@endsection
