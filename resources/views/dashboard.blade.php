<x-layouts.app title="Accueil">
    @php
        $overall = $chaptersTotal > 0 ? (int) round($chaptersDone / $chaptersTotal * 100) : 0;
    @endphp

    {{-- Bannière d'accueil --}}
    <section class="relative mb-5 overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-900 via-indigo-800 to-indigo-600 p-5 text-white shadow-lift sm:mb-8 sm:p-8">
        <div aria-hidden="true" class="pointer-events-none absolute -right-16 -top-20 h-64 w-64 rounded-full bg-gold-400/25 blur-3xl"></div>
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-[.06]"
             style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 20px 20px;"></div>

        <div class="relative flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="inline-flex rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-gold-200 ring-1 ring-white/15">
                    {{ $user->roleLabel() }}
                </p>
                <h1 class="mt-3 text-2xl font-extrabold text-white sm:text-3xl">Bonjour, {{ $user->name }}</h1>
                <p class="mt-2 text-sm text-indigo-100 sm:text-base">
                    {{ $user->faculty?->name ?? 'Toutes facultés' }}
                    · {{ $user->option?->name ?? 'Toutes options' }}
                    · Niveau {{ $user->promotion?->name ?? '—' }}
                </p>
            </div>

            @if ($chaptersTotal > 0)
                <div class="flex shrink-0 items-center gap-4">
                    <div class="relative h-24 w-24">
                        <svg viewBox="0 0 36 36" class="h-24 w-24 -rotate-90" aria-hidden="true">
                            <circle cx="18" cy="18" r="15.5" fill="none" stroke="rgba(255,255,255,.15)" stroke-width="3.5" />
                            <circle cx="18" cy="18" r="15.5" fill="none" stroke="#f8b821" stroke-width="3.5" stroke-linecap="round"
                                    stroke-dasharray="{{ round($overall * 0.974, 1) }} 100" />
                        </svg>
                        <span class="absolute inset-0 flex items-center justify-center text-xl font-extrabold">{{ $overall }}%</span>
                    </div>
                    <p class="text-sm leading-snug text-indigo-100">Progression<br>globale</p>
                </div>
            @endif
        </div>
    </section>

    {{-- Indicateurs --}}
    <div class="mb-5 grid grid-cols-3 gap-2 sm:mb-8 sm:gap-4">
        @foreach ([
            ['label' => 'Cours', 'value' => $courses->count(), 'icon' => 'book', 'tone' => 'bg-indigo-50 text-indigo-700'],
            ['label' => 'Chapitres avancés', 'value' => $chaptersDone.' / '.$chaptersTotal, 'icon' => 'chart', 'tone' => 'bg-emerald-50 text-emerald-700'],
            ['label' => 'Interrogations soumises', 'value' => $attemptCount, 'icon' => 'file', 'tone' => 'bg-gold-50 text-gold-700'],
        ] as $stat)
            <div class="flex min-w-0 flex-col items-center rounded-2xl border bg-white p-3 text-center sm:flex-row sm:items-center sm:gap-4 sm:p-5 sm:text-left">
                <span class="mb-2 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl sm:mb-0 sm:h-12 sm:w-12 {{ $stat['tone'] }}">
                    <x-icon :name="$stat['icon']" class="h-5 w-5 sm:h-6 sm:w-6" />
                </span>
                <div class="min-w-0">
                    <p class="text-xl font-extrabold tabular-nums text-indigo-950 sm:text-2xl">{{ $stat['value'] }}</p>
                    <p class="line-clamp-2 text-[11px] font-medium leading-tight text-slate-500 sm:text-sm">{{ $stat['label'] }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mb-5 grid gap-3 sm:mb-8 sm:grid-cols-3 sm:gap-4">
        @if ($resume)
            <a href="{{ route('chapters.show', [$resume['course'], $resume['chapter']]) }}"
               class="group flex items-center gap-4 rounded-2xl border border-indigo-200 bg-white p-4 sm:col-span-2 sm:p-5">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-indigo-700 text-white shadow-lift group-hover:bg-indigo-800">
                    <x-icon name="play" class="h-5 w-5" />
                </span>
                <span class="min-w-0 flex-1">
                    <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600">Continuer l’étude</p>
                    <p class="truncate font-bold text-indigo-950">{{ $resume['course']->title }}</p>
                    <p class="truncate text-sm text-slate-500">Chapitre {{ $resume['chapter']->position }} — {{ $resume['chapter']->title }}</p>
                </span>
                <span aria-hidden="true" class="hidden text-xl text-indigo-400 group-hover:translate-x-1 sm:block">→</span>
            </a>
        @endif

        @if ($user->isStudent())
            <a href="{{ route('certificates.index') }}"
               class="group flex items-center gap-4 rounded-2xl border border-gold-200 bg-gradient-to-br from-gold-50 to-white p-4 sm:p-5 {{ $resume ? '' : 'sm:col-span-3' }}">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gold-400 text-indigo-950">
                    <x-icon name="file" class="h-5 w-5" />
                </span>
                <span>
                    <p class="font-bold text-indigo-950">Mes brevets</p>
                    <p class="text-sm text-slate-500">Brevets de mérite à imprimer</p>
                </span>
            </a>
        @endif
    </div>

    <div class="mb-3 flex items-center justify-between sm:mb-4">
        <h2 class="text-lg font-bold text-indigo-950">Mes cours</h2>
        <a href="{{ route('courses.index') }}" class="text-sm font-semibold text-indigo-700 hover:underline">Tout voir →</a>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3 2xl:grid-cols-4">
        @forelse ($courses as $course)
            <a href="{{ route('courses.show', $course) }}" aria-label="Ouvrir le cours {{ $course->title }}"
               class="course-card group flex flex-col rounded-2xl border bg-white p-4 sm:p-5">
                <div class="flex items-start gap-3">
                    <x-course-badge :course="$course" />
                    <div class="min-w-0 flex-1">
                        <h3 class="line-clamp-2 font-bold leading-snug text-indigo-950 group-hover:text-indigo-700">{{ $course->title }}</h3>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $course->progress_done }}/{{ $course->progress_total }} chapitres
                        </p>
                    </div>
                </div>
                <div class="mt-4 flex items-center gap-3">
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full {{ $course->progress_percent >= 100 ? 'bg-emerald-500' : 'bg-gradient-to-r from-indigo-600 to-indigo-400' }}"
                             style="width: {{ $course->progress_percent }}%"></div>
                    </div>
                    <span class="text-sm font-bold tabular-nums text-indigo-800">{{ $course->progress_percent }} %</span>
                </div>
            </a>
        @empty
            <x-empty-state class="sm:col-span-2 lg:col-span-3">
                Aucun cours n'est disponible pour votre faculté, option et niveau.
            </x-empty-state>
        @endforelse
    </div>
</x-layouts.app>
