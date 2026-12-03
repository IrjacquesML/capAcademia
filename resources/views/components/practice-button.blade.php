@props(['course', 'chapter', 'quiz', 'label' => 'Reprendre avec un nouveau questionnaire (IA)'])

@if (config('services.ai.student_retake') && app(\App\Services\PracticeQuizService::class)->isAvailable())
    <form method="POST" action="{{ route('practice.store', [$course, $chapter, $quiz]) }}"
          {{ $attributes }}
          onsubmit="const b = this.querySelector('button'); b.disabled = true; b.textContent = 'Préparation de votre questionnaire… (jusqu’à une minute)';">
        @csrf
        <button class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-violet-700 px-4 py-3 text-center text-white hover:bg-violet-800 sm:w-auto">
            {{ $label }}
        </button>
    </form>
@endif
