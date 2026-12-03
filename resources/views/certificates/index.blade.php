<x-layouts.app title="Mes brevets">
    <x-page-header title="Mes brevets"
                   subtitle="Un brevet est disponible après la validation de tous les chapitres et la réussite de chaque interrogation du cours." />

    @php($eligibleCourses = $courses->filter(fn ($course) => $course->certificate_eligible))

    @if ($eligibleCourses->isNotEmpty())
        <h2 class="mb-3 text-lg font-bold text-indigo-950">Brevets disponibles</h2>
        <div class="mb-8 grid gap-4 sm:grid-cols-2">
            @foreach ($eligibleCourses as $course)
                <article class="relative overflow-hidden rounded-2xl border border-gold-200 bg-gradient-to-br from-white via-white to-gold-50 p-5 shadow-card">
                    <div aria-hidden="true" class="absolute -right-6 -top-6 flex h-24 w-24 items-center justify-center rounded-full bg-gold-100 text-4xl">🏅</div>
                    <p class="text-xs font-bold uppercase tracking-widest text-gold-700">Brevet de mérite</p>
                    <h3 class="mt-2 pr-16 text-lg font-bold leading-snug text-indigo-950">{{ $course->title }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ $course->option->name }} · Niveau {{ $course->promotion->name }}</p>
                    <a href="{{ route('certificates.show', $course) }}"
                       class="mt-5 inline-flex min-h-11 items-center gap-2 rounded-xl bg-indigo-700 px-4 py-2 text-sm font-semibold text-white shadow-lift hover:bg-indigo-800">
                        <x-icon name="file" class="h-5 w-5" />
                        Voir et imprimer le brevet
                    </a>
                </article>
            @endforeach
        </div>
    @endif

    @php($pendingCourses = $courses->reject(fn ($course) => $course->certificate_eligible))
    @if ($pendingCourses->isNotEmpty())
        <h2 class="mb-3 text-lg font-bold text-indigo-950">Formations en cours</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($pendingCourses as $course)
                <a href="{{ route('courses.show', $course) }}" class="group flex items-start gap-4 rounded-2xl border bg-white p-4">
                    <x-course-badge :course="$course" size="h-10 w-10 text-sm" />
                    <span class="min-w-0">
                        <span class="font-semibold text-indigo-950 group-hover:text-indigo-700">{{ $course->title }}</span>
                        <span class="mt-1 block text-sm text-slate-500">Terminez les chapitres et réussissez toutes les interrogations pour obtenir le brevet.</span>
                    </span>
                </a>
            @endforeach
        </div>
    @endif

    @if ($courses->isEmpty())
        <x-empty-state>Aucune formation n’est disponible pour votre niveau.</x-empty-state>
    @endif
</x-layouts.app>
