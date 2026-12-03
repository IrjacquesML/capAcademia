{{--
    Cours « document » : lu d'un seul tenant, tel qu'il est présenté dans le fichier importé.
    Sommaire cliquable, puis parties / chapitres / intertitres dans l'ordre d'origine.
    Un chapitre compte comme lu dès qu'il reste un instant à l'écran (enregistrement automatique).
    L'interrogation générale s'ouvre quand tout le cours a été lu ; l'examen, quand elle a été soumise.
--}}
@php
    $content = $course->chapters->where('is_final', false)->values();
    $finals = $course->chapters->where('is_final', true)->values();
    $groups = $course->chapterGroups($content);
    $done = $content->filter(fn ($c) => (bool) $c->is_done)->count();
    $sanitizer = app(\App\Support\HtmlSanitizer::class);
@endphp

{{-- Sommaire : parties → chapitres → intertitres. Replié par défaut sur téléphone (voir le script en bas). --}}
<details id="sommaire" open data-collapse-on-mobile class="group mb-8 scroll-mt-20 rounded-2xl border bg-white">
    <summary class="flex cursor-pointer list-none flex-wrap items-baseline justify-between gap-2 px-4 py-4 sm:px-5">
        <span class="flex items-center gap-2 text-lg font-bold text-indigo-950">
            <span aria-hidden="true" class="inline-block transition-transform group-open:rotate-90">▸</span> Sommaire
        </span>
        <span class="text-sm text-slate-500"><span data-done-count>{{ $done }}</span> / {{ $content->count() }} chapitre(s) faits</span>
    </summary>
    <nav aria-label="Sommaire du cours" class="border-t px-4 pb-4 pt-3 text-[0.95rem] sm:px-5">
        <ol class="space-y-2">
            @foreach ($groups as $group)
                @if ($group['section'])
                    <li>
                        <a href="#partie-{{ $group['section']->id }}" class="toc-link block py-0.5 font-semibold text-indigo-900 hover:underline">{{ $group['section']->title }}</a>
                        <ol class="mt-1 space-y-1 border-s-2 border-indigo-100 ps-3 sm:ps-4">
                            @foreach ($group['chapters'] as $chapter)
                                @include('courses.partials.toc-chapter', ['chapter' => $chapter])
                            @endforeach
                        </ol>
                    </li>
                @else
                    @foreach ($group['chapters'] as $chapter)
                        @include('courses.partials.toc-chapter', ['chapter' => $chapter])
                    @endforeach
                @endif
            @endforeach
            @foreach ($finals as $final)
                <li><a href="#evaluation-{{ $final->id }}" class="toc-link block py-0.5 font-semibold text-indigo-900 hover:underline">★ {{ $final->title }}</a></li>
            @endforeach
        </ol>
    </nav>
</details>

{{-- Retour rapide au sommaire dans un long cours. --}}
<a href="#sommaire" data-back-to-toc style="display: none"
   class="fixed bottom-[5.5rem] right-3 z-30 flex h-11 w-11 items-center justify-center rounded-full bg-indigo-700/90 text-lg font-bold text-white shadow-lift backdrop-blur hover:bg-indigo-800 sm:bottom-6 sm:right-6 sm:h-auto sm:w-auto sm:px-4 sm:py-2 sm:text-sm"
   aria-label="Revenir au sommaire" title="Revenir au sommaire"><span aria-hidden="true">↑</span><span class="hidden sm:inline">&nbsp;Sommaire</span></a>
<script>
    // Sur téléphone, le sommaire commence replié pour laisser place au texte.
    document.querySelectorAll('[data-collapse-on-mobile]').forEach((el) => {
        if (window.matchMedia('(max-width: 639px)').matches) el.removeAttribute('open');
    });
    // Le bouton « ↑ » n'apparaît qu'une fois le sommaire sorti de l'écran (il ne masque pas le texte en haut de page).
    const toc = document.getElementById('sommaire');
    const back = document.querySelector('[data-back-to-toc]');
    if (toc && back && 'IntersectionObserver' in window) {
        // (style.display et non l'attribut hidden : la classe « flex » l'emporterait sur hidden.)
        new IntersectionObserver(([entry]) => {
            back.style.display = entry.isIntersecting || entry.boundingClientRect.top > 0 ? 'none' : '';
        }).observe(toc);
    } else if (back) {
        back.style.display = '';
    }
    back?.addEventListener('click', () => toc?.setAttribute('open', ''));
</script>

