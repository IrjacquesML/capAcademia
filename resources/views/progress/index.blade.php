<x-layouts.app title="Ma progression">
    <x-page-header title="Ma progression"
                   subtitle="Avancement dans chaque cours. Tout le contenu est ouvert ; l’interrogation générale puis l’examen s’ouvrent quand le cours est fait." />

    <div class="space-y-5">
        @forelse ($courses as $course)
            <section class="rounded-2xl border bg-white p-5 sm:p-6">
                {{-- En-tête cliquable : il ouvre le cours. --}}
                <a href="{{ route('courses.show', $course) }}" aria-label="Ouvrir le cours {{ $course->title }}"
                   class="course-card group -m-2 mb-2 flex items-center gap-4 rounded-xl border border-transparent p-2">
                    <x-course-badge :course="$course" />
                    <div class="min-w-0 flex-1">
                        <h2 class="font-bold text-indigo-950 group-hover:text-indigo-700">{{ $course->title }}</h2>
                        <p class="text-sm text-slate-500">{{ $course->progress_done }}/{{ $course->progress_total }} chapitres</p>
                    </div>
                    <span class="rounded-full px-3 py-1 text-sm font-bold tabular-nums {{ $course->progress_percent >= 100 ? 'bg-emerald-50 text-emerald-700' : 'bg-indigo-50 text-indigo-700' }}">
                        {{ $course->progress_percent }} %
                    </span>
                </a>
                <div class="mb-5 h-2.5 overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full rounded-full {{ $course->progress_percent >= 100 ? 'bg-emerald-500' : 'bg-gradient-to-r from-indigo-600 to-indigo-400' }}"
                         style="width: {{ $course->progress_percent }}%"></div>
                </div>

                <ol class="space-y-2">
                    @foreach ($course->chapters as $chapter)
                        @php
                            $done = $chapter->quiz
                                ? $chapter->quiz->attempts->isNotEmpty()
                                : (bool) $chapter->progress->first()?->read_at;
                            $validated = (bool) $chapter->progress->first()?->completed_at;
                            [$label, $tone, $dot] = match (true) {
                                ! $chapter->is_unlocked => ['S’ouvre en fin de cours', 'text-slate-400', 'bg-slate-200 text-slate-500'],
                                $validated => ['Validé', 'bg-emerald-50 text-emerald-700', 'bg-emerald-500 text-white'],
                                $done => ['Interrogation envoyée', 'bg-indigo-50 text-indigo-700', 'bg-indigo-600 text-white'],
                                default => ['En cours', 'bg-gold-50 text-gold-700', 'bg-gold-400 text-indigo-950'],
                            };
                        @endphp
                        <li class="flex items-center gap-3 rounded-xl bg-slate-50/80 px-3 py-2.5 text-sm">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $dot }}">
                                {{ $validated ? '✓' : $chapter->position }}
                            </span>
                            <span class="min-w-0 flex-1 font-medium text-slate-800">{{ $chapter->position }}. {{ $chapter->title }}</span>
                            @if ($chapter->is_unlocked)
                                <a href="{{ route('chapters.show', [$course, $chapter]) }}"
                                   class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold hover:underline {{ $tone }}">{{ $label }}</a>
                            @else
                                <span class="shrink-0 text-xs font-semibold {{ $tone }}">{{ $label }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @empty
            <x-empty-state>Aucune progression à afficher.</x-empty-state>
        @endforelse
    </div>
</x-layouts.app>
