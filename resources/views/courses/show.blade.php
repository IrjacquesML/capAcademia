<x-layouts.app :title="$course->title">
    {{-- Interface de lecture CENTRÉE : une colonne de lecture confortable (≈ 768 px), quel que soit l'écran. --}}
    <div class="mx-auto w-full max-w-3xl">
    <a href="{{ route('courses.index') }}" class="back-link inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">← Tous les cours</a>

    <section class="mt-3 mb-6 rounded-3xl border bg-white p-5 sm:p-8">
        <div class="flex items-start gap-4">
            <x-course-badge :course="$course" size="h-14 w-14 text-lg" />
            <div class="min-w-0">
                <h1 class="text-2xl font-extrabold sm:text-3xl">{{ $course->title }}</h1>
                <p class="mt-1 text-sm text-slate-500 sm:text-base">
                    {{ $course->faculty->name }} · {{ $course->option->name }} · Niveau {{ $course->promotion->name }}
                </p>
            </div>
        </div>

        @if ($course->description)
            <div class="course-description mt-5 text-justify leading-relaxed text-slate-700 hyphens-auto">
                {!! app(\App\Support\HtmlSanitizer::class)->sanitizeForDisplay((string) $course->description) !!}
            </div>
        @endif
    </section>

    {{-- Le cours s'affiche en entier : sommaire, parties, chapitres, puis interrogation générale et examen. --}}
    @include('courses.partials.document')
    </div>
</x-layouts.app>