<article class="space-y-10">
    @forelse ($groups as $group)
        @php $section = $group['section']; @endphp
        <section @if ($section) id="partie-{{ $section->id }}" @endif class="scroll-mt-20">
            @if ($section)
                <h2 class="mb-4 border-b-2 border-indigo-200 pb-2 text-2xl font-extrabold text-indigo-950">{{ $section->title }}</h2>
                @if ($section->introduction)
                    <x-chapter-body class="mb-8" :html="$sanitizer->sanitizeForDisplay((string) $section->introduction, 'p'.$section->id.'i')" />
                @endif
            @endif

            @foreach ($group['chapters'] as $chapter)
                <div id="chapitre-{{ $chapter->id }}" data-read-zone class="mb-10 scroll-mt-20">
                    <h3 class="mb-4 text-xl font-extrabold text-indigo-950 sm:text-2xl">{{ $chapter->title }}</h3>
                    <x-chapter-body :html="$chapter->renderedHtml()" />

                    {{-- La lecture s'enregistre toute seule dès que le chapitre est resté à l'écran. --}}
                    @php $alreadyRead = (bool) $chapter->progress->first()?->read_at; @endphp
                    @if (auth()->user()->isStudent())
                        <x-auto-read :course="$course" :chapter="$chapter" :read="$alreadyRead" :counts-as-done="! $chapter->is_done" />
                    @endif

                    <div class="mt-5 flex flex-wrap items-center gap-3 rounded-2xl border border-indigo-100 bg-indigo-50/60 px-4 py-3 text-sm">
                        @if ($chapter->is_done)
                            <span data-read-status="{{ $chapter->id }}" class="font-semibold text-emerald-700">✓ Chapitre lu</span>
                        @else
                            <span data-read-status="{{ $chapter->id }}" class="text-slate-500">La lecture s’enregistre automatiquement pendant que vous lisez.</span>
                        @endif
                        @if ($chapter->quiz)
                            @if ($chapter->quiz->attempts->isNotEmpty())
                                <span class="font-semibold text-emerald-700">✓ Interrogation du chapitre envoyée</span>
                                <a href="{{ route('chapters.show', [$course, $chapter]) }}#interrogation" class="font-semibold text-indigo-700 hover:underline">Voir ou refaire</a>
                            @else
                                <a href="{{ route('chapters.show', [$course, $chapter]) }}#interrogation"
                                   class="rounded-xl bg-indigo-700 px-4 py-2 font-semibold text-white hover:bg-indigo-800">Passer l’interrogation du chapitre</a>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach

            @if ($section?->conclusion)
                <x-chapter-body class="mb-8" :html="$sanitizer->sanitizeForDisplay((string) $section->conclusion, 'p'.$section->id.'c')" />
            @endif
        </section>
    @empty
        <x-empty-state>Aucun chapitre publié pour le moment.</x-empty-state>
    @endforelse
</article>

{{-- Évaluations de fin de cours, dans l'ordre : chacune s'ouvre quand tout ce qui la précède est fait. --}}
@foreach ($finals as $final)
    <section id="evaluation-{{ $final->id }}" class="mt-12 scroll-mt-20 rounded-3xl border-2 border-indigo-200 bg-white p-6 sm:p-8">
        <h2 class="text-2xl font-extrabold text-indigo-950">★ {{ $final->title }}</h2>
        <p class="mt-2 text-slate-600">Elle porte sur l’ensemble du cours. Les questions changent à chaque tentative.</p>

        @if ($final->is_unlocked)
            @php $finalSubmitted = $final->quiz && $final->quiz->attempts->isNotEmpty(); @endphp
            <a href="{{ route('chapters.show', [$course, $final]) }}#interrogation"
               class="mt-5 inline-flex min-h-12 items-center rounded-xl bg-indigo-700 px-6 py-3 font-semibold text-white shadow-lift hover:bg-indigo-800">
                {{ $finalSubmitted ? 'Voir mon résultat ou recommencer' : 'Commencer : '.mb_strtolower($final->title) }}
            </a>
        @elseif ($loop->first)
            <p data-final-lock class="mt-5 flex items-start gap-3 rounded-2xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
                <span aria-hidden="true">🔒</span>
                S’ouvrira quand tout le cours sera fait : encore {{ $content->count() - $done }} chapitre(s) à lire.
            </p>
        @else
            <p class="mt-5 flex items-start gap-3 rounded-2xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
                <span aria-hidden="true">🔒</span>
                S’ouvrira après : {{ mb_strtolower($finals[$loop->index - 1]->title) }}.
            </p>
        @endif
    </section>
@endforeach
