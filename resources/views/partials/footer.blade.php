{{-- Footer institucional. Fondo claro para usar el logo oficial (negro) sin alterarlo. --}}
<footer class="bg-white border-t border-slate-200">
    <div class="max-w-7xl mx-auto px-5 lg:px-10 py-16 grid gap-12 md:grid-cols-12">

        <div class="md:col-span-5">
            <a href="{{ route('home') }}" class="inline-block" aria-label="NeuroManagement — Inicio">
                <x-marca.logo alto="h-8" />
            </a>
            <p class="mt-6 max-w-sm text-slate-600 text-sm leading-relaxed">
                Firma de transformación organizacional dirigida por Jorge Vargas Fara. Neurociencia aplicada a la gestión
                para directorios, gerencias y áreas de personas en Chile y Argentina.
            </p>
        </div>

        <nav class="md:col-span-3" aria-label="Secciones">
            <h2 class="text-xs font-semibold tracking-[0.16em] uppercase text-slate-500">Firma</h2>
            <ul class="mt-5 space-y-3 text-sm">
                <li><a href="#metodologia" class="text-navy-900 hover:text-cian-600">Metodología 90 Días</a></li>
                <li><a href="#casos" class="text-navy-900 hover:text-cian-600">Casos y Resultados</a></li>
                <li><a href="#trayectoria" class="text-navy-900 hover:text-cian-600">Trayectoria</a></li>
                <li><a href="#curso" class="text-navy-900 hover:text-cian-600">Curso Online</a></li>
                <li><a href="#contacto" class="text-navy-900 hover:text-cian-600">Diagnóstico Ejecutivo</a></li>
                <li><a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="text-navy-900 hover:text-cian-600">Acceso Academia / Portal</a></li>
            </ul>
        </nav>

        <div class="md:col-span-4">
            <h2 class="text-xs font-semibold tracking-[0.16em] uppercase text-slate-500">Contacto</h2>
            <ul class="mt-5 space-y-3 text-sm">
                <li><a href="mailto:jorgevargas@neuromanagementchile.cl" class="text-navy-900 hover:text-cian-600 break-all">jorgevargas@neuromanagementchile.cl</a></li>
                <li><a href="https://wa.me/56998474988" target="_blank" rel="noopener" class="text-navy-900 hover:text-cian-600">+56 9 9847 4988</a></li>
                <li class="text-slate-600">Santiago de Chile</li>
            </ul>
            {{-- ACTIVO PENDIENTE: confirmar las URL oficiales de LinkedIn e Instagram antes de publicarlas --}}
            <ul class="mt-6 flex gap-3" aria-label="Redes sociales">
                <li>
                    <a href="https://linkedin.com/in/jorgevargas-nm" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn de Jorge Vargas Fara"
                       class="w-9 h-9 border border-slate-300 rounded-md flex items-center justify-center text-slate-500 hover:text-navy-900 hover:border-navy-900 transition-colors">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 01-2.063-2.065 2.064 2.064 0 112.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
                    </a>
                </li>
                <li>
                    <a href="https://instagram.com/jorgevargas.nm" target="_blank" rel="noopener noreferrer" aria-label="Instagram de Jorge Vargas Fara"
                       class="w-9 h-9 border border-slate-300 rounded-md flex items-center justify-center text-slate-500 hover:text-navy-900 hover:border-navy-900 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" fill="currentColor"/></svg>
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <div class="border-t border-slate-200">
        <div class="max-w-7xl mx-auto px-5 lg:px-10 py-6 flex flex-col sm:flex-row gap-2 sm:items-center sm:justify-between text-xs text-slate-500">
            <span>© {{ date('Y') }} NeuroManagement · Jorge Vargas Fara. Todos los derechos reservados.</span>
            <span>Santiago de Chile</span>
        </div>
    </div>
</footer>
