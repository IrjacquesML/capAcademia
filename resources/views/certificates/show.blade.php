<x-layouts.app :title="'Brevet — '.$course->title">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
        <a href="{{ route('certificates.index') }}" class="text-sm font-semibold text-indigo-700 hover:underline">← Mes brevets</a>
        <button type="button" onclick="window.print()"
                class="min-h-11 rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-lift hover:bg-indigo-800">
            Imprimer / Enregistrer en PDF
        </button>
    </div>

    <article class="certificate-paper relative mx-auto max-w-4xl overflow-hidden rounded-sm bg-[#fffdf7] p-3 shadow-2xl sm:p-4">
        <div class="relative flex flex-col items-center justify-center border-[3px] border-indigo-800 px-4 py-10 sm:min-h-[42.5rem] sm:py-12 text-center outline outline-1 outline-offset-[6px] outline-gold-400 sm:px-16">
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-[.04]"
                 style="background-image: radial-gradient(#1f3083 1px, transparent 1px); background-size: 16px 16px;"></div>
            @foreach (['left-3 top-3', 'right-3 top-3 rotate-90', 'right-3 bottom-3 rotate-180', 'left-3 bottom-3 -rotate-90'] as $corner)
                <svg aria-hidden="true" class="absolute h-10 w-10 text-gold-500 {{ $corner }}" viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 20V2h18M8 14V8h6"/></svg>
            @endforeach

            <div class="relative flex flex-col items-center">
                <x-brand size="lg" class="mb-8" />
                <p class="text-xs font-bold uppercase tracking-[0.35em] text-gold-700">Brevet de réussite</p>
                <h1 class="mt-5 font-serif font-bold text-indigo-900" style="font-size: clamp(2rem, 1.2rem + 4vw, 3.75rem); line-height: 1.1; font-family: Georgia, 'Times New Roman', serif;">Certificat de mérite</h1>
                <div aria-hidden="true" class="mt-5 flex items-center gap-3 text-gold-500">
                    <span class="h-px w-16 bg-gold-400"></span>✦<span class="h-px w-16 bg-gold-400"></span>
                </div>
                <p class="mt-6 text-lg text-slate-600">Il est certifié que</p>
                <p class="mt-3 border-b-2 border-gold-300 max-w-full break-words px-4 pb-3 font-bold text-indigo-950 sm:px-6" style="font-size: clamp(1.75rem, 1rem + 3.5vw, 3rem); line-height: 1.15; font-family: Georgia, 'Times New Roman', serif;">{{ $user->name }}</p>
                <p class="mt-7 max-w-2xl text-lg leading-relaxed text-slate-700">
                    a terminé la formation <strong class="text-indigo-900">{{ $course->title }}</strong> et a réussi toutes les interrogations des chapitres publiés.
                </p>
                <p class="mt-3 text-sm text-slate-500">{{ $course->faculty->name }} · {{ $course->option->name }} · Niveau {{ $course->promotion->name }}</p>

                <p class="mt-8 inline-flex flex-wrap items-center justify-center gap-x-3 gap-y-1 rounded-full bg-indigo-900 px-7 py-2.5 text-white shadow-lift">
                    <span class="text-xs font-semibold uppercase tracking-widest text-gold-300">Mention</span>
                    <strong class="text-xl">{{ $certificate['mention'] }}</strong>
                    <span class="text-sm text-indigo-200">· moyenne {{ rtrim(rtrim(number_format($certificate['average'], 2, ',', ' '), '0'), ',') }} %</span>
                </p>

                <blockquote class="mt-8 max-w-2xl text-base italic leading-relaxed text-slate-700" style="font-family: Georgia, 'Times New Roman', serif;">
                    « {{ $certificate['appreciation'] }} »
                </blockquote>

                <div class="mt-10 grid w-full grid-cols-1 items-end gap-6 text-sm text-slate-600 sm:mt-14 sm:grid-cols-3 print:grid-cols-3">
                    <div class="border-t border-slate-400 pt-2 text-center sm:text-left print:text-left">La direction pédagogique<br><span class="font-semibold text-indigo-900">CapAcademia</span></div>
                    <div class="order-first flex justify-center sm:order-none print:order-none">
                        <span aria-hidden="true" class="flex h-20 w-20 items-center justify-center rounded-full border-4 border-double border-gold-500 bg-gold-50 text-center text-[9px] font-bold uppercase leading-tight tracking-wider text-gold-700">HEC-KIN<br>Mérite</span>
                    </div>
                    <div class="border-t border-slate-400 pt-2 text-center sm:text-right print:text-right">Délivré le<br><span class="font-semibold text-indigo-900">{{ $issuedAt->locale('fr')->translatedFormat('j F Y') }}</span></div>
                </div>
            </div>
        </div>
    </article>

    <style>
        @media print {
            @page { size: landscape; margin: 12mm; }
            body, body.app-shell { display: block !important; height: auto !important; overflow: visible !important; background: #fff !important; }
            .app-main { max-width: none !important; padding: 0 !important; overflow: visible !important; }
            .app-shell > header, .tabbar { display: none !important; }
            .certificate-paper { max-width: none !important; box-shadow: none !important; break-inside: avoid; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .certificate-paper > div { min-height: 180mm !important; }
        }
    </style>
</x-layouts.app>
