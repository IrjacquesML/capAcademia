@props(['attempt'])

@php
    $percentage = rtrim(rtrim(number_format((float) $attempt->percentage, 2, ',', ' '), '0'), ',');
@endphp

<div class="flex flex-col gap-4 rounded-2xl border p-5 sm:flex-row sm:items-center sm:p-6 {{ $attempt->passed ? 'border-emerald-200 bg-gradient-to-br from-emerald-50 to-white' : 'border-gold-200 bg-gradient-to-br from-gold-50 to-white' }}">
    <div class="relative h-20 w-20 shrink-0">
        <svg viewBox="0 0 36 36" class="h-20 w-20 -rotate-90" aria-hidden="true">
            <circle cx="18" cy="18" r="15.5" fill="none" stroke="{{ $attempt->passed ? '#d1fae5' : '#fff1c6' }}" stroke-width="3.5" />
            <circle cx="18" cy="18" r="15.5" fill="none" stroke="{{ $attempt->passed ? '#10b981' : '#e89a0b' }}" stroke-width="3.5" stroke-linecap="round"
                    stroke-dasharray="{{ round(min(100, (float) $attempt->percentage) * 0.974, 1) }} 100" />
        </svg>
        <span class="absolute inset-0 flex items-center justify-center text-sm font-extrabold {{ $attempt->passed ? 'text-emerald-700' : 'text-gold-700' }}">{{ $percentage }}%</span>
    </div>
    <div>
        <p class="text-lg font-extrabold {{ $attempt->passed ? 'text-emerald-800' : 'text-gold-800' }}">
            {{ $attempt->passed ? 'Interrogation réussie' : 'Interrogation non validée' }}
        </p>
        @if (collect($attempt->breakdown ?? [])->contains(fn ($item) => ($item['source'] ?? null) === 'ia'))
            <p class="mt-1 text-xs font-bold uppercase tracking-wide text-violet-700">Reprise — questionnaire généré par l’IA</p>
        @endif
        <p class="mt-1 text-sm text-slate-600">
            Score : <strong class="text-slate-800">{{ $attempt->score }} / {{ $attempt->max_score }}</strong>
            ({{ $percentage }} %)
            · Soumise le {{ $attempt->submitted_at?->timezone(config('app.timezone'))->format('d/m/Y à H:i') }}
        </p>
    </div>
</div>

<ol class="mt-6 space-y-4">
    @foreach ($attempt->breakdown ?? [] as $index => $item)
        @php
            $isCorrect = (bool) ($item['correct'] ?? false);
            $studentAnswer = $item['student_answer'] ?? 'Non répondu';
            $expected = collect($item['expected_answers'] ?? [])->filter()->values();
        @endphp
        <li class="rounded-2xl border bg-white p-5 shadow-card">
            <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                <p class="font-semibold text-slate-800">
                    <span class="mr-2 inline-flex h-6 min-w-6 items-center justify-center rounded-full bg-indigo-950 px-2 text-xs text-white">
                        {{ $index + 1 }}
                    </span>
                    Question {{ $index + 1 }} — {{ $item['prompt'] ?? '' }}
                </p>
                <span class="rounded-full px-3 py-1 text-xs font-medium {{ $isCorrect ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">
                    {{ $isCorrect ? 'Correct' : 'Incorrect' }}
                    · {{ $item['earned'] ?? 0 }}/{{ $item['points'] ?? 0 }} pt
                </span>
            </div>
            @if (! empty($item['image_url']))
                <img src="{{ $item['image_url'] }}" alt="Illustration de la question" loading="lazy"
                     class="mb-3 max-h-60 max-w-full rounded-lg border border-slate-200 bg-white object-contain">
            @endif

            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="rounded-lg {{ $isCorrect ? 'bg-emerald-50' : 'bg-red-50' }} p-3">
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Votre réponse</dt>
                    <dd class="mt-1 font-medium text-slate-900">{{ $studentAnswer }}</dd>
                </div>
                <div class="rounded-lg bg-slate-50 p-3">
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Bonne réponse</dt>
                    <dd class="mt-1 font-medium text-slate-900">
                        {{ $expected->isEmpty() ? 'Non définie' : $expected->implode(' · ') }}
                    </dd>
                </div>
            </dl>

            @if (! empty($item['explanation']))
                <p class="mt-3 rounded-lg bg-violet-50 p-3 text-sm text-violet-900">
                    <span class="font-medium">Explication :</span> {{ $item['explanation'] }}
                </p>
            @endif
        </li>
    @endforeach
</ol>
