<x-layouts.app title="Mes cours">
    <x-page-header title="Mes cours"
                   :subtitle="$user->faculty?->name.' · '.$user->option?->name.' · Niveau '.$user->promotion?->name" />

    <div class="grid gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3 2xl:grid-cols-4">
        @forelse ($courses as $course)
            {{-- Toute la carte ouvre le cours (pas de bouton « Ouvrir » à viser). --}}
            <a href="{{ route('courses.show', $course) }}" aria-label="Ouvrir le cours {{ $course->title }}"
               class="course-card group flex flex-col rounded-2xl border bg-white p-5">
                <x-course-badge :course="$course" />
                <h2 class="mt-4 line-clamp-2 text-base font-bold leading-snug text-indigo-950 group-hover:text-indigo-700">{{ $course->title }}</h2>
                <div class="mt-auto flex items-center justify-between pt-4 text-sm">
                    <span class="inline-flex items-center gap-1.5 text-slate-500">
                        <x-icon name="book" class="h-4 w-4" />
                        {{ $course->published_chapters_count }} chapitre(s)
                    </span>
                    <x-icon name="chevron-right" class="h-5 w-5 text-indigo-400 transition-transform group-hover:translate-x-1 group-hover:text-indigo-600" />
                </div>
            </a>
        @empty
            <x-empty-state class="sm:col-span-2 lg:col-span-3">
                Aucun cours n'est disponible pour votre faculté, option et niveau.
            </x-empty-state>
        @endforelse
    </div>
</x-layouts.app>
